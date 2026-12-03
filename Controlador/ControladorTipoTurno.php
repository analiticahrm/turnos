<?php
header('Content-Type: application/json');
include_once("../Modelo/conexionPDO.php");
$objetoConexion = new Conexion;
$conexion = $objetoConexion->conectar();

include_once("../Modelo/TipoTurno.php");

$option = (isset($_GET["Accion"]) ? $_GET["Accion"] : '');
// Crear, modificar o eliminar los tipos de turno exige ese permiso (Roles y permisos > Maestros; 2026-12-02, antes no pedía
// ni sesión). Consultar sigue abierto: lo usan otras pantallas (asignación de turnos, bitácora, nómina).
require_once("../Modelo/Permisos.php");
Permisos::exigirOperacionMaestro('tiposturno', $option);
if ($option == 'Ingresar' || $option == 'Actualizar') {
    $IdTipoTurno = $_POST["IdTipoTurno"];
    $Codigo = $_POST["Codigo"];
    $Nombre = $_POST["Nombre"];
    $HoraInicio = $_POST["HoraInicio"];
    $HoraFin = $_POST["HoraFin"];
    $Horas = $_POST["Horas"];
    $Descripcion = $_POST["Descripcion"];
} else {
    $IdTipoTurno = '';
    $Codigo = '';
    $Nombre = '';
    $HoraInicio = '';
    $HoraFin = '';
    $Horas = '';
    $Descripcion = '';
}

$IdTipoTurno = htmlspecialchars($IdTipoTurno);
$Codigo = htmlspecialchars($Codigo);
$Nombre = htmlspecialchars($Nombre);
$HoraInicio = htmlspecialchars($HoraInicio);
$HoraFin = htmlspecialchars($HoraFin);
$Horas = htmlspecialchars($Horas);
$Descripcion = htmlspecialchars($Descripcion);

// Almuerzo (opcional, 2026-12-02): la persona está de HoraInicio a HoraFin, pero el almuerzo no se trabaja ni se paga.
// La duración se calcula aquí (de la entrada a la salida, menos el almuerzo) y no se toma la que manda el navegador.
if ($option == 'Ingresar' || $option == 'Actualizar') {
    $DescansoInicio = trim((string)($_POST["DescansoInicio"] ?? ''));
    $DescansoFin = trim((string)($_POST["DescansoFin"] ?? ''));
    // Una pantalla abierta antes de esta versión no manda el almuerzo: se conserva el que ya tiene el tipo.
    if (!array_key_exists("DescansoInicio", $_POST) && $option == 'Actualizar' && TipoTurno::descansoDisponible($conexion)) {
        $actual = (new TipoTurno($conexion, $IdTipoTurno, '', '', '', '', '', ''))->listarPorId();
        $DescansoInicio = $actual ? (string)$actual['DescansoInicio'] : '';
        $DescansoFin = $actual ? (string)$actual['DescansoFin'] : '';
        if (TipoTurno::errorDescanso($HoraInicio, $HoraFin, $DescansoInicio, $DescansoFin) !== null) {
            echo json_encode(["success" => false, "message" => "Este tipo de turno tiene almuerzo. Recargue la página (F5) para editarlo."]);
            exit;
        }
    }
    $hayDescanso = $DescansoInicio !== '' || $DescansoFin !== '';
    if ($hayDescanso && !TipoTurno::descansoDisponible($conexion)) {
        echo json_encode(["success" => false, "message" => "Falta correr la migración del almuerzo (migraciones/2026-12-02_almuerzo_tipoturno.sql)."]);
        exit;
    }
    $error = TipoTurno::errorDescanso($HoraInicio, $HoraFin, $DescansoInicio, $DescansoFin);
    if ($error !== null) {
        echo json_encode(["success" => false, "message" => $error]);
        exit;
    }
    $Horas = TipoTurno::horasTrabajadas($HoraInicio, $HoraFin, $DescansoInicio, $DescansoFin);
}

$objetoTipoTurno = new TipoTurno($conexion, $IdTipoTurno, $Codigo, $Nombre, $HoraInicio, $HoraFin, $Horas, $Descripcion);
if (!empty($hayDescanso)) {
    $objetoTipoTurno->_set('_DescansoInicio', $DescansoInicio);
    $objetoTipoTurno->_set('_DescansoFin', $DescansoFin);
}

switch ($option) {
    case "Ingresar":
        echo json_encode($objetoTipoTurno->insertar());
        break;
    case "Actualizar":
        echo json_encode($objetoTipoTurno->modificar());
        break;
    case "Eliminar":
        $id = (isset($_POST["IdTipoTurno"]) ? $_POST["IdTipoTurno"] : '');
        $objetoTipoTurno->_set('_IdTipoTurno', $id);
        if ($id != '') {
            echo json_encode($objetoTipoTurno->eliminar());
        } else {
            echo json_encode(["success" => false, "message" => "Error en Id"]);
        }
        break;
    case "ListarPorId":
        $id = (isset($_POST["IdTipoTurno"]) ? $_POST["IdTipoTurno"] : '');
        if ($id != '') {
            $objetoTipoTurno->_set('_IdTipoTurno', $id);
            echo json_encode($objetoTipoTurno->listarPorId());
        } else {
            echo json_encode(["success" => false, "message" => "Error en Id"]);
        }
        break;
    case "ListarPorCodigo":
        $codigo = $_GET['Codigo'];
        echo json_encode($objetoTipoTurno->listarPorCodigo($codigo));
        break;
    case "Listar":
    default:
        $resultado = $objetoTipoTurno->listar();
        echo json_encode($resultado->fetchAll(PDO::FETCH_ASSOC));
        break;
}

$conexion = null;
$objetoConexion = null;
