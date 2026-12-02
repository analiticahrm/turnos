<?php
header('Content-Type: application/json');
include_once("guardia_nomina.php");
exigirRolCoordinacionONomina();
include_once("../Modelo/conexionPDO.php");
$objetoConexion = new Conexion;
$conexion = $objetoConexion->conectar();

include_once("../Modelo/NominaNovedad.php");

$option = $_GET["Accion"] ?? '';
$objeto = new NominaNovedad($conexion);
$usuario = $_SESSION['IdUsuario'] ?? '';

// Usuario limitado por empresa: solo novedades de personas de sus empresas (la persona nueva y, al modificar o
// eliminar, también la dueña actual de la novedad).
function exigirEmpresaDeNovedad($conexion, $idNovedad) {
    if (!Permisos::limitadoPorEmpresa() || (int)$idNovedad <= 0) return;
    $q = $conexion->prepare("SELECT IdMedico FROM nomina_novedad WHERE IdNovedad = :i");
    $q->bindValue(':i', (int)$idNovedad, PDO::PARAM_INT);
    $q->execute();
    $idMedico = $q->fetchColumn();
    if ($idMedico !== false) Permisos::exigirEmpresaDePersona($conexion, $idMedico);
}

switch ($option) {
    case "Guardar":
        exigirEmpresaDeNovedad($conexion, $_POST['IdNovedad'] ?? 0);
        if (!empty($_POST['IdMedico'])) Permisos::exigirEmpresaDePersona($conexion, $_POST['IdMedico']);
        echo json_encode($objeto->guardar($_POST, $usuario));
        break;

    case "Eliminar":
        exigirEmpresaDeNovedad($conexion, $_POST['IdNovedad'] ?? 0);
        echo json_encode($objeto->eliminar($_POST['IdNovedad'] ?? 0));
        break;

    case "Catalogos":
        $cats = [];
        foreach (NominaNovedad::categoriasHoras() as $k => $v) $cats[$k] = $v[0];
        echo json_encode(["success" => true, "tipos" => NominaNovedad::tipos(), "conceptosDias" => NominaNovedad::conceptosDias(), "categoriasHoras" => $cats]);
        break;

    case "Listar":
    default:
        $novedades = $objeto->listar($_GET['Anio'] ?? date('Y'), $_GET['Mes'] ?? date('n'), $_GET['IdMedico'] ?? null);
        echo json_encode(["success" => true, "novedades" => Permisos::filtrarPorEmpresa($novedades, 'IdEmpresa')]);
        break;
}

$conexion = null;
$objetoConexion = null;
