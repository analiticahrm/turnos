<?php
header('Content-Type: application/json');
include_once("../Modelo/conexionPDO.php");
$objetoConexion = new Conexion;
$conexion = $objetoConexion->conectar();
include_once("../Modelo/Empresa.php");
require_once("../Modelo/Permisos.php");
$option = (isset($_GET["Accion"]) ? $_GET["Accion"] : '');
// Crear, modificar o eliminar las empresas exige ese permiso (Roles y permisos > Maestros; 2026-12-02, antes no pedía
// ni sesión). Consultar sigue abierto: lo usan otras pantallas (asignación de turnos, bitácora, nómina).
Permisos::exigirOperacionMaestro('empresas', $option);

// Usuario limitado por empresa (Roles y permisos > Empresas que puede ver): solo ve y edita sus empresas y no crea
// empresas nuevas. Sin sesión o sin límite, todo sigue como antes.
if (Permisos::limitadoPorEmpresa()) {
    if ($option == 'Ingresar') {
        Permisos::denegar('Tu usuario está limitado a algunas empresas y no puede crear empresas nuevas.');
    }
    if ($option == 'Actualizar' || $option == 'Eliminar' || $option == 'ListarPorId') {
        Permisos::exigirEmpresa($_POST['IdEmpresa'] ?? null);
    }
    if ($option == 'ListarPorIdGet') {
        Permisos::exigirEmpresa($_GET['IdEmpresa'] ?? null);
    }
}
if ($option == 'Ingresar' || $option == 'Actualizar') {
    $IdEmpresa = $_POST["IdEmpresa"];
    $NombreEmpresa = $_POST["NombreEmpresa"];
    $ContactoEmpresa = $_POST["ContactoEmpresa"] ?? '';
    $TelefonoEmpresa = $_POST["TelefonoEmpresa"] ?? '';
    $EmailEmpresa = $_POST["EmailEmpresa"] ?? '';
    $IdEstado = $_POST["IdEstado"] ?? 1;
    $FechaCreacion = $_POST["FechaCreacion"] ?? '';
    $FechaModificacion = $_POST["FechaModificacion"] ?? '';
    $UsuarioCreacion = $_POST["UsuarioCreacion"] ?? '';
    $UsuarioModificacion = $_POST["UsuarioModificacion"] ?? '';
    $ManejaPlanta = (!empty($_POST["ManejaPlanta"]) && $_POST["ManejaPlanta"] !== '0') ? 1 : 0;
} else {
    $IdEmpresa = '';
    $NombreEmpresa = '';
    $ContactoEmpresa = '';
    $TelefonoEmpresa = '';
    $EmailEmpresa = '';
    $IdEstado = '';
    $FechaCreacion = '';
    $FechaModificacion = '';
    $UsuarioCreacion = '';
    $UsuarioModificacion = '';
    $ManejaPlanta = 0;
}

$IdEmpresa = $IdEmpresa !== '' ? htmlspecialchars($IdEmpresa) : '';
$NombreEmpresa = $NombreEmpresa !== '' ? htmlspecialchars($NombreEmpresa) : '';
$ContactoEmpresa = $ContactoEmpresa !== '' ? htmlspecialchars($ContactoEmpresa) : '';
$TelefonoEmpresa = $TelefonoEmpresa !== '' ? htmlspecialchars($TelefonoEmpresa) : '';
$EmailEmpresa = $EmailEmpresa !== '' ? htmlspecialchars($EmailEmpresa) : '';
$IdEstado = $IdEstado !== '' ? htmlspecialchars($IdEstado) : '';
$FechaCreacion = $FechaCreacion !== '' ? htmlspecialchars($FechaCreacion) : '';
$FechaModificacion = $FechaModificacion !== '' ? htmlspecialchars($FechaModificacion) : '';
$UsuarioCreacion = $UsuarioCreacion !== '' ? htmlspecialchars($UsuarioCreacion) : '';
$UsuarioModificacion = $UsuarioModificacion !== '' ? htmlspecialchars($UsuarioModificacion) : '';

$objetoEmpresa = new Empresa($conexion, $IdEmpresa, $NombreEmpresa, $ContactoEmpresa, $TelefonoEmpresa, $EmailEmpresa, $IdEstado, $FechaCreacion, $FechaModificacion, $UsuarioCreacion, $UsuarioModificacion, $ManejaPlanta);
switch ($option) {
    case "Ingresar":
        echo json_encode($objetoEmpresa->insertar());
        break;
    case "Actualizar":
        echo json_encode($objetoEmpresa->modificar());
        break;
    case "Eliminar":
        $id = (isset($_POST["IdEmpresa"]) ? $_POST["IdEmpresa"] : '');
        $objetoEmpresa->_set('_IdEmpresa', $id);
        if ($id != '') {
            echo json_encode($objetoEmpresa->eliminar());
        } else {
            echo 'Error en Id';
        }
        break;
    case "ListarPorId":
        $id = (isset($_POST["IdEmpresa"]) ? $_POST["IdEmpresa"] : '');
        if ($id != '') {
            $objetoEmpresa->_set('_IdEmpresa', $id);
            echo json_encode($objetoEmpresa->listarPorId());
        } else {
            echo 'Error en Id';
        }
        break;
    case "ListarPorIdGet":
        $id = $_GET['IdEmpresa'];
        if ($id != '') {
            $objetoEmpresa->_set('_IdEmpresa', $id);
            echo json_encode($objetoEmpresa->listarPorId());
        } else {
            echo 'Error en Id';
        }
        break;
    case "ListarPorEstado":
        $estado = $_GET['IdEstado'];
        $resultado = $objetoEmpresa->listarPorEstado($estado);
        echo json_encode(Permisos::filtrarPorEmpresa($resultado->fetchAll(PDO::FETCH_ASSOC)));
        break;
    case "DiagnosticoContratos":
        // Datos personales del personal: solo coordinación / nómina.
        include_once("guardia_nomina.php");
        exigirRolCoordinacionONomina();
        include_once("../Modelo/ReglaContrato.php");
        $diagnostico = ReglaContrato::diagnostico($conexion);
        if (Permisos::limitadoPorEmpresa()) {
            $diagnostico['incoherentes'] = Permisos::filtrarPorEmpresa($diagnostico['incoherentes']);
            $diagnostico['incoherentesActivos'] = count(array_filter($diagnostico['incoherentes'], function ($i) { return $i['Activo']; }));
        }
        echo json_encode($diagnostico);
        break;
    case "Listar":
    default:
        $resultado = $objetoEmpresa->listar();
        echo json_encode(Permisos::filtrarPorEmpresa($resultado->fetchAll(PDO::FETCH_ASSOC)));
        break;
}

$conexion = null;
$objetoConexion = null;
