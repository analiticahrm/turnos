    <?php
    session_start();
    if (!isset($_SESSION['TipoRol'])) {
        header("location:../Vista/Login.php?mensaje=incorrecto");
    }

    ?>
    <?php

    $formulario = 'area';
    $_SESSION['Menu'] = '1';
    $rol = $_SESSION['TipoRol'];
    ?>


<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Parametrización CUPS - Honorarios</title>
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- DataTables -->
    <link rel="stylesheet" type="text/css" href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css">
    <!-- SweetAlert2 -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    
    <link rel="shortcut icon" href="../Assets/ICON/hrm.png">
    
    <link rel="stylesheet" href="css/FormularioCups.css?v1.6">
    <link rel="stylesheet" href="css/ParametrizacionCupsEditor.css?v=1.2">
</head>
<body>

    <?php include "../Vista/Menu.php"; ?>

    <!-- Overlay para sidebar en móviles -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>
    
    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="logo">
            <h3><i class="fas fa-hospital-alt me-2"></i></h3>
            <p class="small mb-0">Parametrización de CUPS</p>
        </div>
        <ul class="nav flex-column mt-4">
            <li class="nav-item">
                <a class="nav-link active" href="#" data-section="dashboard">
                    <i class="fas fa-tachometer-alt"></i> Dashboard
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="#" data-section="parametrizaciones">
                    <i class="fas fa-cogs"></i> Parametrizaciones
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="#" data-section="nueva-parametrizacion">
                    <i class="fas fa-plus-circle"></i> Nueva Parametrización
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="#" data-section="cups-medico">
                    <i class="fas fa-user-md"></i> CUPS Evento
                </a>
            </li>
        </ul>
    </div>
    
    <!-- Main Content -->
    <div class="main-content">
        <!-- Header -->
        <nav class="navbar navbar-light bg-white rounded shadow-sm mb-4">
            <div class="container-fluid">
                <button class="btn btn-outline-primary sidebar-toggle" type="button" id="sidebarToggle">
                    <i class="fas fa-bars"></i>
                </button>
                <div class="navbar-brand">
                    <h4 class="mb-0" id="page-title">Dashboard</h4>
                </div>
            </div>
        </nav>
        
        <!-- Dashboard: tablero de reglas de pago por especialidad (js/ParametrizacionCupsTablero.js) -->
        <div id="dashboard-content" class="section-content active">
            <div class="cx-tablero" id="cx-tablero">
                <header class="cx-tablero-cabecera">
                    <div>
                        <span class="cx-eyebrow">Honorarios de cirugía</span>
                        <h2>Reglas de pago por especialidad</h2>
                        <p>Cuántos CUPS de cada cirugía se le pagan al especialista y con qué porcentaje. La actividad es de los últimos 3 meses facturados.</p>
                    </div>
                    <button type="button" class="cx-btn cx-btn-pri" id="btn-nueva-rapida"><i class="fas fa-plus"></i>Nueva parametrización</button>
                </header>

                <div class="cx-cifras" id="cx-cifras" aria-live="polite"></div>

                <div class="cx-seccion-titulo">
                    <h3>Especialidades con regla</h3>
                    <span id="cx-tarjetas-nota"></span>
                </div>
                <div class="cx-tarjetas" id="cx-tarjetas">
                    <div class="cx-tarjeta cx-tarjeta-vacia"><span><span class="spinner-border spinner-border-sm me-2"></span>Cargando reglas de pago…</span></div>
                </div>

                <div id="cx-sin-regla"></div>
            </div>
        </div>

        <!-- Parametrizaciones: lista de reglas de pago, activas e inactivas (js/ParametrizacionCupsTablero.js) -->
        <div id="parametrizaciones-content" class="section-content">
            <div class="cx-tablero" id="cx-lista-seccion">
                <header class="cx-tablero-cabecera">
                    <div>
                        <span class="cx-eyebrow">Honorarios de cirugía</span>
                        <h2>Parametrizaciones</h2>
                        <p>Todas las reglas de pago por especialidad, también las desactivadas. Ábrala para cambiar la regla o sus CUPS de alto valor; una inactiva no se usa para liquidar hasta que la active.</p>
                    </div>
                    <button type="button" class="cx-btn cx-btn-pri" data-nueva><i class="fas fa-plus"></i>Nueva parametrización</button>
                </header>

                <div class="cx-lista-herramientas">
                    <div class="cx-busqueda">
                        <i class="fas fa-search" aria-hidden="true"></i>
                        <input type="search" id="cx-buscar-param" placeholder="Buscar especialidad" aria-label="Buscar parametrización por especialidad" autocomplete="off">
                    </div>
                    <div class="cx-segmentos" id="cx-filtro-estado" role="group" aria-label="Filtrar por estado"></div>
                    <span class="cx-mostrando" id="cx-param-cuenta"></span>
                </div>

                <div class="cx-panel cx-lista-param" id="cx-lista-param" role="table" aria-label="Parametrizaciones de CUPS">
                    <div class="cx-vacio-lista"><span class="spinner-border spinner-border-sm me-2"></span>Cargando parametrizaciones…</div>
                </div>
            </div>
        </div>

        <!-- Nueva / editar parametrización: editor en una sola pantalla (js/ParametrizacionCupsEditor.js) -->
        <div id="nueva-parametrizacion-content" class="section-content">
            <div class="cx-editor" id="cx-editor" data-modo="nueva">
                <header class="cx-cabecera">
                    <button type="button" class="cx-volver" id="cx-volver"><i class="fas fa-arrow-left me-2"></i>Parametrizaciones</button>
                    <div class="cx-titulo">
                        <span class="cx-eyebrow" id="cx-modo">Nueva parametrización</span>
                        <h2 id="cx-nombre">Elija una especialidad</h2>
                    </div>
                    <label class="cx-estado" title="Solo las parametrizaciones activas se usan para liquidar">
                        <input type="checkbox" id="cx-activa" checked>
                        <span class="cx-interruptor" aria-hidden="true"></span>
                        <span id="cx-activa-texto">Activa</span>
                    </label>
                </header>

                <div class="cx-cuerpo">
                    <!-- Regla de pago -->
                    <section class="cx-panel cx-regla" aria-labelledby="cx-regla-titulo">
                        <h3 id="cx-regla-titulo">Regla de pago por cirugía</h3>
                        <p class="cx-ayuda">Cuántos CUPS se le pagan al especialista en una misma cirugía.</p>

                        <div class="cx-campo" id="cx-campo-especialidad">
                            <label for="cx-especialidad">Especialidad</label>
                            <select id="cx-especialidad" class="form-select"></select>
                            <p class="cx-ayuda" id="cx-especialidad-ayuda"></p>
                        </div>

                        <div class="cx-fila">
                            <div class="cx-campo">
                                <label for="cx-base">CUPS normales que se pagan</label>
                                <div class="cx-contador">
                                    <button type="button" data-paso="-1" data-objetivo="cx-base" aria-label="Uno menos">−</button>
                                    <input type="number" id="cx-base" min="0" step="1" inputmode="numeric">
                                    <button type="button" data-paso="1" data-objetivo="cx-base" aria-label="Uno más">+</button>
                                </div>
                            </div>
                            <div class="cx-campo">
                                <label for="cx-pct-base">Porcentaje de los normales</label>
                                <div class="cx-pct">
                                    <input type="number" id="cx-pct-base" min="0" max="100" step="0.01" inputmode="decimal">
                                    <span>%</span>
                                </div>
                            </div>
                        </div>

                        <div class="cx-campo">
                            <label for="cx-maximo">Máximo de CUPS por cirugía</label>
                            <div class="cx-contador">
                                <button type="button" data-paso="-1" data-objetivo="cx-maximo" aria-label="Uno menos">−</button>
                                <input type="number" id="cx-maximo" min="1" step="1" inputmode="numeric">
                                <button type="button" data-paso="1" data-objetivo="cx-maximo" aria-label="Uno más">+</button>
                            </div>
                            <p class="cx-ayuda">Suma normales y de alto valor. Los de alto valor se pagan primero; los normales completan sin pasar el máximo. Rige desde la liquidación de diciembre 2026.</p>
                        </div>

                        <p class="cx-error" id="cx-error-regla" role="alert"></p>

                        <div class="cx-simulador">
                            <div class="cx-sim-titulo">Así se paga con esta regla</div>
                            <p class="cx-ayuda cx-ej-ayuda">Ejemplos de una sola cirugía. Son solo para leer: cambian solos si cambia la regla.</p>
                            <ul class="cx-ejemplos" id="cx-ejemplos"></ul>
                            <p class="cx-leyenda"><span class="cx-mini-cupo cx-pago-alto"></span>alto valor <span class="cx-mini-cupo cx-pago-normal"></span>normal</p>

                            <details class="cx-otro-caso">
                            <summary>Calcular otro caso</summary>
                            <div class="cx-sim-entradas">
                                <span>Si hizo</span>
                                <div class="cx-contador">
                                    <button type="button" data-paso="-1" data-objetivo="cx-sim-normales" aria-label="Un normal menos">−</button>
                                    <input type="number" id="cx-sim-normales" min="0" max="20" step="1" aria-label="CUPS normales hechos">
                                    <button type="button" data-paso="1" data-objetivo="cx-sim-normales" aria-label="Un normal más">+</button>
                                </div>
                                <span>normales y</span>
                                <div class="cx-contador">
                                    <button type="button" data-paso="-1" data-objetivo="cx-sim-altos" aria-label="Uno de alto valor menos">−</button>
                                    <input type="number" id="cx-sim-altos" min="0" max="20" step="1" aria-label="CUPS de alto valor hechos">
                                    <button type="button" data-paso="1" data-objetivo="cx-sim-altos" aria-label="Uno de alto valor más">+</button>
                                </div>
                                <span>de alto valor</span>
                            </div>
                            <div class="cx-bandeja" id="cx-bandeja"></div>
                            <div class="cx-bandeja-sobran" id="cx-bandeja-sobran"></div>
                            <p class="cx-sim-resultado" id="cx-sim-resultado" aria-live="polite"></p>
                            </details>
                        </div>
                    </section>

                    <!-- CUPS de alto valor -->
                    <section class="cx-panel cx-altos" aria-labelledby="cx-altos-titulo">
                        <h3 id="cx-altos-titulo">CUPS de alto valor <span class="cx-cuenta" id="cx-total-altos">0</span></h3>
                        <p class="cx-ayuda">Se pagan con su propio porcentaje y antes que los normales. Toque un porcentaje para ver solo sus CUPS.</p>

                        <div class="cx-porcentajes" id="cx-porcentajes"></div>

                        <div class="cx-buscador">
                            <div class="cx-buscador-fila">
                                <div class="cx-busqueda">
                                    <i class="fas fa-search" aria-hidden="true"></i>
                                    <input type="search" id="cx-buscar" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="cx-resultados" aria-autocomplete="list"
                                           aria-label="Buscar CUPS para agregar" placeholder="Agregar CUPS: código o parte del nombre">
                                </div>
                                <select id="cx-grupo" class="form-select" aria-label="Grupo quirúrgico"><option value="">Todos los grupos</option></select>
                                <label class="cx-destino" for="cx-destino">con <select id="cx-destino" class="form-select"></select></label>
                            </div>
                            <div class="cx-resultados" id="cx-resultados" role="listbox" aria-label="CUPS del catálogo"></div>
                        </div>

                        <div class="cx-lista-cabecera">
                            <input type="search" id="cx-filtrar" class="form-control" placeholder="Filtrar los agregados" aria-label="Filtrar los CUPS agregados">
                            <span class="cx-mostrando" id="cx-mostrando"></span>
                        </div>
                        <div class="cx-tabla-envoltura">
                            <table class="cx-tabla">
                                <thead>
                                    <tr>
                                        <th scope="col">Código</th>
                                        <th scope="col">Procedimiento</th>
                                        <th scope="col">Grupo</th>
                                        <th scope="col">Porcentaje</th>
                                        <th scope="col"><span class="visually-hidden">Quitar</span></th>
                                    </tr>
                                </thead>
                                <tbody id="cx-lista"></tbody>
                            </table>
                        </div>
                    </section>
                </div>

                <footer class="cx-pie">
                    <div class="cx-pie-estado" id="cx-cambios" aria-live="polite">Sin cambios</div>
                    <div class="cx-pie-acciones">
                        <button type="button" class="cx-btn cx-btn-sec" id="cx-descartar" disabled>Descartar cambios</button>
                        <button type="button" class="cx-btn cx-btn-pri" id="cx-guardar" disabled>Guardar cambios</button>
                    </div>
                </footer>
            </div>
        </div>
        <!-- CUPS por Médico Content -->
        <div id="cups-medico-content" class="section-content">
            <div class="card card-custom">
                <div class="card-header card-header-custom">
                    <i class="fas fa-user-md me-2"></i>Gestión de CUPS por Médico
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-12 mb-4">
                            <button class="btn btn-primary-custom" id="btn-nuevo-cups-medico" data-bs-toggle="modal" data-bs-target="#modal-cups-medico">
                                <i class="fas fa-plus-circle me-2"></i>Agregar CUPS a Médico
                            </button>
                        </div>
                    </div>
                    
                    <div class="row mb-3">
                        <div class="col-md-4">
                            <div class="search-box">
                                <input type="text" class="form-control" id="search-cups-medico" placeholder="Buscar por médico, código o descripción...">
                                <i class="fas fa-search"></i>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <select class="form-select" id="filter-medico-cups">
                                <option value="">Filtrar por médico</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <button class="btn btn-outline-secondary w-100" id="btn-refresh-cups-medico">
                                <i class="fas fa-sync-alt me-2"></i>Actualizar
                            </button>
                        </div>
                    </div>
                    
                    <div class="table-responsive">
                        <table class="table table-hover" id="table-cups-medico">
                            <thead>
                                <tr>
                                    <th>Médico</th>
                                    <th>Código CUPS</th>
                                    <th>Descripción</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody id="cups-medico-body">
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-4">
                                        <i class="fas fa-info-circle me-2"></i>
                                        Cargando datos...
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Modal para agregar/editar CUPS de médico -->
    <div class="modal fade" id="modal-cups-medico" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modal-cups-title">Agregar CUPS a Médico</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="form-cups-medico">
                        <input type="hidden" id="edit-id-cups-medico">
                        <div class="mb-3">
                            <label for="medico-select" class="form-label">Médico <span class="text-danger">*</span></label>
                            <select class="form-select" id="medico-select" required>
                                <option value="">Seleccione un médico</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="cups-codigo" class="form-label">Código CUPS <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="cups-codigo" placeholder="Ej: 510001" required>
                            <div class="form-text" id="cups-codigo-ayuda">Código de 6 dígitos; se valida contra el catálogo de procedimientos del hospital.</div>
                        </div>
                        <div class="mb-3">
                            <label for="cups-descripcion" class="form-label">Descripción</label>
                            <input type="text" class="form-control" id="cups-descripcion" placeholder="Si la deja vacía se usa la del catálogo">
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-primary-custom" id="btn-guardar-cups-medico">Guardar</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal para editar parametrización -->
    <div class="modal fade" id="modal-editar" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Editar Parametrización</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="modal-editar-body">
                    <!-- Contenido cargado dinámicamente -->
                </div>
            </div>
        </div>
    </div>
    
    <!-- Modal para ver detalles -->
    <div class="modal fade" id="modal-detalles" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Detalles de Parametrización</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="modal-detalles-body">
                    <!-- Contenido cargado dinámicamente -->
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="js/ParametrizacionCupsEditor.js?v=1.1"></script>
    <script src="js/ParametrizacionCupsTablero.js?v=1.0"></script>
    
    <script>
        // Variables globales
        let especialidades = [];
        let parametrizaciones = [];

        // URLs de API
        const API_ESPECIALIDADES = '../Controlador/ControladorEspecialidad.php?Accion=Listar';
        // Con las inactivas: la lista las muestra para reactivarlas; el tablero y la liquidación usan solo las activas
        const API_PARAMETRIZACIONES = '../Controlador/ControladorParametrizacionCups.php?Accion=Listar&incluirInactivas=1';

        // Inicialización
        $(document).ready(function() {
            // Tablero del dashboard (js/ParametrizacionCupsTablero.js); se pinta cuando llegan los datos
            TableroCups.iniciar({
                especialidades: () => especialidades,
                parametrizaciones: () => parametrizaciones,
                alEditar: (id) => editarParametrizacion(id),
                alVer: (id) => verDetalles(id),
                alNueva: (idEspecialidad) => parametrizarEspecialidad(idEspecialidad),
                alEvento: () => irASeccion('cups-medico'),
                alEliminar: (id, nombre) => eliminarParametrizacion(id, nombre)
            });
            cargarDashboard();
            configurarEventos();
            configurarNavegacion();
            // Editor de nueva / editar parametrización (js/ParametrizacionCupsEditor.js)
            EditorCups.iniciar({
                especialidades: () => especialidades,
                parametrizaciones: () => parametrizaciones,
                alSalir: () => mostrarSeccion(origenEditor),
                alGuardar: function() {
                    $.ajax({ url: API_PARAMETRIZACIONES, method: 'GET', dataType: 'json' })
                        .done(function(data) {
                            parametrizaciones = Array.isArray(data) ? data : [];
                            actualizarUltimasParametrizaciones();
                        })
                        .always(function() { mostrarSeccion(origenEditor); });
                }
            });
        });

        /**
         * Cambia de sección; si se sale del editor con cambios sin guardar, primero pregunta.
         * opciones: { idParametrizacion } para editar, { idEspecialidad } para crear con la especialidad elegida.
         */
        function irASeccion(section, opciones) {
            const enEditor = $('#nueva-parametrizacion-content').hasClass('active');
            const salida = enEditor ? EditorCups.confirmarSalida() : Promise.resolve(true);
            salida.then(function(ok) {
                if (!ok) return;
                if (section === 'nueva-parametrizacion' && !enEditor) {
                    // El editor vuelve (con "volver" o al guardar) a la sección desde donde se abrió
                    const actual = ($('.section-content.active').attr('id') || '').replace('-content', '');
                    origenEditor = actual === 'dashboard' ? 'dashboard' : 'parametrizaciones';
                    $('#cx-volver').html('<i class="fas fa-arrow-left me-2"></i>' + (origenEditor === 'dashboard' ? 'Dashboard' : 'Parametrizaciones'));
                }
                mostrarSeccion(section, opciones);
            });
        }
        let origenEditor = 'parametrizaciones';

        function editarParametrizacion(idParametrizacion) {
            irASeccion('nueva-parametrizacion', { idParametrizacion: idParametrizacion });
        }

        function parametrizarEspecialidad(idEspecialidad) {
            irASeccion('nueva-parametrizacion', { idEspecialidad: idEspecialidad });
        }
        
        /** Primera carga de la página: datos, tablero y la lista de parametrizaciones. */
        function cargarDashboard() {
            recargarDatosCompletos({ conLista: true, avisarErrores: true });
        }
        
        
        
        function configurarEventos() {
            // Botón toggle sidebar para móviles
            $('#sidebarToggle').click(function() {
                $('#sidebar').toggleClass('active');
                $('#sidebarOverlay').toggleClass('active');
            });
            
            // Cerrar sidebar al hacer clic en overlay
            $('#sidebarOverlay').click(function() {
                $('#sidebar').removeClass('active');
                $(this).removeClass('active');
            });
            
            // Botones de navegación principal
            $('#btn-nueva-rapida').click(function() {
                irASeccion('nueva-parametrizacion');
            });

            // Eventos para búsquedas
            $('#search-especialidades').keyup(filtrarEspecialidades);
            

        }
        
        function configurarNavegacion() {
            $('.sidebar .nav-link').click(function(e) {
                e.preventDefault();
                const section = $(this).data('section');
                mostrarSeccion(section);
                
                if ($(window).width() < 768) {
                    $('#sidebar').removeClass('active');
                    $('#sidebarOverlay').removeClass('active');
                }
            });
        }
        
        function mostrarSeccion(section) {           
            // Ocultar todas las secciones
            $('.section-content').removeClass('active');
            
            // Mostrar la sección seleccionada
            $(`#${section}-content`).addClass('active');
            
            // Actualizar título
            const titulos = {
                'dashboard': 'Dashboard',
                'parametrizaciones': 'Parametrizaciones de CUPS',
                'nueva-parametrizacion': 'Nueva Parametrización',
                'especialidades': 'Especialidades',
                'reportes': 'Reportes y Estadísticas'
            };
            $('#page-title').text(titulos[section] || 'Dashboard');
            
            // Actualizar navegación activa
            $('.sidebar .nav-link').removeClass('active');
            $(`.sidebar .nav-link[data-section="${section}"]`).addClass('active');
            
            // Cargar datos específicos de la sección
            if (section === 'nueva-parametrizacion') {
                EditorCups.abrirNueva();
            } else if (section === 'parametrizaciones') {
                // Solo recargar si no estamos ya en esta sección
                if (section !== ultimaSeccion) {
                    ultimaSeccion = section;
                    cargarParametrizacionesCompleto();
                }
            } else if (section === 'dashboard') {
                // Recargar datos del dashboard solo si es necesario
                recargarDatosCompletos();
            }
        }

        // Agrega esta variable al inicio con las otras variables globales
        let ultimaSeccion = '';
        
        function actualizarListaEspecialidades() {
            const select = $('#especialidad-select');
            select.empty();
            select.append('<option value="">Seleccione una especialidad</option>');
            
            especialidades.forEach(esp => {
                select.append(`<option value="${esp.IdEspecialidad}">${esp.NombreEspecialidad}</option>`);
            });
        }
        
        /** Repinta el tablero del dashboard con las parametrizaciones ya cargadas (antes: tabla "Últimas parametrizaciones"). */
        function actualizarUltimasParametrizaciones() {
            TableroCups.refrescar();
        }

/** Pinta la lista de la sección Parametrizaciones (js/ParametrizacionCupsTablero.js). */
function cargarParametrizacionesCompleto() {
    TableroCups.pintarLista();
}
        
        function cargarEspecialidadesCompleto() {
            const tbody = $('#especialidades-body');
            tbody.empty();
            
            if (especialidades.length === 0) {
                tbody.append(`
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">
                            <i class="fas fa-info-circle me-2"></i>
                            No hay especialidades registradas
                        </td>
                    </tr>
                `);
                return;
            }
            
            especialidades.forEach(esp => {
                // Verificar si la especialidad ya está parametrizada
                const parametrizada = parametrizaciones.some(p => p.IdEspecialidad == esp.IdEspecialidad);
                
                const fila = `
                    <tr>
                        <td>${esp.IdEspecialidad || 'N/A'}</td>
                        <td>${esp.NombreEspecialidad || 'Sin nombre'}</td>
                        <td>
                            <span class="badge ${esp.LiquidarEspecialidad == 1 ? 'bg-info' : 'bg-secondary'}">
                                ${esp.LiquidarEspecialidad == 1 ? 'Sí' : 'No'}
                            </span>
                        </td>
                        <td>
                            <span class="badge ${esp.EstadoEspecialidad == 1 ? 'bg-success' : 'bg-secondary'}">
                                ${esp.EstadoEspecialidad == 1 ? 'Activo' : 'Inactivo'}
                            </span>
                        </td>
                        <td>
                            <span class="badge ${parametrizada ? 'bg-success' : 'bg-warning'}">
                                ${parametrizada ? 'Parametrizada' : 'Sin parametrizar'}
                            </span>
                        </td>
                        <td>
                            ${!parametrizada ? `
                                <button class="btn btn-sm btn-primary" onclick="parametrizarEspecialidad(${esp.IdEspecialidad || 0}, '${esp.NombreEspecialidad || 'Sin nombre'}')">
                                    <i class="fas fa-cogs me-1"></i> Parametrizar
                                </button>
                            ` : `
                                <button class="btn btn-sm btn-outline-primary" onclick="verParametrizacionEspecialidad(${esp.IdEspecialidad || 0})">
                                    <i class="fas fa-eye"></i>
                                </button>
                            `}
                        </td>
                    </tr>
                `;
                tbody.append(fila);
            });
            
            // Inicializar DataTable si hay datos
            if (especialidades.length > 0) {
                setTimeout(() => {
                    if ($.fn.DataTable.isDataTable('#table-especialidades')) {
                        $('#table-especialidades').DataTable().destroy();
                    }
                    $('#table-especialidades').DataTable({
                        language: {
                            url: '//cdn.datatables.net/plug-ins/1.13.4/i18n/es-ES.json'
                        },
                        pageLength: 10,
                        responsive: true,
                        dom: '<"top"lf>rt<"bottom"ip><"clear">'
                    });
                }, 100);
            }
        }
        
        
        
        
        
        

        /** Máximo de CUPS por cirugía de una parametrización (antes de la migración no existe: es la cantidad base). */
        function maximoCupsDe(param) {
            const maximo = parseInt(param.CantidadMaximaCups, 10);
            return maximo > 0 ? maximo : (parseInt(param.CantidadCupsBase, 10) || 0);
        }
        
        
        
        
        
        
        
        
        
        
        
        
        
        
        
        

        
        function formatoMoneda(valor) {
            return new Intl.NumberFormat('es-CO', { 
                style: 'currency', 
                currency: 'COP',
                minimumFractionDigits: 0,
                maximumFractionDigits: 0
            }).format(valor);
        }
        
        function getColorPorcentaje(porcentaje) {
            // Colores diferentes para diferentes porcentajes
            const colores = {
                '15': '#3498db',
                '25': '#2ecc71',
                '45': '#e74c3c',
                'default': '#9b59b6'
            };
            
            return colores[porcentaje] || colores.default;
        }
/**
 * Vuelve a traer especialidades y parametrizaciones y repinta el tablero (al entrar al Dashboard).
 * opciones: { conLista: también la tabla de Parametrizaciones, avisarErrores: mostrar alerta si falla }
 */
function recargarDatosCompletos(opciones) {
    opciones = opciones || {};
    $.ajax({ url: API_ESPECIALIDADES, method: 'GET', dataType: 'json' })
        .done(function(data) {
            especialidades = Array.isArray(data) ? data : [];
            actualizarListaEspecialidades();
            TableroCups.refrescar();
        })
        .fail(function() {
            if (opciones.avisarErrores) Swal.fire('Error', 'No se pudieron cargar las especialidades', 'error');
        });

    $.ajax({ url: API_PARAMETRIZACIONES, method: 'GET', dataType: 'json' })
        .done(function(data) {
            parametrizaciones = Array.isArray(data) ? data : [];
            if (opciones.conLista) cargarParametrizacionesCompleto();
            TableroCups.refrescar(!opciones.conLista); // al volver al Dashboard también se actualiza la actividad
        })
        .fail(function() {
            if (opciones.avisarErrores) Swal.fire('Error', 'No se pudieron cargar las parametrizaciones', 'error');
            TableroCups.refrescar();
        });
}

function verDetalles(idParametrizacion) {
    const param = parametrizaciones.find(p => p.IdParametrizacion == idParametrizacion);
    if (!param) {
        Swal.fire('Error', 'Parametrización no encontrada', 'error');
        return;
    }
    
    // Obtener los detalles desde el backend
    $.ajax({
        url: '../Controlador/ControladorParametrizacionCups.php?Accion=ObtenerPorId&IdParametrizacion=' + idParametrizacion,
        method: 'GET',
        dataType: 'json',
        success: function(response) {
            if (response && response.detalles) {
                mostrarModalDetalles(param, response.detalles);
            } else {
                mostrarModalDetalles(param, []);
            }
        },
        error: function() {
            mostrarModalDetalles(param, []);
        }
    });
}

function mostrarModalDetalles(param, detalles) {
    // Separar CUPS base y alto costo
    const cupsBase = detalles.filter(d => d.EsAltoCosto == 0);
    const cupsAltoCosto = detalles.filter(d => d.EsAltoCosto == 1);
    
    // Agrupar CUPS alto costo por porcentaje
    const gruposPorcentaje = {};
    cupsAltoCosto.forEach(cup => {
        const porcentaje = cup.PorcentajeAplicado || 0;
        if (!gruposPorcentaje[porcentaje]) {
            gruposPorcentaje[porcentaje] = [];
        }
        gruposPorcentaje[porcentaje].push(cup);
    });
    
    let detallesHTML = '';
    
    // CUPS Base
    detallesHTML += `
        <div class="mb-4">
            <h6><i class="fas fa-list me-2 text-success"></i>CUPS Base (${cupsBase.length}) - ${param.PorcentajeBase}%</h6>
            <div style="max-height: 200px; overflow-y: auto;">
    `;
    
    
    detallesHTML += `
            </div>
        </div>
    `;
    
    // CUPS Alto Costo
    detallesHTML += `
        <div class="mb-4">
            <h6><i class="fas fa-list me-2 text-warning"></i>CUPS Alto Valor</h6>
    `;
    
    if (Object.keys(gruposPorcentaje).length > 0) {
        for (const [porcentaje, cups] of Object.entries(gruposPorcentaje)) {
            detallesHTML += `
                <div class="porcentaje-grupo mb-3">
                    <div class="porcentaje-header">
                        <div class="porcentaje-titulo">
                            <i class="fas fa-percentage me-2"></i>
                            Porcentaje: <strong>${porcentaje}%</strong>
                            <span class="badge bg-warning ms-2">${cups.length} CUPS</span>
                        </div>
                    </div>
                    <div class="cups-seleccionados-container">
            `;
            
            cups.forEach(cup => {
                detallesHTML += `
                    <div class="mb-1">
                        <small>• ${cup.CupsCodigo}: ${cup.Procedimiento ? cup.Procedimiento.substring(0, 80) + '...' : 'Sin nombre'}</small>
                    </div>
                `;
            });
            
            detallesHTML += `
                    </div>
                </div>
            `;
        }
    } else {
        detallesHTML += '<p class="text-muted">No hay CUPS de alto valor registrados</p>';
    }
    
    detallesHTML += `</div>`;
    
    const modalContent = `
        <div class="row">
            <div class="col-md-12">
                <h6>Información General</h6>
                <table class="table table-sm">
                    <tr><td><strong>ID:</strong></td><td>${param.IdParametrizacion || 'N/A'}</td></tr>
                    <tr><td><strong>Especialidad:</strong></td><td>${param.NombreEspecialidad || 'Sin nombre'}</td></tr>
                    <tr><td><strong>CUPS Base:</strong></td><td>${param.CantidadCupsBaseActual || 0}</td></tr>
                    <tr><td><strong>CUPS Alto Valor:</strong></td><td>${param.CantidadCupsAltoCosto || 0}</td></tr>
                    <tr><td><strong>Máximo por cirugía:</strong></td><td>${maximoCupsDe(param)} CUPS (base + alto valor)</td></tr>
                    <tr><td><strong>% Base:</strong></td><td>${param.PorcentajeBase || 0}%</td></tr>
                    <tr><td><strong>% Alto Valor:</strong></td><td>${param.PorcentajesAltoCosto || 'No definido'}</td></tr>
                    <tr><td><strong>Estado:</strong></td><td>${param.EstadoParametrizacion == 1 ? 'Activo' : 'Inactivo'}</td></tr>
                </table>
            </div>
        </div>
        <div class="row mt-4">
            <div class="col-12">
                <h6>Detalle de CUPS</h6>
                ${detallesHTML}
            </div>
        </div>
    `;
    
    $('#modal-detalles-body').html(modalContent);   
    $('#modal-detalles').modal('show');
}
        






        
function eliminarParametrizacion(idParametrizacion, nombreEspecialidad) {
    Swal.fire({
        title: `¿Eliminar la parametrización de ${nombreEspecialidad}?`,
        text: 'Se borra la regla con sus CUPS de alto valor y sus cirugías dejan de sumar honorarios en las liquidaciones que no se han guardado. Si solo quiere pausarla, ábrala con Editar y desactívela.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Eliminar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#e74c3c',
        showLoaderOnConfirm: true,
        preConfirm: () => {
            return new Promise((resolve, reject) => {
                $.ajax({
                    url: '../Controlador/ControladorParametrizacionCups.php?Accion=Eliminar',
                    method: 'POST',
                    data: { IdParametrizacion: idParametrizacion },
                    dataType: 'json',
                    success: function(response) {
                        if (response && response.success) {
                            resolve(response);
                        } else {
                            reject(response.error || 'Error al eliminar');
                        }
                    },
                    error: function(xhr, status, error) {
                        reject('Error de conexión: ' + error);
                    }
                });
            });
        }
    }).then((result) => {
        if (result.isConfirmed && result.value && result.value.success) {
            Swal.fire(
                '¡Eliminado!',
                'Parametrización eliminada correctamente.',
                'success'
            ).then(() => {
                // Recargar parametrizaciones desde el servidor
                // Recargar parametrizaciones desde el servidor
                $.ajax({
                    url: API_PARAMETRIZACIONES,
                    method: 'GET',
                    dataType: 'json',
                    success: function(data) {
                        parametrizaciones = Array.isArray(data) ? data : [];
                        
                        // Actualizar dashboard
                        actualizarUltimasParametrizaciones();
                        
                        // Si estamos en la sección de parametrizaciones, actualizar la tabla
                        if ($('#parametrizaciones-content').hasClass('active')) {
                            cargarParametrizacionesCompleto();
                        }
                        
                        // Mostrar la sección de parametrizaciones
                        mostrarSeccion('parametrizaciones');
                    },
                    error: function() {
                        parametrizaciones = [];
                        mostrarSeccion('parametrizaciones');
                    }
                });
            });
        }
    }).catch((error) => {
        Swal.fire('Error', error, 'error');
    });
}
        
        
        function filtrarEspecialidades() {
            const term = $('#search-especialidades').val().toLowerCase();
            
            $('#table-especialidades tbody tr').each(function() {
                const text = $(this).text().toLowerCase();
                $(this).toggle(text.includes(term));
            });
        }       

        
        // Funciones globales para acceso desde HTML
        window.verDetalles = verDetalles;
        window.editarParametrizacion = editarParametrizacion;
        window.eliminarParametrizacion = eliminarParametrizacion;
        window.parametrizarEspecialidad = parametrizarEspecialidad;
        window.verParametrizacionEspecialidad = function(id) {
            const param = parametrizaciones.find(p => p.IdEspecialidad == id);
            if (param) {
                verDetalles(param.IdParametrizacion);
            } else {
                Swal.fire('No encontrada', 'Esta especialidad no tiene parametrización activa', 'info');
            }
        };
        
        
        // ============================================
        // SECCIÓN: CUPS POR MÉDICO
        // ============================================
        
        // Variables para CUPS por Médico
        let cupsMedicoData = [];
        let medicosList = [];
        
        // URLs de API para CUPS por Médico
        const API_CUPS_MEDICO = '../Controlador/ControladorCupsEvento.php';
        const API_MEDICOS = '../Controlador/ControladorMedico.php?Accion=listarfull';
        
        // Cargar médicos para el select
        function cargarMedicosSelect() {
            $.ajax({
                url: API_MEDICOS,
                method: 'GET',
                dataType: 'json',
                success: function(data) {
                    medicosList = Array.isArray(data) ? data : [];
                    const selectMedico = $('#medico-select');
                    const filterMedico = $('#filter-medico-cups');
                    
                    selectMedico.empty();
                    filterMedico.empty();
                    
                    selectMedico.append('<option value="">Seleccione un médico</option>');
                    filterMedico.append('<option value="">Filtrar por médico</option>');
                    
                    medicosList.forEach(medico => {
                        const nombre = medico.NombreMedico || `${medico.Nombre} ${medico.Apellido}` || 'Sin nombre';
                        selectMedico.append(`<option value="${medico.IdMedico}">${nombre}</option>`);
                        filterMedico.append(`<option value="${medico.IdMedico}">${nombre}</option>`);
                    });
                },
                error: function(xhr, status, error) {
                    console.error('Error cargando médicos:', error);
                }
            });
        }
        
        // Cargar lista de CUPS por médico
        function cargarCupsMedico() {
            $('#cups-medico-body').html(`
                <tr>
                    <td colspan="4" class="text-center py-4">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Cargando...</span>
                        </div>
                        <p class="mt-2">Cargando datos...</p>
                    </td>
                </tr>
            `);
            
            $.ajax({
                url: API_CUPS_MEDICO + '?Accion=Listar',
                method: 'GET',
                dataType: 'json',
                success: function(data) {
                    cupsMedicoData = Array.isArray(data) ? data : [];
                    renderCupsMedicoTable(cupsMedicoData);
                },
                error: function(xhr, status, error) {
                    console.error('Error cargando CUPS por médico:', error);
                    $('#cups-medico-body').html(`
                        <tr>
                            <td colspan="4" class="text-center text-danger py-4">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                Error al cargar los datos
                            </td>
                        </tr>
                    `);
                }
            });
        }
        
        // Renderizar tabla de CUPS por médico
        function renderCupsMedicoTable(data) {
            // Destruir la DataTable ANTES de tocar el tbody: destroy() vuelve a poner las filas que tenía guardadas,
            // y si se hace después tapa las nuevas (no se veía lo recién guardado ni funcionaba el filtro por médico).
            clearTimeout(window.temporizadorTablaCupsMedico);
            if ($.fn.DataTable.isDataTable('#table-cups-medico')) {
                $('#table-cups-medico').DataTable().destroy();
            }
            const tbody = $('#cups-medico-body');
            tbody.empty();

            if (data.length === 0) {
                tbody.html(`
                    <tr>
                        <td colspan="4" class="text-center text-muted py-4">
                            <i class="fas fa-info-circle me-2"></i>
                            No hay CUPS asignados a médicos
                        </td>
                    </tr>
                `);
                return;
            }
            
            data.forEach(item => {
                // item.Cups es el OID del procedimiento; item.CupsCodigo, el código CUPS de 6 dígitos.
                const codigo = item.CupsCodigo || `OID ${item.Cups}`;
                const fila = `
                    <tr data-id="${item.IdCupsEvento}">
                        <td>${item.NombreMedico || 'Sin nombre'}</td>
                        <td>${codigo}<small class="text-muted d-block">OID ${item.Cups}</small></td>
                        <td>${item.Descripcion || '-'}</td>
                        <td class="actions">
                            <button class="btn btn-sm btn-outline-primary btn-editar-cups-medico" data-id="${item.IdCupsEvento}" data-medico="${item.NombreMedico || ''}" data-cups="${codigo}">
                                <i class="fas fa-edit"></i>
                            </button>
                            <button class="btn btn-sm btn-outline-danger btn-eliminar-cups-medico" data-id="${item.IdCupsEvento}" data-medico="${item.NombreMedico || ''}" data-cups="${codigo}">
                                <i class="fas fa-trash"></i>
                            </button>
                        </td>
                    </tr>
                `;
                tbody.append(fila);
            });
            
            // Inicializar DataTable con las filas recién pintadas
            window.temporizadorTablaCupsMedico = setTimeout(() => {
                if ($.fn.DataTable.isDataTable('#table-cups-medico')) {
                    return;
                }
                $('#table-cups-medico').DataTable({
                    language: {
                        url: '//cdn.datatables.net/plug-ins/1.13.4/i18n/es-ES.json'
                    },
                    pageLength: 10,
                    responsive: true,
                    ordering: true,
                    columnDefs: [
                        { targets: [3], orderable: false }
                    ]
                });
            }, 100);
        }
        
        // Guardar nuevo CUPS para médico
        function guardarCupsMedico() {
            const id = $('#edit-id-cups-medico').val();
            const medicoId = $('#medico-select').val();
            const cups = $('#cups-codigo').val().trim();
            const descripcion = $('#cups-descripcion').val().trim();
            
            if (!medicoId) {
                Swal.fire('Error', 'Debe seleccionar un médico', 'error');
                return;
            }
            
            if (!cups) {
                Swal.fire('Error', 'Debe ingresar el código CUPS', 'error');
                return;
            }
            
            const accion = id ? 'Actualizar' : 'Ingresar';
            const data = {
                Accion: accion,
                IdMedico: medicoId,
                Cups: cups,
                Descripcion: descripcion
            };
            
            if (id) {
                data.IdCupsEvento = id;
            }
            
            Swal.fire({
                title: id ? '¿Actualizar CUPS?' : '¿Guardar CUPS?',
                text: id ? 'Esta acción actualizará el CUPS asignado al médico.' : 'Esta acción asignará este CUPS al médico seleccionado.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: id ? 'Actualizar' : 'Guardar',
                cancelButtonText: 'Cancelar',
                showLoaderOnConfirm: true,
                preConfirm: () => {
                    return new Promise((resolve, reject) => {
                        $.ajax({
                            url: API_CUPS_MEDICO + '?Accion=' + accion,
                            method: 'POST',
                            data: data,
                            dataType: 'json',
                            success: function(response) {
                                if (response && (response.success === true || response === true)) {
                                    resolve(response);
                                } else {
                                    reject(response.message || response.error || 'Error al guardar');
                                }
                            },
                            error: function(xhr, status, error) {
                                reject('Error de conexión: ' + error);
                            }
                        });
                    });
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    Swal.fire('Éxito', id ? 'CUPS actualizado correctamente' : 'CUPS asignado correctamente', 'success');
                    $('#modal-cups-medico').modal('hide');
                    resetFormCupsMedico();
                    cargarCupsMedico();
                }
            }).catch((error) => {
                Swal.fire('Error', error, 'error');
            });
        }
        
        // Editar CUPS de médico
        function editarCupsMedico(id, medico, cups) {
            $.ajax({
                url: API_CUPS_MEDICO + '?Accion=ListarPorId',
                method: 'POST',
                data: { IdCupsEvento: id },
                dataType: 'json',
                success: function(response) {
                    if (response && response.length > 0) {
                        const item = response[0];
                        $('#edit-id-cups-medico').val(item.IdCupsEvento);
                        $('#medico-select').val(item.IdMedico);
                        $('#cups-codigo').val(item.CupsCodigo || '');
                        $('#cups-descripcion').val(item.Descripcion || '');
                        $('#modal-cups-title').text('Editar CUPS de Médico');
                        $('#modal-cups-medico').modal('show');
                    } else {
                        Swal.fire('Error', 'No se encontró el registro', 'error');
                    }
                },
                error: function(xhr, status, error) {
                    Swal.fire('Error', 'Error al cargar los datos', 'error');
                }
            });
        }
        
        // Eliminar CUPS de médico
        function eliminarCupsMedico(id, nombreMedico, cupsCodigo) {
            Swal.fire({
                title: '¿Eliminar CUPS?',
                text: `Esta acción eliminará la asignación del CUPS ${cupsCodigo} al médico ${nombreMedico}.`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Eliminar',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#e74c3c',
                showLoaderOnConfirm: true,
                preConfirm: () => {
                    return new Promise((resolve, reject) => {
                        $.ajax({
                            url: API_CUPS_MEDICO + '?Accion=Eliminar',
                            method: 'POST',
                            data: { IdCupsEvento: id },
                            dataType: 'json',
                            success: function(response) {
                                if (response && (response.success === true || response === true)) {
                                    resolve(response);
                                } else {
                                    reject(response.message || response.error || 'Error al eliminar');
                                }
                            },
                            error: function(xhr, status, error) {
                                reject('Error de conexión: ' + error);
                            }
                        });
                    });
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    Swal.fire('Eliminado', 'CUPS eliminado correctamente', 'success');
                    cargarCupsMedico();
                }
            }).catch((error) => {
                Swal.fire('Error', error, 'error');
            });
        }
        
        // Resetear formulario de CUPS por médico
        function resetFormCupsMedico() {
            $('#form-cups-medico')[0].reset();
            $('#edit-id-cups-medico').val('');
            $('#medico-select').val('');
            $('#cups-codigo').val('');
            $('#cups-descripcion').val('');
            $('#cups-codigo-ayuda').removeClass('text-success text-danger')
                .text('Código de 6 dígitos; se valida contra el catálogo de procedimientos del hospital.');
            $('#modal-cups-title').text('Agregar CUPS a Médico');
        }

        // Muestra el procedimiento del código escrito (o avisa que no existe) antes de guardar.
        function validarCodigoCupsMedico() {
            const codigo = $('#cups-codigo').val().trim();
            const ayuda = $('#cups-codigo-ayuda');
            if (!codigo) {
                return;
            }
            ayuda.removeClass('text-success text-danger').text('Buscando en el catálogo...');
            $.ajax({
                url: API_CUPS_MEDICO + '?Accion=BuscarCodigo',
                method: 'POST',
                data: { Cups: codigo },
                dataType: 'json',
                success: function(response) {
                    if ($('#cups-codigo').val().trim() !== codigo) {
                        return; // el usuario ya cambió el código
                    }
                    if (response && response.success) {
                        ayuda.addClass('text-success').text(`${response.Cups} — ${response.Procedimiento}`);
                        if (!$('#cups-descripcion').val().trim()) {
                            $('#cups-descripcion').val(response.Procedimiento);
                        }
                    } else {
                        ayuda.addClass('text-danger').text((response && response.message) || 'Código no encontrado');
                    }
                },
                error: function() {
                    ayuda.addClass('text-danger').text('No se pudo consultar el catálogo');
                }
            });
        }
        
        // Filtrar tabla de CUPS por médico
        function filtrarCupsMedico() {
            const searchTerm = $('#search-cups-medico').val().toLowerCase();
            const filterMedico = $('#filter-medico-cups').val();
            
            let filteredData = [...cupsMedicoData];
            
            if (searchTerm) {
                filteredData = filteredData.filter(item => {
                    const medico = (item.NombreMedico || '').toLowerCase();
                    const cups = `${item.CupsCodigo || ''} ${item.Cups || ''}`.toLowerCase();
                    const descripcion = (item.Descripcion || '').toLowerCase();
                    return medico.includes(searchTerm) || cups.includes(searchTerm) || descripcion.includes(searchTerm);
                });
            }

            if (filterMedico) {
                // Se compara por documento: un mismo médico puede tener varias filas (IdMedico) en medico.
                const elegido = medicosList.find(m => m.IdMedico == filterMedico);
                const documento = elegido ? String(elegido.DocumentoMedico) : null;
                filteredData = filteredData.filter(item =>
                    documento ? String(item.DocumentoMedico) === documento : item.IdMedico == filterMedico);
            }
            
            renderCupsMedicoTable(filteredData);
        }
        
        // ============================================
        // CONFIGURACIÓN DE EVENTOS ADICIONALES
        // ============================================
        
        function configurarEventosCupsMedico() {
            // Botón guardar CUPS médico
            $('#btn-guardar-cups-medico').off('click').on('click', guardarCupsMedico);
            $('#cups-codigo').off('change').on('change', validarCodigoCupsMedico);
            
            // Eventos para botones dinámicos (usando event delegation)
            $(document).on('click', '.btn-editar-cups-medico', function() {
                const id = $(this).data('id');
                const medico = $(this).data('medico');
                const cups = $(this).data('cups');
                editarCupsMedico(id, medico, cups);
            });
            
            $(document).on('click', '.btn-eliminar-cups-medico', function() {
                const id = $(this).data('id');
                const medico = $(this).data('medico');
                const cups = $(this).data('cups');
                eliminarCupsMedico(id, medico, cups);
            });
            
            // Búsqueda y filtros
            $('#search-cups-medico').off('keyup').on('keyup', filtrarCupsMedico);
            $('#filter-medico-cups').off('change').on('change', filtrarCupsMedico);
            $('#btn-refresh-cups-medico').off('click').on('click', cargarCupsMedico);
            
            // Resetear modal al cerrar
            $('#modal-cups-medico').off('hidden.bs.modal').on('hidden.bs.modal', resetFormCupsMedico);
        }
        
        // Modificar la función mostrarSeccion para incluir la nueva sección
        function mostrarSeccionActualizada(section, opciones) {
            opciones = opciones || {};
            // Ocultar todas las secciones
            $('.section-content').removeClass('active');

            // Mostrar la sección seleccionada
            $(`#${section}-content`).addClass('active');

            // Actualizar título
            const titulos = {
                'dashboard': 'Dashboard',
                'parametrizaciones': 'Parametrizaciones de CUPS',
                'nueva-parametrizacion': opciones.idParametrizacion ? 'Editar parametrización' : 'Nueva Parametrización',
                'cups-medico': 'CUPS por Médico'
            };
            $('#page-title').text(titulos[section] || 'Dashboard');

            // Actualizar navegación activa
            $('.sidebar .nav-link').removeClass('active');
            $(`.sidebar .nav-link[data-section="${opciones.idParametrizacion ? 'parametrizaciones' : section}"]`).addClass('active');
            window.scrollTo(0, 0);

            // Cargar datos específicos de la sección
            if (section === 'nueva-parametrizacion') {
                if (opciones.idParametrizacion) EditorCups.abrirEdicion(opciones.idParametrizacion);
                else EditorCups.abrirNueva(opciones.idEspecialidad);
            } else if (section === 'parametrizaciones') {
                cargarParametrizacionesCompleto();
            } else if (section === 'dashboard') {
                recargarDatosCompletos();
            } else if (section === 'cups-medico') {
                cargarCupsMedico();
            }
        }
        
        // Sobrescribir la función mostrarSeccion existente
        const originalMostrarSeccion = window.mostrarSeccion;
        window.mostrarSeccion = function(section, opciones) {
            mostrarSeccionActualizada(section, opciones);
        };
        
        // Inicializar eventos de CUPS por médico después de cargar todo
        $(document).ready(function() {
            // ... código existente ...
            
            // Inicializar sección de CUPS por médico
            cargarMedicosSelect();
            configurarEventosCupsMedico();
            
            // Agregar nueva opción al sidebar si no existe
            if ($('.sidebar .nav-link[data-section="cups-medico"]').length === 0) {
                $('.sidebar .nav').append(`
                    <li class="nav-item">
                        <a class="nav-link" href="#" data-section="cups-medico">
                            <i class="fas fa-user-md"></i> CUPS por Médico
                        </a>
                    </li>
                `);
            }
            
            // Reconfigurar navegación después de agregar nuevo elemento
            $('.sidebar .nav-link').off('click').on('click', function(e) {
                e.preventDefault();
                const section = $(this).data('section');
                irASeccion(section); // pregunta antes si hay cambios sin guardar en el editor

                if ($(window).width() < 768) {
                    $('#sidebar').removeClass('active');
                    $('#sidebarOverlay').removeClass('active');
                }
            });
        });
                
    </script>
</body>
</html>