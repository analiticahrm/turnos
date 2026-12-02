<?php
// Catálogo de acciones con nombre del módulo de enfermería, nómina y administración. Es la única fuente de
// verdad de QUÉ acciones existen (código, grupo, etiqueta, si admiten alcance por servicio) y de los permisos
// por defecto de cada rol base. Agregar una acción es agregar una línea en acciones(); a qué rol se asigna se
// guarda en la base (rol_accion / usuario_accion). Las asignaciones por defecto de aquí solo se usan cuando las
// tablas de la migración 12 todavía no existen (contingencia) y como referencia de la siembra SQL
// (herramientas_pruebas/prueba_permisos.php verifica que ambas coincidan).
class PermisosCatalogo {

    // grupo => etiqueta
    public static function grupos() {
        return [
            'portal'   => 'Portal del enfermero',
            'informes' => 'Informes de agendas médicas',
            'turnos'   => 'Turnos',
            'cuadro'   => 'Cuadro de turnos',
            'cambios'  => 'Cambios de turno',
            'auditoria'=> 'Auditoría',
            'maestros' => 'Maestros de enfermería',
            'nomina'   => 'Nómina',
            'admin'    => 'Administración',
        ];
    }

    // codigo => [grupo, etiqueta, descripcion, servicio (admite alcance por servicio)]
    public static function acciones() {
        return [
            'portal.acceder'          => ['portal', 'Entrar al portal', 'Ver su calendario, sus turnos y su sueldo estimado.', false],
            'cambios.solicitar'       => ['portal', 'Solicitar cambios de turno', 'Pedir a un compañero del servicio intercambiar un turno.', false],
            'cambios.responder'       => ['portal', 'Responder cambios de turno', 'Aceptar o rechazar las solicitudes que le envían sus compañeros.', false],
            'medicos.acceder'         => ['portal', 'Ir a la vista de médicos', 'El logo de la Coordinación lo lleva a la vista de médicos (es el único camino). Quien entra al portal (Enfermero, Auxiliar o con «Entrar al portal») además necesita acceso a la Coordinación; sin ella no pasa aunque lo tenga.', false],

            'informes.diario'         => ['informes', 'Ver el informe diario', 'Consultar las agendas médicas de un día, por especialidad.', false],
            'informes.mensual'        => ['informes', 'Ver el informe mensual', 'Consultar las agendas médicas de un mes completo, con filtros y exportación.', false],

            'turnos.ver'              => ['turnos', 'Ver turnos', 'Ver la asignación y el calendario de turnos.', true],
            'turnos.editar'           => ['turnos', 'Editar turnos', 'Asignar, cambiar y mover turnos en la grilla.', true],
            'turnos.generar'          => ['turnos', 'Generar turnos', 'Generar automáticamente el cuadro del mes.', true],
            'turnos.novedad'          => ['turnos', 'Registrar novedades', 'Quitar un turno confirmado con motivo y asignar su reemplazo.', true],
            'turnos.novedad_revertir' => ['turnos', 'Deshacer novedades', 'Revertir una novedad registrada por error.', true],
            'turnos.ver_todas_empresas' => ['turnos', 'Ver turnos de todas las empresas', 'Para un usuario limitado por empresa: ve los turnos de todo el personal (asignación, calendario, cuadros, bitácora y cambios), pero solo edita los de sus empresas. La nómina y el personal siguen limitados a sus empresas. No cambia nada a quien ya ve todas.', false],
            'turnos.cubrir_otras_empresas' => ['turnos', 'Cubrir con personal de otras empresas', 'Para un usuario limitado por empresa: al registrar una novedad o mover un turno puede elegir como cobertura a personal de otras empresas. Sin este permiso solo elige personal de sus empresas. No cambia nada a quien ya ve todas.', false],

            'cuadro.confirmar'        => ['cuadro', 'Confirmar cuadro', 'Confirmar el cuadro de turnos del servicio y mes (envía los correos).', true],
            'cuadro.reabrir'          => ['cuadro', 'Reabrir cuadro', 'Volver un cuadro confirmado a borrador.', true],

            'cambios.bandeja'         => ['cambios', 'Ver solicitudes de cambio', 'Ver la bandeja de cambios de turno y recibir sus notificaciones.', true],
            'cambios.resolver'        => ['cambios', 'Aprobar o rechazar cambios', 'Resolver las solicitudes de cambio (el rechazo exige motivo).', true],
            'cambios.revertir'        => ['cambios', 'Deshacer cambios aprobados', 'Revertir un cambio de turno ya aprobado, antes de su fecha.', true],
            'cambios.cupo_otorgar'    => ['cambios', 'Otorgar cupos extra', 'Dar solicitudes de cambio adicionales a un enfermero.', false],
            'cambios.notificar'       => ['cambios', 'Recibir avisos de cambios', 'Recibir las notificaciones de cambios de turno.', true],

            'bitacora.ver'            => ['auditoria', 'Ver la bitácora', 'Consultar la traza de cambios y reemplazos de turnos.', true],

        ] + self::accionesMaestros() + [

            'nomina.ver'              => ['nomina', 'Ver nómina', 'Consultar la nómina de recargos y los datos del personal.', false],
            'nomina.calcular'         => ['nomina', 'Calcular nómina', 'Calcular la liquidación de un período.', false],
            'nomina.guardar'          => ['nomina', 'Guardar nómina', 'Guardar la liquidación de un período.', false],
            'nomina.aprobar'          => ['nomina', 'Aprobar nómina', 'Aprobar la nómina guardada (Subgerencia).', false],
            'nomina.revisar'          => ['nomina', 'Revisar nómina', 'Revisar la nómina ya aprobada (Talento Humano).', false],
            'nomina.devolver'         => ['nomina', 'Devolver nómina', 'Devolver una nómina para corrección, con motivo.', false],
            'nomina.anular'           => ['nomina', 'Anular nómina', 'Anular una liquidación guardada.', false],
            'nomina.novedades'        => ['nomina', 'Novedades de nómina', 'Registrar incapacidades, vacaciones y otras novedades.', false],
            'nomina.parametrizar'     => ['nomina', 'Parametrizar nómina', 'Parámetros por empresa, tramos de ley y sueldos por categoría.', false],

            'permisos.administrar'    => ['admin', 'Administrar roles y permisos', 'Editar la matriz de permisos, las excepciones por usuario y los servicios de los coordinadores.', false],
            'parametros.enfermeria'   => ['admin', 'Parámetros de enfermería', 'Cupo de cambios, correos y catálogo de motivos.', false],
        ];
    }

    // Maestros de enfermería con permiso por operación (pedido del usuario, 2026-12-02: poder dar "ver" sin "editar" ni
    // "eliminar"). Hasta entonces cada uno tenía un solo permiso "<maestro>.gestionar" que daba todo junto; las filas
    // viejas de la base se leen como las cuatro operaciones (expandirLegado) y la migración 2026-12-02 las convierte.
    // clave => [etiqueta, qué abarca, palabra para los mensajes]
    public static function maestros() {
        return [
            'enfermeros'    => ['Enfermeros', 'Lista de enfermeros: datos personales, contrato, empresa, perfil y servicios.', 'personal de enfermería'],
            'perfiles'      => ['Perfiles', 'Perfiles de enfermería.', 'perfiles'],
            'excepciones'   => ['Excepciones', 'Excepciones del personal (salud, estudio, etc.).', 'excepciones del personal'],
            'servicios'     => ['Áreas de servicio', 'Servicios y los perfiles que necesita cada uno.', 'servicios'],
            'generalidades' => ['Generalidades', 'Reglas generales de generación de turnos por empresa.', 'reglas de generación'],
            'tiposturno'    => ['Tipos de turno', 'Catálogo de tipos de turno.', 'tipos de turno'],
            'esquemas'      => ['Esquemas', 'Esquemas de turnos.', 'esquemas de turnos'],
            'empresas'      => ['Empresas', 'Empresas y contratos.', 'empresas'],
        ];
    }

    // operación => [etiqueta, verbo para los mensajes]. Crear, editar y eliminar solo valen junto con ver.
    public static function operaciones() {
        return [
            'ver'      => ['Ver', 'ver'],
            'crear'    => ['Crear', 'crear'],
            'editar'   => ['Editar', 'modificar'],
            'eliminar' => ['Eliminar', 'eliminar'],
        ];
    }

    private static function accionesMaestros() {
        $desc = [
            'ver'      => 'Entrar a la pantalla y consultar, sin cambiar nada.',
            'crear'    => 'Agregar registros nuevos.',
            'editar'   => 'Cambiar los registros existentes.',
            'eliminar' => 'Borrar registros.',
        ];
        $r = [];
        foreach (self::maestros() as $m => $info) {
            foreach (self::operaciones() as $op => $o) {
                $r["$m.$op"] = ['maestros', $o[0] . ' ' . mb_strtolower($info[0]), $info[0] . ': ' . mb_strtolower($desc[$op]), false];
            }
        }
        return $r;
    }

    // Los cuatro códigos de un maestro (o de todos con null).
    public static function codigosMaestro($maestro = null) {
        $r = [];
        foreach (self::maestros() as $m => $_) {
            if ($maestro !== null && $m !== $maestro) continue;
            foreach (self::operaciones() as $op => $_o) { $r[] = "$m.$op"; }
        }
        return $r;
    }

    // [maestro, operación] de un código de maestro; null si no lo es.
    public static function crudDe($codigo) {
        $partes = explode('.', (string)$codigo, 2);
        if (count($partes) === 2 && isset(self::maestros()[$partes[0]]) && isset(self::operaciones()[$partes[1]])) {
            return $partes;
        }
        return null;
    }

    // Un código guardado en la base -> códigos actuales: "<maestro>.gestionar" (permiso viejo) son las cuatro operaciones.
    public static function expandirLegado($codigo) {
        $partes = explode('.', (string)$codigo, 2);
        if (count($partes) === 2 && $partes[1] === 'gestionar' && isset(self::maestros()[$partes[0]])) {
            return self::codigosMaestro($partes[0]);
        }
        return [(string)$codigo];
    }

    // Crear, editar y eliminar de un maestro necesitan "ver" (sin ver no se entra a la pantalla): se quitan si falta.
    public static function quitarEscriturasSinVer(array $acciones) {
        foreach (self::maestros() as $m => $_) {
            if (!isset($acciones["$m.ver"])) {
                unset($acciones["$m.crear"], $acciones["$m.editar"], $acciones["$m.eliminar"]);
            }
        }
        return $acciones;
    }

    // codigo del rol => etiqueta (roles base del sistema; el resto de roles son personalizados)
    public static function rolesBase() {
        return [
            'ADMIN'            => 'Administrador',
            'SUBGERENCIA'      => 'Subgerencia',
            'TALENTO_HUMANO'   => 'Talento Humano',
            'NOMINA'           => 'Nómina',
            'COORD_ENFERMERIA' => 'Coordinador de toda enfermería',
            'COORD_SERVICIO'   => 'Coordinador de servicio',
            'ENFERMERO'        => 'Enfermero',
            'AUXILIAR'         => 'Auxiliar',
        ];
    }

    // Acciones por defecto de cada rol base: codigo de acción => alcance ('todos' | 'servicios').
    // ADMIN no figura: tiene todo por código.
    public static function porDefecto() {
        $todas = function (array $codigos, $alcance = 'todos') {
            $r = [];
            foreach ($codigos as $c) { $r[$c] = $alcance; }
            return $r;
        };
        $maestros = self::codigosMaestro(); // ver, crear, editar y eliminar de todos los maestros
        return [
            'COORD_ENFERMERIA' => $todas(array_merge(
                ['turnos.ver', 'turnos.editar', 'turnos.generar', 'turnos.novedad', 'turnos.novedad_revertir',
                 'cuadro.confirmar', 'cuadro.reabrir',
                 'cambios.bandeja', 'cambios.resolver', 'cambios.revertir', 'cambios.cupo_otorgar', 'cambios.notificar',
                 'bitacora.ver', 'medicos.acceder'],
                $maestros,
                ['nomina.ver', 'nomina.calcular', 'nomina.guardar', 'nomina.anular', 'nomina.novedades', 'parametros.enfermeria'])),
            'TALENTO_HUMANO' => $todas(array_merge(
                ['turnos.ver', 'turnos.editar', 'turnos.generar', 'turnos.novedad', 'bitacora.ver', 'medicos.acceder'],
                $maestros,
                ['nomina.ver', 'nomina.calcular', 'nomina.guardar', 'nomina.novedades', 'nomina.parametrizar', 'nomina.revisar',
                 'nomina.devolver', 'nomina.anular', 'parametros.enfermeria'])),
            'NOMINA'      => $todas(['nomina.ver', 'nomina.calcular', 'nomina.guardar', 'nomina.anular', 'nomina.novedades', 'medicos.acceder']),
            'SUBGERENCIA' => $todas(['nomina.ver', 'nomina.aprobar', 'nomina.devolver', 'medicos.acceder']),
            'COORD_SERVICIO' => $todas(
                ['turnos.ver', 'turnos.editar', 'turnos.generar', 'turnos.novedad', 'turnos.novedad_revertir', 'cuadro.confirmar',
                 'cambios.bandeja', 'cambios.resolver', 'cambios.revertir', 'cambios.notificar', 'bitacora.ver', 'medicos.acceder'],
                'servicios'),
            // medicos.acceder solo sirve si además se les da acceso a la Coordinación (Permisos::puedeVistaMedicos).
            'ENFERMERO' => $todas(['portal.acceder', 'cambios.solicitar', 'cambios.responder', 'informes.diario', 'medicos.acceder']),
            'AUXILIAR'  => $todas(['portal.acceder', 'cambios.solicitar', 'cambios.responder', 'informes.diario', 'medicos.acceder']),
        ];
    }

    // Acciones que un usuario limitado por empresa (tabla usuario_empresa) NO tiene aunque su rol o una excepción se las
    // den: afectan a todo un servicio, que mezcla personal de varias empresas (generar y limpiar arman el servicio
    // completo; confirmar o reabrir un cuadro y resolver cambios tocan a todo su personal), o cambian catálogos comunes a
    // todas las empresas. Editar turnos y registrar o deshacer novedades sí las conserva, pero el servidor las limita a
    // turnos de su personal (y la cobertura, a su personal salvo turnos.cubrir_otras_empresas).
    // Los catálogos comunes (servicios, perfiles, tipos de turno, esquemas) se quitan completos, también "ver", como cuando
    // eran un solo permiso "gestionar".
    public static function accionesSinLimiteEmpresa() {
        return array_merge([
            'turnos.generar',
            'cuadro.confirmar', 'cuadro.reabrir',
            'cambios.resolver', 'cambios.revertir', 'cambios.cupo_otorgar',
            'parametros.enfermeria',
        ], self::codigosMaestro('servicios'), self::codigosMaestro('perfiles'), self::codigosMaestro('tiposturno'),
            self::codigosMaestro('esquemas'));
    }

    public static function existe($codigo) {
        return array_key_exists($codigo, self::acciones());
    }

    // true si la acción admite alcance por servicio (si no, siempre se trata como 'todos').
    public static function admiteServicio($codigo) {
        $a = self::acciones();
        return isset($a[$codigo]) && $a[$codigo][3] === true;
    }

    // Acciones del portal: si un usuario tiene solo estas (y, si acaso, las de consulta), es un usuario de portal.
    public static function accionesPortal() {
        return ['portal.acceder', 'cambios.solicitar', 'cambios.responder'];
    }

    // Acciones de solo consulta que puede tener cualquier rol (también los de médicos): no convierten a nadie en
    // usuario del portal ni le dan acceso a la consola de coordinación. "Ir a la vista de médicos" va aquí por lo mismo:
    // la tienen casi todos los roles (migración 2026-12-02) y solo decide el logo de la Coordinación y, para quien entra
    // al portal, si puede abrir la vista de médicos.
    public static function accionesConsulta() {
        return ['informes.diario', 'informes.mensual', 'medicos.acceder'];
    }
}
