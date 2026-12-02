<?php
header('Content-Type: application/json');
include_once("../Modelo/conexionPDO.php");
$objetoConexion = new Conexion;
$conexion = $objetoConexion->conectar();

include_once("../Modelo/ExcepcionesPersonal.php");
include_once("guardia_nomina.php");

$option = $_GET["Accion"] ?? '';

// Las excepciones guardan motivos del personal (salud, estudio...). Hasta 2026-12-01 este endpoint no pedía sesión.
// Leer: quien gestiona excepciones o personal, o ve turnos (coordinadores; también capturar_fuentes.py del optimizador
// con la cookie de un coordinador). Crear, modificar o eliminar: su permiso de excepciones (2026-12-02; antes un solo
// "Gestionar excepciones"). Un usuario limitado por empresa solo ve y cambia las de personas de sus empresas.
if ($option == 'Ingresar' || $option == 'Actualizar' || $option == 'Eliminar') {
    Permisos::exigirOperacionMaestro('excepciones', $option);
} else {
    Permisos::exigirAlguna(['excepciones.ver', 'enfermeros.ver', 'turnos.ver'], false,
        'No tienes permiso para consultar las excepciones del personal.');
}
if (Permisos::limitadoPorEmpresa()) {
    // Dueña actual de la excepción (al modificar, eliminar o consultar por id).
    $idExcepcionGuardia = (int)($_POST['IdExcepcion'] ?? ($_GET['IdExcepcion'] ?? 0));
    if ($idExcepcionGuardia > 0 && in_array($option, ['Actualizar', 'Eliminar', 'ListarPorId'], true)) {
        $q = $conexion->prepare("SELECT IdPersonal FROM excepcionespersonal WHERE IdExcepcion = :i");
        $q->bindValue(':i', $idExcepcionGuardia, PDO::PARAM_INT);
        $q->execute();
        $duena = $q->fetchColumn();
        if ($duena !== false) Permisos::exigirEmpresaDePersona($conexion, $duena);
    }
    // Persona indicada en el formulario o en la consulta.
    $idPersonalGuardia = $_POST['IdPersonal'] ?? ($_GET['IdPersonal'] ?? '');
    if ($idPersonalGuardia !== '' && in_array($option, ['Ingresar', 'Actualizar', 'ListarPorPersonal', 'VerificarDisponibilidad'], true)) {
        Permisos::exigirEmpresaDePersona($conexion, $idPersonalGuardia);
    }
}

if ($option == 'Ingresar' || $option == 'Actualizar') {
    $IdExcepcion = $_POST["IdExcepcion"] ?? '';
    $IdPersonal = $_POST["IdPersonal"] ?? '';
    $TipoExcepcion = $_POST["TipoExcepcion"] ?? '';
    $FechaInicio = $_POST["FechaInicio"] ?? '';
    $FechaFin = $_POST["FechaFin"] ?? '';
    $DiaSemana = $_POST["DiaSemana"] ?? '';
    $FechaEspecifica = $_POST["FechaEspecifica"] ?? '';
    $AplicaFinSemana = isset($_POST["AplicaFinSemana"]) ? (bool)$_POST["AplicaFinSemana"] : false;
    $MaxFinesSemanaMes = $_POST["MaxFinesSemanaMes"] ?? null;
    $NoTurnosNocturnos = isset($_POST["NoTurnosNocturnos"]) ? (bool)$_POST["NoTurnosNocturnos"] : false;
    $Motivo = $_POST["Motivo"] ?? '';
    $Descripcion = $_POST["Descripcion"] ?? '';
    $Estado = isset($_POST["Estado"]) ? (bool)$_POST["Estado"] : true;
} else {
    $IdExcepcion = $IdPersonal = $TipoExcepcion = $FechaInicio = $FechaFin = '';
    $DiaSemana = $FechaEspecifica = $Motivo = $Descripcion = '';
    $AplicaFinSemana = $NoTurnosNocturnos = $Estado = false;
    $MaxFinesSemanaMes = null;
}

$IdExcepcion = htmlspecialchars($IdExcepcion);
$IdPersonal = htmlspecialchars($IdPersonal);
$TipoExcepcion = htmlspecialchars($TipoExcepcion);
$FechaInicio = htmlspecialchars($FechaInicio);
$FechaFin = htmlspecialchars($FechaFin);
$DiaSemana = htmlspecialchars($DiaSemana);
$FechaEspecifica = htmlspecialchars($FechaEspecifica);
$Motivo = htmlspecialchars($Motivo);
$Descripcion = htmlspecialchars($Descripcion);

$objetoExcepcion = new ExcepcionesPersonal(
    $conexion, $IdExcepcion, $IdPersonal, $TipoExcepcion,
    $FechaInicio, $FechaFin, $DiaSemana, $FechaEspecifica, $AplicaFinSemana,
    $MaxFinesSemanaMes, $NoTurnosNocturnos, $Motivo, $Descripcion, $Estado
);

switch ($option) {
    case "Ingresar":
        echo json_encode($objetoExcepcion->insertar());
        break;

    case "Actualizar":
        echo json_encode($objetoExcepcion->modificar());
        break;

    case "Eliminar":
        $id = $_POST["IdExcepcion"] ?? '';
        if ($id != '') {
            $objetoExcepcion->_set('_IdExcepcion', $id);
            echo json_encode($objetoExcepcion->eliminar());
        } else {
            echo json_encode(["success" => false, "message" => "ID de excepción no proporcionado"]);
        }
        break;

    case "ListarPorPersonal":
        $idPersonal = $_GET["IdPersonal"] ?? '';
        if ($idPersonal != '') {
            $objetoExcepcion->_set('_IdPersonal', $idPersonal);
            echo json_encode($objetoExcepcion->listarPorPersonal());
        } else {
            echo json_encode(["success" => false, "message" => "ID de personal no proporcionado"]);
        }
        break;

    case "ListarPorId":
        $id = $_GET["IdExcepcion"] ?? '';
        if ($id != '') {
            $objetoExcepcion->_set('_IdExcepcion', $id);
            echo json_encode($objetoExcepcion->listarPorId());
        } else {
            echo json_encode(["success" => false, "message" => "ID de excepción no proporcionado"]);
        }
        break;

    case "ListarTodas":
        echo json_encode(Permisos::filtrarPorEmpresa($objetoExcepcion->listarTodas()));
        break;

    case "VerificarDisponibilidad":
        $idPersonal = $_GET["IdPersonal"] ?? '';
        $fecha = $_GET["Fecha"] ?? '';
        $esTurnoNocturno = isset($_GET["EsTurnoNocturno"]) ? (bool)$_GET["EsTurnoNocturno"] : false;

        if ($idPersonal != '' && $fecha != '') {
            $objetoExcepcion->_set('_IdPersonal', $idPersonal);
            echo json_encode($objetoExcepcion->verificarDisponibilidad($fecha, $esTurnoNocturno));
        } else {
            echo json_encode(["success" => false, "message" => "Parámetros incompletos para verificar disponibilidad"]);
        }
        break;

    default:
        echo json_encode(["success" => false, "message" => "Acción no válida"]);
        break;
}

$conexion = null;
$objetoConexion = null;
