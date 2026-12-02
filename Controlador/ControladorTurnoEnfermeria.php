<?php
header('Content-Type: application/json');
session_start();






include_once("../Modelo/conexionPDO.php");

$option = $_GET["Accion"] ?? '';


if($option != 'ListarPorMesApi'){
    include_once("guardia_coordinacion.php");
}
// ListarPorMesApi sigue abierto sin sesión (lo usa el optimizador); Permisos solo se usa para limitar por empresa a
// quien sí tiene sesión con empresas asignadas.
require_once("../Modelo/Permisos.php");


// Ingresar / Actualizar / Eliminar / ObtenerPorId no tienen ningún cliente (la pantalla solo usa Asignar y
// ListarGrilla) y se saltaban todas las reglas de servicio, cruce y cuadro confirmado: se retiran.
if (in_array($option, ['Ingresar', 'Actualizar', 'Eliminar', 'ObtenerPorId'], true)) {
    http_response_code(410);
    echo json_encode(["success" => false, "message" => "Acción retirada: los turnos se editan con Asignar."]);
    exit;
}

$objetoConexion = new Conexion;
$conexion = $objetoConexion->conectar();

include_once("../Modelo/TurnoEnfermeria.php");

$usuarioActual = $_SESSION['NombreUsuario'] ?? '';

$objetoTurnoEnf = new TurnoEnfermeria(
    $conexion, '', '', '', '',
    0, 1, '', $usuarioActual, $usuarioActual, ''
);

function denegarServicio($mensaje) {
    http_response_code(403);
    echo json_encode(["success" => false, "message" => $mensaje]);
}

switch ($option) {
    case "Asignar":
        // Asigna / cambia / quita (IdTipoTurno vacio) el turno de una persona en una fecha.
        // Las ediciones manuales se marcan EsExcepcion=1 para que "Sobrescribir" del generador no las borre.
        $idEnfPer = $_POST["IdEnfPer"] ?? '';
        $fecha = $_POST["Fecha"] ?? '';
        $idTipoTurno = $_POST["IdTipoTurno"] ?? '';
        $esExcepcion = isset($_POST["EsExcepcion"]) ? (int)$_POST["EsExcepcion"] : 1;
        // IdServicio: servicio desde el que se edita (el principal del enfermero o uno donde figura como apoyo).
        $idServicioTurno = $_POST["IdServicio"] ?? '';

        if (!Permisos::tiene('turnos.editar')) {
            denegarServicio('No tienes permiso para editar turnos.');
            break;
        }
        // Usuario limitado por empresa: solo turnos de su personal (aunque vea los de todas las empresas).
        Permisos::exigirTurnoDeSuPersonal($conexion, $idEnfPer);
        // Coordinador de servicio: solo los servicios que coordina. El servicio efectivo se resuelve en el servidor
        // (el pedido o, si viene vacío, el principal del enfermero); nunca se confía en lo que diga el cliente.
        $permisoEditar = Permisos::serviciosPermitidos('turnos.editar');
        if ($permisoEditar !== null && ctype_digit((string)$idEnfPer)) {
            try {
                $servicioEfectivo = $objetoTurnoEnf->servicioDeContexto($idEnfPer, $idServicioTurno);
            } catch (TurnoReglaException $e) {
                echo json_encode(["success" => false, "message" => $e->getMessage()]);
                break;
            }
            if ($servicioEfectivo === null || !in_array((int)$servicioEfectivo, $permisoEditar, true)) {
                denegarServicio('No tienes permiso para editar turnos de ese servicio.');
                break;
            }
        }
        // Observacion: motivo al cambiar el tipo de un turno de un cuadro ya confirmado (para quitarlo se usa NovedadTurno).
        $actor = ['id' => (int)($_SESSION['IdUsuario'] ?? 0), 'nombre' => $usuarioActual];
        echo json_encode($objetoTurnoEnf->asignar($idEnfPer, $fecha, $idTipoTurno, $esExcepcion, $idServicioTurno, $actor, trim((string)($_POST['Observacion'] ?? ''))));
        break;

    case "MisServicios":
        // Servicios con los que puede trabajar el usuario (todos = sin restricción). La pantalla lo usa para
        // mostrar solo esos servicios; el servidor igual lo exige en cada petición.
        $permitidosVer = Permisos::serviciosPermitidos('turnos.ver');
        echo json_encode(["success" => true, "todos" => $permitidosVer === null, "servicios" => $permitidosVer === null ? [] : array_values($permitidosVer)]);
        break;

    case "ListarGrilla":
        // IdServicio vacio = todos los servicios no inactivos. Rango: Desde/Hasta (YYYY-MM-DD) o,
        // por compatibilidad, Anio/Mes.
        $idServicio = $_GET["IdServicio"] ?? '';
        $desde = $_GET["Desde"] ?? '';
        $hasta = $_GET["Hasta"] ?? '';

        // Coordinador de servicio: solo sus servicios. Sin servicio pedido se usa el suyo si tiene uno solo.
        $permitidosVer = Permisos::serviciosPermitidos('turnos.ver');
        if ($permitidosVer !== null) {
            if ($idServicio === '') {
                if (count($permitidosVer) === 1) {
                    $idServicio = (string)$permitidosVer[0];
                } else {
                    echo json_encode(["success" => false, "message" => count($permitidosVer) === 0
                        ? "No tienes servicios asignados: pide a coordinación de enfermería que te los asigne."
                        : "Elige uno de los servicios que coordinas."]);
                    break;
                }
            } elseif (!ctype_digit((string)$idServicio) || !in_array((int)$idServicio, $permitidosVer, true)) {
                denegarServicio('No tienes permiso para ver los turnos de ese servicio.');
                break;
            }
        }

        if ($desde === '' || $hasta === '') {
            $anio = (int)($_GET["Anio"] ?? date('Y'));
            $mes = (int)($_GET["Mes"] ?? date('n'));
            $desde = sprintf('%04d-%02d-01', $anio, $mes);
            $hasta = date('Y-m-t', strtotime($desde));
        }
        $dDesde = DateTime::createFromFormat('Y-m-d', $desde);
        $dHasta = DateTime::createFromFormat('Y-m-d', $hasta);
        if (!$dDesde || !$dHasta || $dDesde->format('Y-m-d') !== $desde || $dHasta->format('Y-m-d') !== $hasta || $dDesde > $dHasta) {
            echo json_encode(["success" => false, "message" => "Rango de fechas inválido"]);
            break;
        }
        if ($dDesde->diff($dHasta)->days > 62) {
            echo json_encode(["success" => false, "message" => "El rango no puede superar 62 días"]);
            break;
        }
        $grilla = $objetoTurnoEnf->listarGrilla($idServicio, $desde, $hasta);
        // Usuario limitado por empresa: solo las filas de su personal, salvo que tenga "Ver turnos de todas las empresas".
        // En los dos casos queda en solo lectura (no tiene turnos.editar).
        if (Permisos::limitadoPorEmpresaEnTurnos()) {
            $grilla['enfermeros'] = Permisos::filtrarPorEmpresa($grilla['enfermeros']);
            $grilla['sinPerfil'] = Permisos::filtrarPorEmpresaDePersona($conexion, $grilla['sinPerfil']);
            $grilla['empresas'] = Permisos::empresasPermitidas();
        }
        // JSON_INVALID_UTF8_SUBSTITUTE: un nombre con bytes heredados de la carga inicial no debe dejar la pantalla en blanco.
        echo json_encode($grilla, JSON_INVALID_UTF8_SUBSTITUTE);
        break;

    case "ListarPorMesApi":
        // GET ?Accion=ListarPorMes&Mes=11&Anio=2026[&IdServicio=3] -> turnos de enfermería de ese mes, uno por fila.
        // Exige sesión con la acción turnos.ver; un coordinador de servicio solo recibe los de sus servicios.
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            http_response_code(405);
            echo json_encode(["success" => false, "message" => "Este endpoint solo acepta GET."]);
            break;
        }
        $mes = $_GET["Mes"] ?? $_GET["mes"] ?? '';
        $anio = $_GET["Anio"] ?? $_GET["anio"] ?? $_GET["Año"] ?? $_GET["año"] ?? '';
        if (!ctype_digit((string)$mes) || !ctype_digit((string)$anio) || (int)$mes < 1 || (int)$mes > 12 || (int)$anio < 2020 || (int)$anio > 2100) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Indica el mes (1 a 12) y el año, por ejemplo: ?Accion=ListarPorMes&Mes=11&Anio=2026"]);
            break;
        }

        // Sin filtro de servicio (la variable no estaba definida y equivalía a null: todos los servicios).
        $serviciosMes = null;
        $turnosMes = $objetoTurnoEnf->listarPorMes((int)$anio, (int)$mes, $serviciosMes);
        // Con sesión limitada por empresa, solo los turnos de su personal. Sin sesión no cambia nada.
        if (Permisos::limitadoPorEmpresaEnTurnos()) {
            $turnosMes = Permisos::filtrarPorEmpresaDePersona($conexion, $turnosMes);
        }
        echo json_encode(["success" => true, "mes" => (int)$mes, "anio" => (int)$anio, "total" => count($turnosMes), "turnos" => $turnosMes], JSON_INVALID_UTF8_SUBSTITUTE);
        break;

    default:
        echo json_encode(["success" => false, "message" => "Acción no válida"]);
        break;
}

$conexion = null;
$objetoConexion = null;
