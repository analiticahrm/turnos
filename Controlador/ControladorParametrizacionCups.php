<?php
// Incluir configuración CORS
include_once("cors_config.php");

// Activar reporte de errores para depuración
error_reporting(E_ALL);
ini_set('display_errors', 1);



try {
    include_once("../Modelo/conexionPDO.php");
    $objetoConexion = new Conexion;
    $conexion = $objetoConexion->conectar();
    
    include_once("../Modelo/ParametrizacionCups.php");
    
    $option = (isset($_GET["Accion"]) ? $_GET["Accion"] : '');
    
    if ($option == 'Ingresar' || $option == 'Actualizar') {
        $IdParametrizacion = $_POST["IdParametrizacion"] ?? '';
        $IdEspecialidad = $_POST["IdEspecialidad"] ?? '';
        $CantidadCupsBase = $_POST["CantidadCupsBase"] ?? 1;
        $PorcentajeBase = $_POST["PorcentajeBase"] ?? 0;
        $EstadoParametrizacion = $_POST["EstadoParametrizacion"] ?? 1;

        // Máximo de CUPS a pagar por cirugía (base + alto valor). Vacío = igual a la cantidad de CUPS base (el tope de antes).
        $CantidadMaximaCups = trim((string)($_POST["CantidadMaximaCups"] ?? ''));
        if ($CantidadMaximaCups === '') {
            $CantidadMaximaCups = (int)$CantidadCupsBase;
        }
        if (!ctype_digit((string)$CantidadMaximaCups) || !ctype_digit((string)$CantidadCupsBase)) {
            echo json_encode(array("success" => false, "error" => "La cantidad de CUPS base y el máximo por cirugía deben ser números enteros"));
            exit;
        }
        $CantidadMaximaCups = (int)$CantidadMaximaCups;
        if ($CantidadMaximaCups < 1 || $CantidadMaximaCups < (int)$CantidadCupsBase) {
            echo json_encode(array("success" => false, "error" => "El máximo de CUPS por cirugía debe ser al menos 1 y no puede ser menor que la cantidad de CUPS base"));
            exit;
        }

        // Procesar porcentajes de alto valor
        $porcentajesAltoValor = array();
        if (isset($_POST["porcentajesAltoValor"])) {
            $porcentajesAltoValor = json_decode($_POST["porcentajesAltoValor"], true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new Exception("Error decodificando porcentajesAltoValor: " . json_last_error_msg());
            }
        }
        
        // Procesar detalles de CUPS base
        $detalles = array();
        
        // Si hay CUPS base, crear registros ficticios
        if ($CantidadCupsBase > 0) {
            for ($i = 0; $i < $CantidadCupsBase; $i++) {
                $detalles[] = array(
                    'OID' => 'BASE_' . ($i + 1),
                    'Procedimiento' => 'CUPS Base ' . ($i + 1),
                    'Cups' => '00000' . ($i + 1),
                    'GrupoQuiCodigo' => '00',
                    'GrupoQuiNombre' => 'CUPS Base',
                    'Tipo' => 'Base',
                    'EsAltoCosto' => 0,
                    'Porcentaje' => $PorcentajeBase
                );
            }
        }
        
        // Agregar CUPS de alto valor con sus porcentajes específicos
        if (!empty($porcentajesAltoValor) && is_array($porcentajesAltoValor)) {
            foreach ($porcentajesAltoValor as $grupo) {
                $porcentaje = $grupo['porcentaje'] ?? 0;
                if (isset($grupo['cups']) && is_array($grupo['cups'])) {
                    foreach ($grupo['cups'] as $cup) {
                        $detalles[] = array(
                            'OID' => $cup['OID'] ?? '',
                            'Procedimiento' => $cup['Procedimiento'] ?? '',
                            'Cups' => $cup['Cups'] ?? '',
                            'GrupoQuiCodigo' => $cup['GrupoQuiCodigo'] ?? '',
                            'GrupoQuiNombre' => $cup['GrupoQuiNombre'] ?? '',
                            'Tipo' => $cup['Tipo'] ?? '',
                            'EsAltoCosto' => 1,
                            'Porcentaje' => $porcentaje
                        );
                    }
                }
            }
        }
                
        // Sanitizar inputs
        $IdEspecialidad = htmlspecialchars($IdEspecialidad);
        $CantidadCupsBase = htmlspecialchars($CantidadCupsBase);
        $PorcentajeBase = htmlspecialchars($PorcentajeBase);
        $EstadoParametrizacion = htmlspecialchars($EstadoParametrizacion);
        
    } else {
        $IdParametrizacion = '';
        $IdEspecialidad = '';
        $CantidadCupsBase = '';
        $PorcentajeBase = '';
        $EstadoParametrizacion = '';
        $CantidadMaximaCups = null;
        $detalles = array();
    }

    $objetoParametrizacion = new ParametrizacionCups(
        $conexion,
        $IdParametrizacion,
        $IdEspecialidad,
        $CantidadCupsBase,
        $PorcentajeBase,
        $EstadoParametrizacion,
        $CantidadMaximaCups
    );
    
    switch ($option) {
        case "Ingresar":
            
            // Verificar si ya existe una parametrización para esta especialidad
            if ($objetoParametrizacion->verificarExistente($IdEspecialidad)) {
                echo json_encode(array("success" => false, "error" => "Ya existe una parametrización para esta especialidad"));
                break;
            }
            
            $objetoParametrizacion->setDetalles($detalles);
            $resultado = $objetoParametrizacion->insertar();
            
            echo json_encode($resultado);
            break;
            
        case "Actualizar":
            // Verificar si ya existe otra parametrización para esta especialidad
            if ($objetoParametrizacion->verificarExistente($IdEspecialidad, $IdParametrizacion)) {
                echo json_encode(array("success" => false, "error" => "Ya existe otra parametrización para esta especialidad"));
                break;
            }
            
            $objetoParametrizacion->setDetalles($detalles);
            echo json_encode($objetoParametrizacion->modificar());
            break;
            
        case "Eliminar":
            $id = $_POST["IdParametrizacion"] ?? '';
            if ($id != '') {
                $objetoParametrizacion->_set('_IdParametrizacion', $id);
                echo json_encode($objetoParametrizacion->eliminar());
            } else {
                echo json_encode(array("success" => false, "error" => "ID requerido"));
            }
            break;
            
        case "Listar":
            // incluirInactivas=1: también las desactivadas (FormularioCups las muestra para poder reactivarlas)
            $resultado = $objetoParametrizacion->listar(($_GET['incluirInactivas'] ?? '') === '1');
            echo json_encode($resultado);
            break;
        case "ObtenerCompleto":
            $id = $_POST["IdParametrizacion"] ?? $_GET["IdParametrizacion"] ?? '';
            if ($id != '') {
                $objetoParametrizacion->_set('_IdParametrizacion', $id);
                $resultado = $objetoParametrizacion->obtenerCompleto();
                echo json_encode($resultado);
            } else {
                echo json_encode(array("success" => false, "error" => "ID requerido"));
            }
            break;
        case "ResumenTablero":
            // Actividad por especialidad (últimos 3 meses facturados) y CUPS por evento, para el tablero. Solo lee.
            echo json_encode($objetoParametrizacion->resumenTablero(3));
            break;

        case "ListarPorEspecialidad":
            $IdEspecialidad = $_POST["IdEspecialidad"] ?? $_GET["IdEspecialidad"] ?? '';
            if ($IdEspecialidad != '') {
                $resultado = $objetoParametrizacion->listarPorEspecialidad($IdEspecialidad);
                echo json_encode($resultado);
            } else {
                echo json_encode(array("success" => false, "error" => "ID de especialidad requerido"));
            }
            break;
            
        case "ObtenerPorId":
            $id = $_POST["IdParametrizacion"] ?? $_GET["IdParametrizacion"] ?? '';
            if ($id != '') {
                $objetoParametrizacion->_set('_IdParametrizacion', $id);
                $resultado = $objetoParametrizacion->obtenerPorId();
                echo json_encode($resultado);
            } else {
                echo json_encode(array("success" => false, "error" => "ID requerido"));
            }
            break;
            
        case "ListarCupsExternos":
            // Endpoint para obtener la lista de cups desde el API externo
            // La URL y la clave del API viven en Modelo/CatalogoCups.php (también las usa CUPS Evento).
            include_once("../Modelo/CatalogoCups.php");
            list($httpCode, $response) = CatalogoCups::descargar(30);
            
            if ($httpCode == 200 && $response) {
                $data = json_decode($response, true);
                echo json_encode($data);
            } else {
                // Si falla el API externo, devolver datos de ejemplo
                echo json_encode(array(
                    "success" => true,
                    "data" => array(
                        "data" => array(
                            array(
                                "OID" => "1",
                                "Procedimiento" => "RESECCIÓN DE PTERIGION REPRODUCIDO (NASAL O TEMPORAL) CON INJERTO",
                                "Cups" => "103105",
                                "GrupoQuiCodigo" => "08",
                                "GrupoQuiNombre" => "GRUPO QUIRURGICO 08",
                                "Tipo" => "Procedimiento Qx"
                            ),
                            array(
                                "OID" => "3",
                                "Procedimiento" => "COLECISTOSTOMÍA VÍA ABIERTA",
                                "Cups" => "510001",
                                "GrupoQuiCodigo" => "08",
                                "GrupoQuiNombre" => "GRUPO QUIRURGICO 08",
                                "Tipo" => "Procedimiento Qx"
                            ),
                            array(
                                "OID" => "5",
                                "Procedimiento" => "BIOPSIA DE CONJUNTIVA",
                                "Cups" => "102101",
                                "GrupoQuiCodigo" => "04",
                                "GrupoQuiNombre" => "GRUPO QUIRURGICO 04",
                                "Tipo" => "Procedimiento Qx"
                            )
                        )
                    )
                ));
            }
            break;
            
        default:
            echo json_encode(array("success" => false, "error" => "Acción no válida: " . $option));
            break;
    }
    
    $conexion = null;
    $objetoConexion = null;
    
} catch (Exception $e) {
    // Capturar cualquier excepción y devolverla como JSON
    http_response_code(500);
    echo json_encode(array(
        "success" => false, 
        "error" => "Error interno del servidor: " . $e->getMessage(),
        "trace" => $e->getTraceAsString()
    ));
    
}