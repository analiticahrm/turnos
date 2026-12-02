<?php
header('Content-Type: application/json');
include_once("guardia_nomina.php");

include_once("../Modelo/conexionPDO.php");
$objetoConexion = new Conexion;
$conexion = $objetoConexion->conectar();

include_once("../Modelo/ParametroEmpresa.php");

$option = $_GET["Accion"] ?? '';

if ($option == 'Ingresar' || $option == 'Actualizar') {
    $datos = $_POST;
} else {
    $datos = [];
}

if ($option == 'Ingresar' || $option == 'Actualizar') {
    exigirRolParametrizacionNomina();
    // Usuario limitado por empresa: solo la parametrización de sus empresas (al actualizar, la empresa es la de la
    // fila guardada, no la que diga el formulario).
    if (Permisos::limitadoPorEmpresa()) {
        $idEmpresaParam = $datos['IdEmpresa'] ?? null;
        if ($option == 'Actualizar') {
            $q = $conexion->prepare("SELECT IdEmpresa FROM turnos_parametros_empresa WHERE IdParametro = :id");
            $q->bindValue(':id', (int)($datos['IdParametro'] ?? 0), PDO::PARAM_INT);
            $q->execute();
            $idEmpresaParam = $q->fetchColumn();
        }
        Permisos::exigirEmpresa($idEmpresaParam === false ? null : $idEmpresaParam, 'No puedes cambiar la parametrización de esa empresa.');
    }
}

$objetoParametro = new ParametroEmpresa($conexion, $datos);

switch ($option) {
    case "Ingresar":
        echo json_encode($objetoParametro->insertar());
        break;
    case "Actualizar":
        echo json_encode($objetoParametro->modificar());
        break;
    case "ObtenerVigente":
        $idEmpresa = $_GET["IdEmpresa"] ?? '';
        $fecha = $_GET["Fecha"] ?? date('Y-m-d');
        if ($idEmpresa != '') {
            if (Permisos::limitadoPorEmpresa()) Permisos::exigirEmpresa($idEmpresa);
            $resultado = $objetoParametro->obtenerVigente($idEmpresa, $fecha);
            echo json_encode($resultado ?: ["success" => false, "message" => "Sin parametrización vigente para esa empresa"]);
        } else {
            echo json_encode(["success" => false, "message" => "IdEmpresa no proporcionado"]);
        }
        break;
    case "Esquema":
        // Define las secciones y los campos de la pantalla de parametrización (tipos, rangos, ayudas, defectos).
        echo json_encode(["success" => true, "grupos" => ParametroEmpresa::grupos(), "campos" => ParametroEmpresa::esquema()]);
        break;
    case "Listar":
    default:
        echo json_encode(Permisos::filtrarPorEmpresa($objetoParametro->listar()));
        break;
}

$conexion = null;
$objetoConexion = null;
