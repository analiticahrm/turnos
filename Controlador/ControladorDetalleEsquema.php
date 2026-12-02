<?php
header('Content-Type: application/json');
include_once("../Modelo/conexionPDO.php");
$objetoConexion = new Conexion;
$conexion = $objetoConexion->conectar();

include_once("../Modelo/DetalleEsquema.php");

$option = (isset($_GET["Accion"]) ? $_GET["Accion"] : '');
// Los turnos de un esquema se guardan al crear o modificar el esquema (guardarEsquema en CoordinacionEnfermeria.js):
// cambiarlos exige crear o editar esquemas (2026-12-02; antes no pedía ni sesión). Consultar sigue abierto.
require_once("../Modelo/Permisos.php");
if ($option == 'Ingresar' || $option == 'Actualizar' || $option == 'Eliminar') {
    Permisos::exigirAlguna(['esquemas.crear', 'esquemas.editar'], true, 'Tu usuario no tiene permiso para modificar los esquemas de turnos.');
}
if ($option == 'Ingresar' || $option == 'Actualizar') {
    $IdDetalle = $_POST["IdDetalle"];
    $IdEsquema = $_POST["IdEsquema"];
    $IdTipoTurno = $_POST["IdTipoTurno"];
    $Orden = $_POST["Orden"];
} else {
    $IdDetalle = '';
    $IdEsquema = '';
    $IdTipoTurno = '';
    $Orden = '';
}

$IdDetalle = htmlspecialchars($IdDetalle);
$IdEsquema = htmlspecialchars($IdEsquema);
$IdTipoTurno = htmlspecialchars($IdTipoTurno);
$Orden = htmlspecialchars($Orden);

$objetoDetalle = new DetalleEsquema($conexion, $IdDetalle, $IdEsquema, $IdTipoTurno, $Orden);

switch ($option) {
    case "Ingresar":
        echo json_encode($objetoDetalle->insertar());
        break;
    case "Actualizar":
        echo json_encode($objetoDetalle->modificar());
        break;
    case "Eliminar":
        $id = (isset($_POST["IdDetalle"]) ? $_POST["IdDetalle"] : '');
        $objetoDetalle->_set('_IdDetalle', $id);
        if ($id != '') {
            echo json_encode($objetoDetalle->eliminar());
        } else {
            echo json_encode(["success" => false, "message" => "Error en Id"]);
        }
        break;
    case "ListarPorEsquema":
        $idEsquema = (isset($_GET["IdEsquema"]) ? $_GET["IdEsquema"] : '');
        if ($idEsquema != '') {
            $resultado = $objetoDetalle->listarPorEsquema($idEsquema);
            echo json_encode($resultado);
        } else {
            echo json_encode(["success" => false, "message" => "Error en IdEsquema"]);
        }
        break;
    case "Listar":
    default:
        $resultado = $objetoDetalle->listar();
        $resultado = $resultado->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode($resultado);
        break;
}

$conexion = null;
$objetoConexion = null;
