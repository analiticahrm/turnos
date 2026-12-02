<?php
// Novedades de turno (turno quitado de un cuadro confirmado, con motivo y cobertura). Cada acción valida en el
// servidor el permiso sobre el SERVICIO DEL TURNO (un coordinador de servicio solo opera en los suyos); lo que
// mande el cliente no decide el servicio. Las que cambian algo son POST.
header('Content-Type: application/json; charset=utf-8');
session_start();
include_once("../Modelo/conexionPDO.php");
include_once("../Modelo/Permisos.php");
include_once("../Modelo/NovedadTurno.php");

function responder($datos, $codigo = 200) {
    http_response_code($codigo);
    echo json_encode($datos, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function exigirPost() {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        responder(['success' => false, 'message' => 'Esta acción solo se acepta por POST.'], 405);
    }
}
function entero($v) {
    return (is_string($v) || is_int($v)) && ctype_digit((string)$v) ? (int)$v : 0;
}

if (!Permisos::logueado()) {
    responder(['success' => false, 'sinSesion' => true, 'message' => 'Inicia sesión para continuar.'], 401);
}

$accion = $_GET['Accion'] ?? '';
$entrada = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ? $_POST : $_GET;
$objetoConexion = new Conexion;
$conexion = $objetoConexion->conectar();
if (!$conexion) responder(['success' => false, 'message' => 'No se pudo conectar con la base de datos.'], 500);
$novedades = new NovedadTurno($conexion);
$actor = ['id' => (int)($_SESSION['IdUsuario'] ?? 0), 'nombre' => $_SESSION['NombreUsuario'] ?? ''];

// Exige la acción sobre el servicio del turno indicado.
function exigirSobreTurno($novedades, $codigoAccion, $idTurno) {
    if ($idTurno <= 0) responder(['success' => false, 'message' => 'Falta el turno.'], 400);
    $servicio = $novedades->servicioDelTurno($idTurno);
    if ($servicio === null) responder(['success' => false, 'message' => 'El turno no existe o no tiene servicio.'], 404);
    Permisos::exigir($codigoAccion, $servicio);
    // Usuario limitado por empresa: solo turnos de su personal (aunque vea los de todas las empresas).
    if (Permisos::limitadoPorEmpresa()) {
        $t = $novedades->detalleTurno($idTurno);
        Permisos::exigirEmpresaDePersona($GLOBALS['conexion'], $t ? $t['IdMedico'] : 0,
            'Ese turno es de una persona que no pertenece a las empresas a tu cargo.');
    }
}

// Persona que cubre la novedad de un turno ya registrado (para deshacerla): mismo criterio que al elegirla.
function exigirCoberturaRevertible($conexion, $idSello) {
    if (Permisos::puedeCubrirConOtrasEmpresas()) return;
    $q = $conexion->prepare("SELECT te.IdEnfPer FROM turno_enfermeria te WHERE te.IdTurnoOrigen = :id LIMIT 1");
    $q->bindValue(':id', (int)$idSello, PDO::PARAM_INT);
    $q->execute();
    $idEnfPer = $q->fetchColumn();
    if ($idEnfPer !== false) Permisos::exigirQuienCubre($conexion, $idEnfPer,
        'Esta novedad la cubre personal de otra empresa: para deshacerla pide a coordinación de enfermería.');
}

try {
    switch ($accion) {
        case 'Motivos':
            Permisos::exigir('turnos.ver');
            responder(['success' => true, 'motivos' => $novedades->motivos()]);
            break;

        case 'CoberturaDisponible':
            $idTurno = entero($entrada['IdTurno'] ?? '');
            exigirSobreTurno($novedades, 'turnos.novedad', $idTurno);
            $candidatos = $novedades->coberturaDisponible($idTurno);
            // Limitado por empresa y sin "Cubrir con personal de otras empresas": solo candidatos de su personal.
            if (!Permisos::puedeCubrirConOtrasEmpresas()) {
                $candidatos = Permisos::filtrarPorEmpresaDePersona($conexion, $candidatos);
            }
            responder(['success' => true, 'candidatos' => $candidatos]);
            break;

        case 'Aplicar':
            exigirPost();
            $idTurno = entero($entrada['IdTurno'] ?? '');
            exigirSobreTurno($novedades, 'turnos.novedad', $idTurno);
            $cubre = ($entrada['IdEnfPerCubre'] ?? '') === '' ? null : entero($entrada['IdEnfPerCubre']);
            if ($cubre) Permisos::exigirQuienCubre($conexion, $cubre);
            $r = $novedades->aplicar($idTurno, $entrada['Codigo'] ?? '', $entrada['Observacion'] ?? '', $cubre, $actor);
            responder($r, $r['success'] ? 200 : 409);
            break;

        case 'AsignarCobertura':
            exigirPost();
            $idTurno = entero($entrada['IdTurno'] ?? '');
            exigirSobreTurno($novedades, 'turnos.novedad', $idTurno);
            Permisos::exigirQuienCubre($conexion, entero($entrada['IdEnfPerCubre'] ?? ''));
            $r = $novedades->asignarCobertura($idTurno, entero($entrada['IdEnfPerCubre'] ?? ''), $actor);
            responder($r, $r['success'] ? 200 : 409);
            break;

        case 'Mover':
            // Arrastrar y soltar. Mover exige editar turnos del servicio; con cuadro confirmado, además registrar novedades.
            exigirPost();
            $idTurno = entero($entrada['IdTurno'] ?? '');
            exigirSobreTurno($novedades, 'turnos.editar', $idTurno);
            $codigo = trim((string)($entrada['Codigo'] ?? ''));
            if ($codigo !== '') exigirSobreTurno($novedades, 'turnos.novedad', $idTurno);
            // Pasar el turno a otra persona es como darle la cobertura: mismo criterio de empresa.
            $origenMover = $novedades->detalleTurno($idTurno);
            if ($origenMover && (string)($entrada['IdEnfPerDestino'] ?? '') !== (string)$origenMover['IdEnfPer']) {
                Permisos::exigirQuienCubre($conexion, entero($entrada['IdEnfPerDestino'] ?? ''));
            }
            $r = $novedades->mover($idTurno, $entrada['IdEnfPerDestino'] ?? '', $entrada['Fecha'] ?? '', $codigo, $entrada['Observacion'] ?? '', $actor);
            responder($r, ($r['success'] || !empty($r['requiereMotivo'])) ? 200 : 409);
            break;

        case 'Revertir':
            exigirPost();
            $idTurno = entero($entrada['IdTurno'] ?? '');
            exigirSobreTurno($novedades, 'turnos.novedad_revertir', $idTurno);
            exigirCoberturaRevertible($conexion, $idTurno);
            $r = $novedades->revertir($idTurno, $actor);
            responder($r, $r['success'] ? 200 : 409);
            break;

        default:
            responder(['success' => false, 'message' => 'Acción no válida'], 400);
    }
} catch (PDOException $e) {
    error_log('ControladorNovedadTurno: ' . $e->getMessage());
    responder(['success' => false, 'message' => 'No se pudo completar la operación: ' . $e->getMessage()], 500);
}
