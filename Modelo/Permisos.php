<?php
// API única de permisos del módulo de enfermería, nómina y administración.
//   Permisos::tiene('turnos.editar', $idServicio)   -> bool
//   Permisos::exigir('nomina.aprobar')              -> 403 JSON y exit si no la tiene
//   Permisos::serviciosPermitidos('turnos.ver')     -> null (todos los servicios) o la lista de ids permitidos
// Los permisos se calculan al iniciar sesión ($_SESSION['perm']) y se recargan solos si cambian (PERMISOS_VERSION)
// o si la sesión es anterior a este módulo. El administrador (CodigoRol = 'ADMIN') tiene todas las acciones.
// Alcance 'servicios': la acción solo vale para los servicios que el usuario coordina (tabla usuario_servicio).
// Alcance por empresa (tabla usuario_empresa): independiente de las acciones. Un usuario sin filas ve todas las
// empresas; con filas, la nómina y el personal se limitan a esas empresas (Permisos::empresasPermitidas()).
// Contingencia: si las tablas de la migración 12 no existen, se usan los permisos por defecto del rol deducido
// del nombre (como hasta ahora) en lugar de dejar a todos sin acceso.
require_once __DIR__ . '/PermisosCatalogo.php';

class Permisos {
    // Segundos entre revisiones de la versión de permisos en la base de datos.
    const REVISAR_CADA = 3;
    // Formato de $_SESSION['perm']. 2 = maestros con ver/crear/editar/eliminar (2026-12-02); 3 = marca de la vista de
    // médicos (puedeVistaMedicos, 2026-12-02). Una sesión con un formato menor se recalcula.
    const FORMATO = 3;

    private static $tablasListas = null;
    private static $tablaEmpresas = null;

    // ------------------------------------------------------------------ consulta

    public static function logueado() {
        return self::perm() !== null;
    }

    public static function esAdmin() {
        $p = self::perm();
        return $p !== null && !empty($p['admin']);
    }

    public static function codigoRol() {
        $p = self::perm();
        return $p !== null ? $p['codigoRol'] : null;
    }

    // true si el usuario puede realizar la acción; con $idServicio, solo si ese servicio está dentro de su alcance.
    // Sin $idServicio y con alcance 'servicios' devuelve true si coordina al menos un servicio (sirve para menús).
    public static function tiene($codigo, $idServicio = null) {
        $p = self::perm();
        if ($p === null) return false;
        if (!empty($p['admin'])) return true;
        $alcance = $p['acciones'][$codigo] ?? null;
        if ($alcance === null) return false;
        if ($alcance === 'todos') return true;
        if ($idServicio === null || $idServicio === '') return count($p['servicios']) > 0;
        return in_array((int)$idServicio, $p['servicios'], true);
    }

    // true solo si la acción vale para TODOS los servicios (los datos globales: nómina, maestros, personal).
    public static function tieneGlobal($codigo) {
        $p = self::perm();
        if ($p === null) return false;
        if (!empty($p['admin'])) return true;
        return ($p['acciones'][$codigo] ?? null) === 'todos';
    }

    public static function tieneAlguna(array $codigos, $soloGlobal = false) {
        foreach ($codigos as $c) {
            if ($soloGlobal ? self::tieneGlobal($c) : self::tiene($c)) return true;
        }
        return false;
    }

    // null = todos los servicios; array = ids permitidos (vacío = ninguno).
    public static function serviciosPermitidos($codigo) {
        $p = self::perm();
        if ($p === null) return [];
        if (!empty($p['admin'])) return null;
        $alcance = $p['acciones'][$codigo] ?? null;
        if ($alcance === null) return [];
        if ($alcance === 'todos') return null;
        return $p['servicios'];
    }

    // Servicios que coordina el usuario (usuario_servicio), con independencia de la acción.
    public static function serviciosDelUsuario() {
        $p = self::perm();
        return $p === null ? [] : $p['servicios'];
    }

    // ------------------------------------------------------------------ alcance por empresa

    // null = ve todas las empresas; array = ids de las únicas empresas cuyo personal y nómina puede ver.
    // Sin sesión devuelve [] (nada). El administrador siempre ve todo.
    public static function empresasPermitidas() {
        $p = self::perm();
        if ($p === null) return [];
        if (!empty($p['admin'])) return null;
        $e = $p['empresas'] ?? [];
        return $e ? $e : null;
    }

    // true solo para un usuario con sesión que tiene empresas asignadas. Sin sesión devuelve false: de cortar el acceso
    // anónimo se encargan las guardias de cada endpoint, no este filtro.
    public static function limitadoPorEmpresa() {
        $p = self::perm();
        return $p !== null && empty($p['admin']) && !empty($p['empresas']);
    }

    // true si el usuario puede ver datos de esa empresa. Una persona sin empresa (null) solo la ve quien ve todas.
    public static function puedeEmpresa($idEmpresa) {
        $e = self::empresasPermitidas();
        if ($e === null) return true;
        if ($idEmpresa === null || $idEmpresa === '' || !is_numeric($idEmpresa)) return false;
        return in_array((int)$idEmpresa, $e, true);
    }

    // Turnos (asignación, calendario, cuadros, bitácora de turnos, cambios): un usuario limitado por empresa ve solo su
    // personal, salvo que tenga "Ver turnos de todas las empresas" (turnos.ver_todas_empresas). Igual queda en solo
    // lectura, y la nómina y el personal siguen limitados (para eso se usa limitadoPorEmpresa()).
    public static function limitadoPorEmpresaEnTurnos() {
        return self::limitadoPorEmpresa() && !self::tiene('turnos.ver_todas_empresas');
    }

    // Cobertura de novedades y turnos movidos a otra persona: un usuario limitado por empresa solo elige personal de sus
    // empresas, salvo que tenga "Cubrir con personal de otras empresas" (turnos.cubrir_otras_empresas).
    public static function puedeCubrirConOtrasEmpresas() {
        return !self::limitadoPorEmpresa() || self::tiene('turnos.cubrir_otras_empresas');
    }

    // Persona (por IdEnfPer) que va a cubrir un turno o a recibirlo: exige que sea de sus empresas si hace falta.
    public static function exigirQuienCubre($pdo, $idEnfPer, $mensaje = 'Solo puedes elegir personal de las empresas a tu cargo para cubrir o recibir turnos.') {
        if (self::puedeCubrirConOtrasEmpresas() || (int)$idEnfPer <= 0) return;
        $q = $pdo->prepare("SELECT IdMedico FROM perfilenfermero WHERE IdEnfPer = :e");
        $q->bindValue(':e', (int)$idEnfPer, PDO::PARAM_INT);
        $q->execute();
        $idMedico = $q->fetchColumn();
        self::exigirEmpresa($idMedico === false ? null : self::empresaDePersona($pdo, $idMedico), $mensaje);
    }

    // Persona (por IdEnfPer) cuyo turno se edita: un usuario limitado solo edita turnos de su personal.
    public static function exigirTurnoDeSuPersonal($pdo, $idEnfPer) {
        if (!self::limitadoPorEmpresa()) return;
        $q = $pdo->prepare("SELECT IdMedico FROM perfilenfermero WHERE IdEnfPer = :e");
        $q->bindValue(':e', (int)$idEnfPer, PDO::PARAM_INT);
        $q->execute();
        $idMedico = $q->fetchColumn();
        self::exigirEmpresa($idMedico === false ? null : self::empresaDePersona($pdo, $idMedico),
            'Solo puedes editar los turnos del personal de las empresas a tu cargo.');
    }

    // Filtra una lista de filas (arrays) dejando solo las de empresas permitidas, según la columna indicada.
    public static function filtrarPorEmpresa(array $filas, $columna = 'IdEmpresa') {
        if (!self::limitadoPorEmpresa()) return $filas;
        return array_values(array_filter($filas, function ($f) use ($columna) {
            return self::puedeEmpresa(is_array($f) ? ($f[$columna] ?? null) : null);
        }));
    }

    // Fragmento SQL " AND <expr> IN (1,2)" con las empresas permitidas, o '' si ve todas. Los ids son enteros
    // (salen de la base y se pasan por intval), así que el fragmento es seguro de concatenar.
    public static function sqlEmpresas($expr) {
        if (!self::limitadoPorEmpresa()) return '';
        return ' AND ' . $expr . ' IN (' . implode(',', array_map('intval', self::empresasPermitidas())) . ')';
    }

    // Expresión SQL con la empresa vigente de una persona (la fila más reciente de empresaenfermero, la misma que
    // usa la liquidación). $columnaMedico es la columna con el IdMedico, p. ej. 'm.IdMedico'.
    public static function sqlEmpresaDePersona($columnaMedico) {
        return "(SELECT ee_alc.IdEmpresa FROM empresaenfermero ee_alc WHERE ee_alc.IdMedico = $columnaMedico ORDER BY ee_alc.IdEmpEnf DESC LIMIT 1)";
    }

    // Empresa vigente de una persona del personal (null si no tiene).
    public static function empresaDePersona($pdo, $idMedico) {
        $q = $pdo->prepare("SELECT IdEmpresa FROM empresaenfermero WHERE IdMedico = :m ORDER BY IdEmpEnf DESC LIMIT 1");
        $q->bindValue(':m', (int)$idMedico, PDO::PARAM_INT);
        $q->execute();
        $v = $q->fetchColumn();
        return $v === false || $v === null ? null : (int)$v;
    }

    // Empresa vigente de varias personas a la vez: [IdMedico => IdEmpresa|null].
    public static function empresasDePersonas($pdo, array $idsMedico) {
        $ids = array_values(array_unique(array_filter(array_map('intval', $idsMedico))));
        $r = array_fill_keys($ids, null);
        if (!$ids) return $r;
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $q = $pdo->prepare("SELECT IdMedico, IdEmpresa FROM empresaenfermero WHERE IdMedico IN ($marcas) ORDER BY IdEmpEnf");
        $q->execute($ids);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $f) { $r[(int)$f['IdMedico']] = (int)$f['IdEmpresa']; } // gana la más reciente
        return $r;
    }

    // Deja solo las filas cuya persona (columna $columnaMedico) es de una empresa permitida. Sin límite, no toca nada.
    public static function filtrarPorEmpresaDePersona($pdo, array $filas, $columnaMedico = 'IdMedico') {
        if (!self::limitadoPorEmpresa() || !$filas) return $filas;
        $mapa = self::empresasDePersonas($pdo, array_column($filas, $columnaMedico));
        return array_values(array_filter($filas, function ($f) use ($mapa, $columnaMedico) {
            return self::puedeEmpresa($mapa[(int)($f[$columnaMedico] ?? 0)] ?? null);
        }));
    }

    public static function exigirEmpresa($idEmpresa, $mensaje = 'No tienes acceso a los datos de esa empresa.') {
        if (!self::logueado()) {
            self::denegar('Inicia sesión para continuar.', 401);
        }
        if (!self::puedeEmpresa($idEmpresa)) {
            self::denegar($mensaje);
        }
    }

    public static function exigirEmpresaDePersona($pdo, $idMedico, $mensaje = 'Esa persona no pertenece a una empresa a tu cargo.') {
        if (!self::limitadoPorEmpresa()) return;
        self::exigirEmpresa(self::empresaDePersona($pdo, $idMedico), $mensaje);
    }

    // Lo que solo puede hacer quien ve todas las empresas (datos compartidos, como los tramos de ley).
    public static function exigirTodasLasEmpresas($mensaje = 'Esta acción afecta a todas las empresas y tu usuario está limitado a algunas.') {
        if (!self::logueado()) {
            self::denegar('Inicia sesión para continuar.', 401);
        }
        if (self::limitadoPorEmpresa()) {
            self::denegar($mensaje);
        }
    }

    // Usuario cuyas únicas acciones son las del portal del enfermero (no entra a la consola de coordinación).
    public static function esSoloPortal() {
        $p = self::perm();
        if ($p === null || !empty($p['admin']) || empty($p['acciones'])) return false;
        $propias = array_diff(array_keys($p['acciones']), PermisosCatalogo::accionesConsulta());
        return count($propias) > 0 && count(array_diff($propias, PermisosCatalogo::accionesPortal())) === 0;
    }

    // Rol de enfermería por nombre (Enfermero / Auxiliar) o por código (ENFERMERO / AUXILIAR, aunque el rol se renombre).
    public static function esRolEnfermeria() {
        if (self::perm() === null) return false;
        return in_array($_SESSION['TipoRol'] ?? '', ['Enfermero', 'Auxiliar'], true)
            || in_array(self::codigoRol(), ['ENFERMERO', 'AUXILIAR'], true);
    }

    // Entra al portal de enfermería: rol Enfermero o Auxiliar, o con "Entrar al portal" (el administrador no).
    public static function entraAlPortal() {
        $p = self::perm();
        if ($p === null || !empty($p['admin'])) return false;
        return self::esRolEnfermeria() || isset($p['acciones']['portal.acceder']);
    }

    // ¿Puede abrir la vista de médicos (index.php y las pantallas con Vista/Menu.php)? Solo se limita a quien entra al
    // portal de enfermería: el único camino es el logo de la Coordinación (CoordinacionEnfermeria.php), así que necesita
    // acceso a la Coordinación y además "Ir a la vista de médicos" (medicos.acceder). Sin acceso a la Coordinación nunca
    // pasa. Los demás usuarios pasan siempre y el administrador también.
    // Antes de la migración 2026-12-02_portal_vista_medicos (sin la marca VISTA_MEDICOS_SEMBRADA) nadie tiene aún esa
    // acción y se sigue la regla anterior: no pasan los roles de enfermería ni quien solo tiene acciones del portal.
    public static function puedeVistaMedicos() {
        $p = self::perm();
        if ($p === null) return false;
        if (!empty($p['admin'])) return true;
        if (!self::entraAlPortal()) return true;
        if (!self::tieneAccesoConsola()) return false;
        if (empty($p['vistaMedicos'])) {
            return !self::esRolEnfermeria();
        }
        return isset($p['acciones']['medicos.acceder']);
    }

    // ¿El logo de la Coordinación lleva a la vista de médicos? Es el único camino y lo decide "Ir a la vista de médicos"
    // (medicos.acceder) para cualquier rol que entre a la Coordinación (también Talento Humano, Nómina...). Quien entra
    // al portal además tiene que poder abrir la vista (puedeVistaMedicos). Antes de la migración (sin la marca
    // VISTA_MEDICOS_SEMBRADA) los coordinadores lo conservan como hasta ahora.
    public static function logoLlevaAMedicos() {
        $p = self::perm();
        if ($p === null) return false;
        if (!empty($p['admin'])) return true;
        if (!self::puedeVistaMedicos()) return false;
        if (isset($p['acciones']['medicos.acceder'])) return true;
        return empty($p['vistaMedicos']) && in_array($p['codigoRol'], ['COORD_ENFERMERIA', 'COORD_SERVICIO'], true);
    }

    // Tiene alguna acción de la consola de coordinación (cualquiera que no sea del portal).
    public static function tieneAccesoConsola() {
        $p = self::perm();
        if ($p === null) return false;
        if (!empty($p['admin'])) return true;
        return count(array_diff(array_keys($p['acciones']), PermisosCatalogo::accionesPortal(), PermisosCatalogo::accionesConsulta())) > 0;
    }

    // Resumen para el cliente (menús, botones). La decisión real siempre se vuelve a tomar en el servidor.
    public static function resumen() {
        $p = self::perm();
        if ($p === null) return ['logueado' => false];
        return [
            'logueado'  => true,
            'codigoRol' => $p['codigoRol'],
            'admin'     => !empty($p['admin']),
            'acciones'  => (object)$p['acciones'],
            'servicios' => $p['servicios'],
            'empresas'  => self::empresasPermitidas(),
        ];
    }

    // ------------------------------------------------------------------ exigencias (endpoints)

    public static function denegar($mensaje, $http = 403) {
        if (!headers_sent()) {
            http_response_code($http);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['success' => false, 'sinSesion' => ($http === 401), 'message' => $mensaje]);
        exit;
    }

    public static function exigir($codigo, $idServicio = null) {
        if (!self::logueado()) {
            self::denegar('Inicia sesión para continuar.', 401);
        }
        if (!self::tiene($codigo, $idServicio)) {
            self::denegar('No tienes permiso para esta acción.');
        }
    }

    public static function exigirGlobal($codigo, $mensaje = 'No tienes permiso para esta acción.') {
        if (!self::logueado()) {
            self::denegar('Inicia sesión para continuar.', 401);
        }
        if (!self::tieneGlobal($codigo)) {
            self::denegar($mensaje);
        }
    }

    public static function exigirAlguna(array $codigos, $soloGlobal = false, $mensaje = 'No tienes permiso para esta acción.') {
        if (!self::logueado()) {
            self::denegar('Inicia sesión para continuar.', 401);
        }
        if (!self::tieneAlguna($codigos, $soloGlobal)) {
            self::denegar($mensaje);
        }
    }

    // Maestros (PermisosCatalogo::maestros): exige la operación que corresponde a la acción del controlador
    // (Ingresar = crear, Actualizar = editar, Eliminar = eliminar). Cualquier otra acción no exige nada aquí.
    public static function exigirOperacionMaestro($maestro, $accionControlador) {
        $op = ['Ingresar' => 'crear', 'Actualizar' => 'editar', 'Eliminar' => 'eliminar'][$accionControlador] ?? null;
        if ($op === null) return;
        $m = PermisosCatalogo::maestros()[$maestro] ?? null;
        $verbo = PermisosCatalogo::operaciones()[$op][1];
        self::exigirGlobal("$maestro.$op", 'Tu usuario no tiene permiso para ' . $verbo . ' ' . ($m ? $m[2] : $maestro) . '.');
    }

    // ------------------------------------------------------------------ carga y vigencia

    // Calcula los permisos del usuario y los deja en la sesión. Se llama al iniciar sesión.
    public static function cargarEnSesion($pdo, $idUsuario) {
        self::iniciarSesion();
        $perm = self::calcular($pdo, (int)$idUsuario);
        if ($perm === null) {
            unset($_SESSION['perm']);
            return null;
        }
        $_SESSION['perm'] = $perm;
        return $perm;
    }

    // Calcula (sin tocar la sesión) los permisos efectivos de un usuario.
    public static function calcular($pdo, $idUsuario) {
        try {
            $st = $pdo->prepare("SELECT u.IdUsuario, u.IdRolUsuario, r.TipoRol, r.CodigoRol
                FROM usuario u LEFT JOIN rol r ON r.IdRol = u.IdRolUsuario WHERE u.IdUsuario = :u");
            $st->bindValue(':u', (int)$idUsuario, PDO::PARAM_INT);
            $st->execute();
        } catch (PDOException $e) {
            // La migración 12 aún no se aplicó: no hay rol.CodigoRol.
            $st = $pdo->prepare("SELECT u.IdUsuario, u.IdRolUsuario, r.TipoRol, NULL AS CodigoRol
                FROM usuario u LEFT JOIN rol r ON r.IdRol = u.IdRolUsuario WHERE u.IdUsuario = :u");
            $st->bindValue(':u', (int)$idUsuario, PDO::PARAM_INT);
            $st->execute();
        }
        $f = $st->fetch(PDO::FETCH_ASSOC);
        if (!$f) return null;

        $codigoRol = !empty($f['CodigoRol']) ? $f['CodigoRol'] : self::codigoPorNombre((string)$f['TipoRol']);
        $admin = ($codigoRol === 'ADMIN');
        $acciones = [];
        $servicios = [];
        $empresas = [];
        $version = 0;
        $vistaMedicos = false;

        // Alcance por empresa (migración 2026-12-01). Sin la tabla nadie queda limitado.
        if (!$admin && self::tablaEmpresasLista($pdo)) {
            $e = $pdo->prepare("SELECT IdEmpresa FROM usuario_empresa WHERE IdUsuario = :u ORDER BY IdEmpresa");
            $e->bindValue(':u', (int)$idUsuario, PDO::PARAM_INT);
            $e->execute();
            $empresas = array_map('intval', $e->fetchAll(PDO::FETCH_COLUMN));
        }

        if (self::tablasListas($pdo)) {
            $a = $pdo->prepare("SELECT CodigoAccion, Alcance FROM rol_accion WHERE IdRol = :r");
            $a->bindValue(':r', (int)$f['IdRolUsuario'], PDO::PARAM_INT);
            $a->execute();
            // expandirLegado: una fila vieja "<maestro>.gestionar" vale por ver, crear, editar y eliminar (migración 2026-12-02).
            foreach ($a->fetchAll(PDO::FETCH_ASSOC) as $x) {
                foreach (PermisosCatalogo::expandirLegado($x['CodigoAccion']) as $codigo) {
                    $acciones[$codigo] = $x['Alcance'];
                }
            }
            $o = $pdo->prepare("SELECT CodigoAccion, Efecto, Alcance FROM usuario_accion WHERE IdUsuario = :u");
            $o->bindValue(':u', (int)$idUsuario, PDO::PARAM_INT);
            $o->execute();
            foreach ($o->fetchAll(PDO::FETCH_ASSOC) as $x) {
                foreach (PermisosCatalogo::expandirLegado($x['CodigoAccion']) as $codigo) {
                    if ($x['Efecto'] === 'denegar') {
                        unset($acciones[$codigo]);
                    } else {
                        $acciones[$codigo] = $x['Alcance'];
                    }
                }
            }
            $s = $pdo->prepare("SELECT IdServicio FROM usuario_servicio WHERE IdUsuario = :u");
            $s->bindValue(':u', (int)$idUsuario, PDO::PARAM_INT);
            $s->execute();
            $servicios = array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
            $version = self::versionActual($pdo);
            // La migración del permiso "Ir a la vista de médicos" ya sembró los roles (ver puedeVistaMedicos).
            try {
                $vistaMedicos = $pdo->query("SELECT 1 FROM enfermeria_parametro WHERE Clave = 'VISTA_MEDICOS_SEMBRADA'")->fetchColumn() !== false;
            } catch (PDOException $e) {
                $vistaMedicos = false;
            }
        } else {
            $defecto = PermisosCatalogo::porDefecto();
            $acciones = $codigoRol !== null && isset($defecto[$codigoRol]) ? $defecto[$codigoRol] : [];
        }

        // Una acción sin alcance por servicio vale siempre para todos.
        foreach ($acciones as $codigo => $alcance) {
            if ($alcance !== 'todos' && !PermisosCatalogo::admiteServicio($codigo)) {
                $acciones[$codigo] = 'todos';
            }
        }

        // Limitado por empresa: turnos en solo lectura y sin cambiar catálogos comunes (PermisosCatalogo::accionesSinLimiteEmpresa).
        if ($empresas) {
            foreach (PermisosCatalogo::accionesSinLimiteEmpresa() as $codigo) {
                unset($acciones[$codigo]);
            }
        }
        // Crear, editar o eliminar en un maestro sin poder verlo no sirve: se quitan.
        $acciones = PermisosCatalogo::quitarEscriturasSinVer($acciones);

        return [
            'formato'   => self::FORMATO,
            'uid'       => (int)$idUsuario,
            'codigoRol' => $codigoRol,
            'admin'     => $admin,
            'acciones'  => $acciones,
            'servicios' => $servicios,
            'empresas'  => $empresas,
            'vistaMedicos' => $vistaMedicos,
            'version'   => $version,
            'chk'       => time(),
        ];
    }

    // Sube la versión: las sesiones abiertas recargan sus permisos en unos segundos.
    public static function subirVersion($pdo) {
        if (!self::tablasListas($pdo)) return;
        $pdo->exec("UPDATE enfermeria_parametro SET Valor = CAST(Valor AS UNSIGNED) + 1 WHERE Clave = 'PERMISOS_VERSION'");
    }

    // Ids de usuario que tienen la acción para ese servicio (para decidir a quién notificar).
    // Sin $idServicio solo cuentan quienes la tienen para todos los servicios. Con $idEmpresa se descartan los usuarios
    // limitados a otras empresas (los que no tienen empresas asignadas ven todas y sí cuentan).
    public static function usuariosConAccion($pdo, $codigo, $idServicio = null, $incluirAdmin = false, $idEmpresa = null) {
        $ids = [];
        $idServicio = ($idServicio === null || $idServicio === '') ? null : (int)$idServicio;
        if (!self::tablasListas($pdo)) return [];

        $q = $pdo->prepare("SELECT u.IdUsuario, ra.Alcance FROM usuario u
            INNER JOIN rol_accion ra ON ra.IdRol = u.IdRolUsuario AND ra.CodigoAccion = :c");
        $q->bindValue(':c', $codigo);
        $q->execute();
        $porRol = $q->fetchAll(PDO::FETCH_ASSOC);

        $o = $pdo->prepare("SELECT IdUsuario, Efecto, Alcance FROM usuario_accion WHERE CodigoAccion = :c");
        $o->bindValue(':c', $codigo);
        $o->execute();
        $overrides = [];
        foreach ($o->fetchAll(PDO::FETCH_ASSOC) as $x) { $overrides[(int)$x['IdUsuario']] = $x; }

        $cand = [];
        foreach ($porRol as $x) { $cand[(int)$x['IdUsuario']] = $x['Alcance']; }
        foreach ($overrides as $uid => $x) {
            if ($x['Efecto'] === 'denegar') unset($cand[$uid]);
            else $cand[$uid] = $x['Alcance'];
        }

        $coordina = [];
        if ($idServicio !== null && $cand) {
            $s = $pdo->prepare("SELECT IdUsuario FROM usuario_servicio WHERE IdServicio = :s");
            $s->bindValue(':s', $idServicio, PDO::PARAM_INT);
            $s->execute();
            $coordina = array_flip(array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN)));
        }
        foreach ($cand as $uid => $alcance) {
            if ($alcance === 'todos' || !PermisosCatalogo::admiteServicio($codigo)) { $ids[$uid] = true; }
            elseif ($idServicio !== null && isset($coordina[$uid])) { $ids[$uid] = true; }
        }

        if ($idEmpresa !== null && $idEmpresa !== '' && $ids && self::tablaEmpresasLista($pdo)) {
            // Usuarios limitados por empresa que NO incluyen esta: no se les avisa.
            $q = $pdo->prepare("SELECT IdUsuario FROM usuario_empresa GROUP BY IdUsuario HAVING SUM(IdEmpresa = :e) = 0");
            $q->bindValue(':e', (int)$idEmpresa, PDO::PARAM_INT);
            $q->execute();
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $uid) { unset($ids[(int)$uid]); }
        }

        if ($incluirAdmin) {
            try {
                $adm = $pdo->query("SELECT u.IdUsuario FROM usuario u INNER JOIN rol r ON r.IdRol = u.IdRolUsuario WHERE r.CodigoRol = 'ADMIN'");
                foreach ($adm->fetchAll(PDO::FETCH_COLUMN) as $uid) { $ids[(int)$uid] = true; }
            } catch (PDOException $e) { /* sin CodigoRol */ }
        }
        return array_map('intval', array_keys($ids));
    }

    // Rol deducido del nombre, solo para roles que aún no tienen CodigoRol (misma lógica que los strpos de antes,
    // pero con un resultado único y sin que "Coordinador de servicio" herede el acceso total de coordinación).
    public static function codigoPorNombre($tipoRol) {
        if (strpos($tipoRol, 'Administrador') !== false) return 'ADMIN';
        if (strpos($tipoRol, 'Talento Humano') !== false) return 'TALENTO_HUMANO';
        if (stripos($tipoRol, 'Coordinador de servicio') !== false) return 'COORD_SERVICIO';
        if (strpos($tipoRol, 'Coordinador') !== false) return 'COORD_ENFERMERIA';
        if (strpos($tipoRol, 'Subgerencia') !== false) return 'SUBGERENCIA';
        if (strpos($tipoRol, 'Nomina') !== false) return 'NOMINA';
        if ($tipoRol === 'Enfermero') return 'ENFERMERO';
        if ($tipoRol === 'Auxiliar') return 'AUXILIAR';
        return null;
    }

    // ------------------------------------------------------------------ internos

    private static function iniciarSesion() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    private static function tablasListas($pdo) {
        if (self::$tablasListas === null) {
            try {
                $r = $pdo->query("SHOW TABLES LIKE 'rol_accion'");
                self::$tablasListas = $r && $r->fetchColumn() !== false;
            } catch (PDOException $e) {
                self::$tablasListas = false;
            }
        }
        return self::$tablasListas;
    }

    // ¿Existe la tabla usuario_empresa (migración 2026-12-01)?
    public static function tablaEmpresasLista($pdo) {
        if (self::$tablaEmpresas === null) {
            try {
                $r = $pdo->query("SHOW TABLES LIKE 'usuario_empresa'");
                self::$tablaEmpresas = $r && $r->fetchColumn() !== false;
            } catch (PDOException $e) {
                self::$tablaEmpresas = false;
            }
        }
        return self::$tablaEmpresas;
    }

    private static function versionActual($pdo) {
        try {
            $v = $pdo->query("SELECT Valor FROM enfermeria_parametro WHERE Clave = 'PERMISOS_VERSION'")->fetchColumn();
            return $v === false ? 0 : (int)$v;
        } catch (PDOException $e) {
            return 0;
        }
    }

    private static function conectar() {
        include_once __DIR__ . '/conexionPDO.php';
        $obj = new Conexion;
        return $obj->conectar();
    }

    // Permisos de la sesión actual; los carga o recarga si hace falta. null = sin sesión.
    private static function perm() {
        self::iniciarSesion();
        $uid = (int)($_SESSION['IdUsuario'] ?? 0);
        if ($uid === 0) return null;
        $p = $_SESSION['perm'] ?? null;
        // Formato viejo (sesión abierta antes del alcance por empresa o de los permisos ver/crear/editar/eliminar de los
        // maestros): se recalcula para no dejarla sin límite ni con el permiso "gestionar" que ya no existe.
        if (!is_array($p) || (int)($p['uid'] ?? 0) !== $uid || (int)($p['formato'] ?? 0) < self::FORMATO) {
            return self::recargar($uid);
        }
        if (time() - (int)$p['chk'] >= self::REVISAR_CADA) {
            $pdo = self::conectar();
            if ($pdo) {
                $v = self::tablasListas($pdo) ? self::versionActual($pdo) : 0;
                if ($v !== (int)$p['version']) {
                    return self::recargar($uid, $pdo);
                }
                $_SESSION['perm']['chk'] = time();
            }
        }
        return $_SESSION['perm'];
    }

    private static function recargar($uid, $pdo = null) {
        if ($pdo === null) $pdo = self::conectar();
        if (!$pdo) return $_SESSION['perm'] ?? null;
        $perm = self::calcular($pdo, $uid);
        if ($perm === null) {
            unset($_SESSION['perm']);
            return null;
        }
        $_SESSION['perm'] = $perm;
        return $perm;
    }
}
