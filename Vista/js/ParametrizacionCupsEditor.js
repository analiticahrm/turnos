/*
 * Editor de parametrización de CUPS por especialidad (Vista/FormularioCups.php).
 *
 * Una sola pantalla para crear o editar: la regla de pago a la izquierda (CUPS normales, su porcentaje y el máximo
 * por cirugía, con un simulador), los CUPS de alto valor a la derecha (buscar y agregar, cambiar el porcentaje en
 * la misma fila, quitar) y un único "Guardar cambios" abajo que dice qué cambió antes de guardar.
 *
 * Guarda con el mismo controlador de siempre (ControladorParametrizacionCups.php, Accion=Ingresar / Actualizar) y el
 * mismo formato (porcentajesAltoValor = [{porcentaje, cups:[{OID, Procedimiento, Cups, ...}]}]).
 * La regla de pago es la de Modelo/Cirugia2.php: alto valor primero hasta el máximo; normales hasta su cantidad
 * sin pasar el máximo.
 *
 * Uso: EditorCups.iniciar({ alGuardar: fn(nombreEspecialidad), alSalir: fn() });
 *      EditorCups.abrirNueva([idEspecialidad]); EditorCups.abrirEdicion(idParametrizacion);
 *      EditorCups.confirmarSalida() -> Promise<boolean>
 */
window.EditorCups = (function () {
    'use strict';

    const API_PARAM = '../Controlador/ControladorParametrizacionCups.php';
    const API_ESPECIALIDADES = '../Controlador/ControladorEspecialidad.php?Accion=Listar';
    const MAX_VISIBLES = 40;      // resultados de búsqueda que se pintan
    const MAX_AGREGAR_TODOS = 300;
    const CATALOGO_MINIMO = 50;   // menos que esto = el API falló y llegó la lista de ejemplo del controlador

    // especialidades / parametrizaciones: funciones que devuelven las listas que ya cargó la página
    let opciones = { alGuardar: null, alSalir: null, especialidades: null, parametrizaciones: null };
    let iniciado = false;
    let especialidadesPropias = null;
    let catalogo = null;          // [{OID, Cups, Procedimiento, GrupoQuiCodigo, GrupoQuiNombre, Tipo, _txt}]
    let cargandoCatalogo = null;
    let errorCatalogo = '';
    let estado = null;
    let inicial = null;
    let filtroPct = null;
    let destinoPct = null;
    let resultados = [];
    let enfocado = -1;
    let sim = { normales: 2, altos: 2 };
    let guardando = false;
    let editandoChip = null;      // porcentaje cuyo chip está en modo edición; 'nuevo' para el chip de agregar

    const el = (id) => document.getElementById(id);

    /* ------------------------------------------------------------------ utilidades */
    function esc(texto) {
        return String(texto ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }
    function normalizar(texto) {
        return String(texto ?? '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
    }
    function pct(n) {
        return Number(n).toLocaleString('es-CO', { maximumFractionDigits: 2 }) + ' %';
    }
    function redondear(n) {
        return Math.round(Number(n) * 100) / 100;
    }
    function plural(n, uno, varios) {
        return n + ' ' + (n === 1 ? uno : varios);
    }
    const aviso = () => (window.Swal ? Swal.mixin({ toast: true, position: 'top-end', timer: 2600, showConfirmButton: false, timerProgressBar: true }) : null);

    function estadoVacio() {
        return { id: null, idEspecialidad: '', nombre: '', activa: true, base: 2, pctBase: 10, maximo: 2, porcentajes: [], cups: new Map() };
    }
    function foto(e) {
        return {
            idEspecialidad: String(e.idEspecialidad || ''),
            activa: !!e.activa,
            base: e.base,
            pctBase: redondear(e.pctBase),
            maximo: e.maximo,
            cups: new Map([...e.cups.values()].map((c) => [c.OID, c.porcentaje])),
        };
    }
    function porcentajesConCups() {
        const cuenta = new Map();
        estado.cups.forEach((c) => cuenta.set(c.porcentaje, (cuenta.get(c.porcentaje) || 0) + 1));
        return cuenta;
    }

    /* ------------------------------------------------------------------ datos */
    function cargarCatalogo(forzar) {
        if (catalogo && !forzar) return Promise.resolve(catalogo);
        if (cargandoCatalogo && !forzar) return cargandoCatalogo;
        errorCatalogo = '';
        pintarResultados();
        cargandoCatalogo = $.ajax({ url: API_PARAM + '?Accion=ListarCupsExternos', dataType: 'json', timeout: 60000 })
            .then((r) => {
                const filas = (r && r.data && Array.isArray(r.data.data)) ? r.data.data : [];
                catalogo = filas.map((c) => ({
                    OID: String(c.OID),
                    Cups: String(c.Cups ?? ''),
                    Procedimiento: c.Procedimiento ?? '',
                    GrupoQuiCodigo: c.GrupoQuiCodigo ?? '',
                    GrupoQuiNombre: c.GrupoQuiNombre ?? '',
                    Tipo: c.Tipo ?? '',
                    _txt: normalizar((c.Cups ?? '') + ' ' + (c.Procedimiento ?? '')),
                }));
                if (catalogo.length < CATALOGO_MINIMO) {
                    errorCatalogo = `Solo llegaron ${catalogo.length} CUPS del catálogo del hospital: el servicio no respondió completo.`;
                }
                pintarGrupos();
                buscar();
                return catalogo;
            })
            .catch(() => {
                catalogo = null;
                errorCatalogo = 'No se pudo cargar el catálogo de CUPS del hospital.';
                pintarResultados();
                return null;
            })
            .always(() => { cargandoCatalogo = null; });
        return cargandoCatalogo;
    }

    function listaEspecialidades() {
        const dePagina = typeof opciones.especialidades === 'function' ? opciones.especialidades() : null;
        return (Array.isArray(dePagina) && dePagina.length) ? dePagina : (especialidadesPropias || []);
    }
    function listaParametrizaciones() {
        const dePagina = typeof opciones.parametrizaciones === 'function' ? opciones.parametrizaciones() : null;
        return Array.isArray(dePagina) ? dePagina : [];
    }
    function asegurarEspecialidades() {
        if (listaEspecialidades().length) return $.Deferred().resolve(listaEspecialidades()).promise();
        return $.ajax({ url: API_ESPECIALIDADES, dataType: 'json' }).then((d) => {
            especialidadesPropias = Array.isArray(d) ? d : [];
            return especialidadesPropias;
        }, () => $.Deferred().resolve([]).promise());
    }

    /* ------------------------------------------------------------------ abrir */
    function abrirNueva(idEspecialidad) {
        estado = estadoVacio();
        if (idEspecialidad) estado.idEspecialidad = String(idEspecialidad);
        inicial = foto(estadoVacio());
        prepararVista('nueva');
        asegurarEspecialidades().then(() => {
            pintarEspecialidades();
            if (estado.idEspecialidad) elegirEspecialidad(estado.idEspecialidad);
        });
        cargarCatalogo();
    }

    function abrirEdicion(idParametrizacion) {
        estado = estadoVacio();
        inicial = foto(estado);
        prepararVista('cargando');
        $.ajax({ url: API_PARAM + '?Accion=ObtenerCompleto&IdParametrizacion=' + encodeURIComponent(idParametrizacion), dataType: 'json' })
            .done((d) => {
                if (!d || !d.IdParametrizacion) {
                    Swal.fire('No se pudo abrir', 'No se encontró la parametrización. Vuelva a la lista y ábrala de nuevo.', 'error');
                    return;
                }
                const base = parseInt(d.CantidadCupsBase, 10) || 0;
                const maximo = parseInt(d.CantidadMaximaCups, 10) || base || 1;
                estado = {
                    id: d.IdParametrizacion,
                    idEspecialidad: String(d.IdEspecialidad),
                    nombre: d.NombreEspecialidad || '',
                    activa: String(d.EstadoParametrizacion) === '1',
                    base,
                    pctBase: redondear(d.PorcentajeBase || 0),
                    maximo,
                    porcentajes: [],
                    cups: new Map(),
                };
                ((d.detalles && d.detalles.porcentajesAltoValor) || []).forEach((grupo) => {
                    const p = redondear(grupo.porcentaje);
                    if (!estado.porcentajes.includes(p)) estado.porcentajes.push(p);
                    (grupo.cups || []).forEach((c) => {
                        estado.cups.set(String(c.OIDCups), {
                            OID: String(c.OIDCups),
                            Cups: String(c.CupsCodigo ?? ''),
                            Procedimiento: c.Procedimiento ?? '',
                            GrupoQuiCodigo: c.GrupoQuiCodigo ?? '',
                            GrupoQuiNombre: c.GrupoQuiNombre ?? '',
                            Tipo: c.Tipo ?? '',
                            porcentaje: p,
                        });
                    });
                });
                estado.porcentajes.sort((a, b) => a - b);
                inicial = foto(estado);
                prepararVista('edicion');
            })
            .fail(() => Swal.fire('No se pudo abrir', 'Falló la conexión al cargar la parametrización. Intente de nuevo.', 'error'));
        cargarCatalogo();
    }

    function prepararVista(modo) {
        filtroPct = null;
        destinoPct = estado.porcentajes[0] ?? null;
        editandoChip = null;
        enfocado = -1;
        sim = { normales: Math.max(estado.base, 1), altos: Math.max(estado.maximo - estado.base, 1) };
        el('cx-buscar').value = '';
        el('cx-filtrar').value = '';
        el('cx-grupo').value = '';
        el('cx-error-regla').textContent = '';
        el('cx-editor').dataset.modo = modo;
        el('cx-campo-especialidad').hidden = modo !== 'nueva';
        cargarReglaEnCampos();
        pintarTodo();
    }

    /* ------------------------------------------------------------------ pintar */
    function pintarTodo() {
        pintarCabecera();
        pintarSimulador();
        pintarPorcentajes();
        pintarDestino();
        pintarResultados();
        pintarLista();
        pintarPie();
    }

    function pintarCabecera() {
        const modo = el('cx-editor').dataset.modo;
        el('cx-modo').textContent = modo === 'nueva' ? 'Nueva parametrización' : 'Editar parametrización';
        el('cx-nombre').textContent = modo === 'cargando' ? 'Cargando…' : (estado.nombre || 'Elija una especialidad');
        el('cx-activa').checked = !!estado.activa;
        el('cx-activa-texto').textContent = estado.activa ? 'Activa' : 'Inactiva';
    }

    function cargarReglaEnCampos() {
        el('cx-base').value = estado.base;
        el('cx-pct-base').value = estado.pctBase;
        el('cx-maximo').value = estado.maximo;
        ['cx-base', 'cx-pct-base', 'cx-maximo', 'cx-especialidad'].forEach((id) => el(id).classList.remove('cx-invalido'));
    }

    function pintarEspecialidades() {
        const ocupadas = new Set(listaParametrizaciones().map((p) => String(p.IdEspecialidad)));
        const lista = listaEspecialidades().slice().sort((a, b) => String(a.NombreEspecialidad).localeCompare(String(b.NombreEspecialidad), 'es'));
        const sel = el('cx-especialidad');
        sel.innerHTML = '<option value="">Seleccione la especialidad</option>' + lista.map((e) => {
            const id = String(e.IdEspecialidad);
            const ya = ocupadas.has(id);
            return `<option value="${esc(id)}" ${ya ? 'disabled' : ''}>${esc(e.NombreEspecialidad)}${ya ? ' — ya tiene parametrización' : ''}</option>`;
        }).join('');
        sel.value = estado.idEspecialidad || '';
        el('cx-especialidad-ayuda').textContent = ocupadas.size
            ? 'Las especialidades que ya tienen parametrización se cambian desde la lista, con el botón editar.'
            : '';
    }

    function elegirEspecialidad(id) {
        const esp = listaEspecialidades().find((e) => String(e.IdEspecialidad) === String(id));
        estado.idEspecialidad = esp ? String(id) : '';
        estado.nombre = esp ? esp.NombreEspecialidad : '';
        el('cx-especialidad').value = estado.idEspecialidad;
        el('cx-especialidad').classList.remove('cx-invalido');
        validarRegla(false); // borra "Seleccione la especialidad" si estaba
        pintarCabecera();
        pintarPie();
    }

    /** Qué se paga en una cirugía con `normales` y `altos` hechos (misma regla que Modelo/Cirugia2.php). */
    function pagoDe(normales, altos) {
        const base = Math.max(estado.base, 0);
        const maximo = Math.max(estado.maximo, 0);
        const a = Math.min(altos, maximo);
        const n = Math.max(Math.min(normales, base, maximo - a), 0);
        return { altos: a, normales: n };
    }

    /** Casos de ejemplo de la regla actual, para leer (los del usuario con 2 normales y máximo 4). */
    function pintarEjemplos() {
        const caja = el('cx-ejemplos');
        if (!caja) return;
        const base = Math.max(estado.base, 0);
        const maximo = Math.max(estado.maximo, 0);
        if (maximo < 1 || maximo < base) {
            caja.innerHTML = '<li class="cx-ayuda">Corrija el máximo por cirugía para ver los ejemplos.</li>';
            return;
        }
        const casos = [];
        if (base > 0) casos.push([base + 1, 0]);                                    // más normales de la cuenta
        if (maximo > base && base > 0) casos.push([base, maximo - base]);           // normales completos + alto valor
        if (maximo > base && base > 0) casos.push([base, maximo - base + 1]);       // un alto valor de más: desplaza un normal
        if (maximo === base && base > 0) casos.push([base, 1]);                     // sin cupos extra: el alto valor entra primero
        if (maximo > base && base > 0) casos.push([1, maximo]);                     // el alto valor llena todo: ningún normal
        else casos.push([0, maximo + 1]);                                           // solo alto valor, más que el máximo
        casos.push([1, 0]);                                                         // un solo CUPS
        const vistos = new Set();
        const hecho = (n, a) => [a ? `${a} de alto valor` : '', n ? `${n} ${n === 1 ? 'normal' : 'normales'}` : ''].filter(Boolean).join(' y ');
        caja.innerHTML = casos
            .filter(([n, a]) => { const k = n + '-' + a; if (vistos.has(k)) return false; vistos.add(k); return true; })
            .map(([n, a]) => {
                const p = pagoDe(n, a);
                const total = p.altos + p.normales;
                const fichas = '<span class="cx-mini-cupo cx-pago-alto"></span>'.repeat(Math.min(p.altos, 10))
                    + '<span class="cx-mini-cupo cx-pago-normal"></span>'.repeat(Math.min(p.normales, 10));
                let detalle = '';
                if (p.altos && p.normales) detalle = `: ${hecho(p.normales, p.altos)}`;
                else if (p.altos) detalle = ' de alto valor' + (n ? ' y ningún normal' : '');
                else if (total) detalle = total === 1 ? ' normal' : ' normales';
                return `<li>
                    <span class="cx-ej-caso">Hizo ${hecho(n, a)}</span>
                    <span class="cx-ej-pago"><span class="cx-mini-bandeja" aria-hidden="true">${fichas}</span><span>${total ? `se ${total === 1 ? 'paga' : 'pagan'} <strong>${total}</strong>${detalle}` : '<strong>no se paga ninguno</strong>'}</span></span>
                </li>`;
            }).join('');
    }

    function pintarSimulador() {
        pintarEjemplos();
        const base = Math.max(estado.base, 0);
        const maximo = Math.max(estado.maximo, 0);
        el('cx-sim-normales').value = sim.normales;
        el('cx-sim-altos').value = sim.altos;
        const altosPagados = Math.min(sim.altos, maximo);
        const normalesPagados = Math.max(Math.min(sim.normales, base, maximo - altosPagados), 0);
        const sobranAltos = sim.altos - altosPagados;
        const sobranNormales = sim.normales - normalesPagados;

        const cupos = [];
        const visibles = Math.min(maximo, 12);
        for (let i = 0; i < visibles; i++) {
            if (i < altosPagados) cupos.push('<div class="cx-cupo cx-lleno cx-de-alto"><b>A</b>alto</div>');
            else if (i < altosPagados + normalesPagados) cupos.push('<div class="cx-cupo cx-lleno cx-de-normal"><b>N</b>normal</div>');
            else cupos.push(`<div class="cx-cupo"><b>${i + 1}</b>libre</div>`);
        }
        if (maximo > visibles) cupos.push(`<div class="cx-cupo"><b>+${maximo - visibles}</b>más</div>`);
        el('cx-bandeja').innerHTML = cupos.join('');

        const sobran = [];
        for (let i = 0; i < Math.min(sobranAltos, 6); i++) sobran.push('<div class="cx-cupo cx-sobra cx-de-alto" title="No se paga"><b>A</b>no</div>');
        for (let i = 0; i < Math.min(sobranNormales, 6); i++) sobran.push('<div class="cx-cupo cx-sobra cx-de-normal" title="No se paga"><b>N</b>no</div>');
        el('cx-bandeja-sobran').innerHTML = sobran.join('');

        const pagados = altosPagados + normalesPagados;
        const partes = [];
        if (altosPagados) partes.push(plural(altosPagados, 'de alto valor', 'de alto valor'));
        if (normalesPagados) partes.push(plural(normalesPagados, 'normal', 'normales'));
        let texto = pagados
            ? `Se ${pagados === 1 ? 'paga' : 'pagan'} <strong>${pagados}</strong> de ${maximo}: ${partes.join(' y ')}.`
            : `<strong>No se paga ninguno.</strong>`;
        const noPagan = [];
        if (sobranAltos) noPagan.push(plural(sobranAltos, 'de alto valor', 'de alto valor') + ' (ya se llenó el máximo)');
        if (sobranNormales) {
            noPagan.push(plural(sobranNormales, 'normal', 'normales') + (normalesPagados >= base
                ? ` (se pagan hasta ${plural(base, 'normal', 'normales')})`
                : ' (ya se llenó el máximo)'));
        }
        if (noPagan.length) texto += ` No se ${sobranAltos + sobranNormales === 1 ? 'paga' : 'pagan'}: ${noPagan.join(' y ')}.`;
        el('cx-sim-resultado').innerHTML = texto;
    }

    function pintarPorcentajes() {
        const cuenta = porcentajesConCups();
        const chips = estado.porcentajes.map((p) => {
            const n = cuenta.get(p) || 0;
            if (editandoChip === p) {
                return `<span class="cx-chip cx-activo"><input type="number" min="0.01" max="100" step="0.01" value="${p}" data-chip-editar="${p}" aria-label="Nuevo valor del porcentaje ${pct(p)}"><button type="button" class="cx-chip-accion" data-chip-confirmar aria-label="Aplicar" title="Aplicar (Enter)"><i class="fas fa-check"></i></button><button type="button" class="cx-chip-accion" data-chip-cancelar aria-label="Cancelar" title="Cancelar (Esc)"><i class="fas fa-times"></i></button></span>`;
            }
            return `<span class="cx-chip ${filtroPct === p ? 'cx-activo' : ''} ${n ? '' : 'cx-vacio'}">
                <button type="button" class="cx-chip-filtro" data-chip-filtro="${p}" aria-pressed="${filtroPct === p}" title="Ver solo los CUPS con ${pct(p)}">${pct(p)}<small>· ${n}</small></button>
                <button type="button" class="cx-chip-accion" data-chip-cambiar="${p}" aria-label="Cambiar el ${pct(p)}" title="Cambiar el valor"><i class="fas fa-pen"></i></button>
                <button type="button" class="cx-chip-accion" data-chip-borrar="${p}" aria-label="Quitar el ${pct(p)}" title="Quitar este porcentaje"><i class="fas fa-times"></i></button>
            </span>`;
        });
        if (editandoChip === 'nuevo') {
            chips.push('<span class="cx-chip cx-activo"><input type="number" min="0.01" max="100" step="0.01" placeholder="15" data-chip-nuevo-valor aria-label="Valor del porcentaje nuevo"><button type="button" class="cx-chip-accion" data-chip-confirmar aria-label="Crear porcentaje" title="Crear (Enter)"><i class="fas fa-check"></i></button><button type="button" class="cx-chip-accion" data-chip-cancelar aria-label="Cancelar" title="Cancelar (Esc)"><i class="fas fa-times"></i></button></span>');
        } else {
            chips.push(`<button type="button" class="cx-chip-nuevo" data-chip-nuevo><i class="fas fa-plus me-1"></i>${estado.porcentajes.length ? 'Otro porcentaje' : 'Crear porcentaje'}</button>`);
        }
        el('cx-porcentajes').innerHTML = chips.join('');
        el('cx-total-altos').textContent = estado.cups.size;
        const input = el('cx-porcentajes').querySelector('input');
        if (input) { input.focus(); input.select(); }
    }

    function pintarDestino() {
        const sel = el('cx-destino');
        if (!estado.porcentajes.length) {
            sel.innerHTML = '<option value="">sin porcentaje</option>';
            sel.disabled = true;
            destinoPct = null;
            return;
        }
        if (!estado.porcentajes.includes(destinoPct)) destinoPct = estado.porcentajes[0];
        sel.disabled = false;
        sel.innerHTML = estado.porcentajes.map((p) => `<option value="${p}">${pct(p)}</option>`).join('');
        sel.value = String(destinoPct);
    }

    function pintarGrupos() {
        const sel = el('cx-grupo');
        const grupos = [...new Set((catalogo || []).map((c) => c.GrupoQuiCodigo).filter(Boolean))].sort();
        const actual = sel.value;
        sel.innerHTML = '<option value="">Todos los grupos</option>' + grupos.map((g) => `<option value="${esc(g)}">Grupo ${esc(g)}</option>`).join('');
        sel.value = actual;
        sel.disabled = !grupos.length;
    }

    function buscar() {
        const q = normalizar(el('cx-buscar').value.trim());
        const grupo = el('cx-grupo').value;
        enfocado = -1;
        if (!catalogo || (!q && !grupo)) {
            resultados = [];
            pintarResultados();
            return;
        }
        const palabras = q.split(/\s+/).filter(Boolean);
        const soloNumeros = /^\d+$/.test(q);
        resultados = catalogo.filter((c) => {
            if (grupo && c.GrupoQuiCodigo !== grupo) return false;
            if (!palabras.length) return true;
            if (soloNumeros) return c.Cups.startsWith(q) || c.Cups.includes(q);
            return palabras.every((p) => c._txt.includes(p));
        });
        resultados.sort((a, b) => {
            if (soloNumeros) {
                const pa = a.Cups.startsWith(q) ? 0 : 1;
                const pb = b.Cups.startsWith(q) ? 0 : 1;
                if (pa !== pb) return pa - pb;
                return a.Cups.localeCompare(b.Cups);
            }
            return String(a.Procedimiento).localeCompare(String(b.Procedimiento), 'es');
        });
        pintarResultados();
    }

    function pintarResultados() {
        const caja = el('cx-resultados');
        const buscador = el('cx-buscar');
        const hayConsulta = buscador.value.trim() || el('cx-grupo').value;
        if (!catalogo) {
            if (errorCatalogo) {
                caja.innerHTML = `<div class="cx-aviso cx-alerta"><i class="fas fa-exclamation-triangle me-2"></i>${esc(errorCatalogo)} <button type="button" class="cx-mini ms-2" data-recargar-catalogo>Reintentar</button></div>`;
            } else {
                caja.innerHTML = hayConsulta ? '<div class="cx-aviso"><span class="spinner-border spinner-border-sm me-2"></span>Cargando el catálogo de CUPS del hospital…</div>' : '';
            }
            buscador.setAttribute('aria-expanded', 'false');
            return;
        }
        if (!hayConsulta) {
            caja.innerHTML = errorCatalogo
                ? `<div class="cx-aviso cx-alerta"><i class="fas fa-exclamation-triangle me-2"></i>${esc(errorCatalogo)} <button type="button" class="cx-mini ms-2" data-recargar-catalogo>Reintentar</button></div>`
                : '';
            buscador.setAttribute('aria-expanded', 'false');
            return;
        }
        if (!resultados.length) {
            caja.innerHTML = '<div class="cx-aviso">Ningún CUPS del catálogo coincide. Pruebe con el código de 6 dígitos o con otra palabra del nombre.</div>';
            buscador.setAttribute('aria-expanded', 'false');
            return;
        }
        const faltan = resultados.filter((c) => !estado.cups.has(c.OID));
        const destino = destinoPct !== null ? pct(destinoPct) : null;
        let cabecera = `<span>${plural(resultados.length, 'resultado', 'resultados')}${resultados.length > MAX_VISIBLES ? ` · se muestran los primeros ${MAX_VISIBLES}, escriba más para afinar` : ''}</span>`;
        if (destino && faltan.length > 1 && faltan.length <= MAX_AGREGAR_TODOS) {
            cabecera += `<button type="button" class="cx-mini" data-agregar-todos>Agregar los ${faltan.length} al ${destino}</button>`;
        }
        const filas = resultados.slice(0, MAX_VISIBLES).map((c, i) => {
            const ya = estado.cups.get(c.OID);
            return `<div class="cx-resultado ${ya ? 'cx-ya' : ''} ${i === enfocado ? 'cx-enfocado' : ''}" role="option" id="cx-res-${i}" data-indice="${i}" aria-selected="${i === enfocado}" aria-disabled="${!!ya}">
                <span class="cx-codigo">${esc(c.Cups)}</span>
                <span class="cx-nombre">${esc(c.Procedimiento)}</span>
                <span class="cx-grupo">${c.GrupoQuiCodigo ? 'Grupo ' + esc(c.GrupoQuiCodigo) : ''}</span>
                ${ya ? `<span class="cx-marca">Ya está · ${pct(ya.porcentaje)}</span>` : (destino ? `<span class="cx-mini">Agregar al ${destino}</span>` : '<span class="cx-marca">Cree un porcentaje</span>')}
            </div>`;
        });
        caja.innerHTML = `<div class="cx-resultados-cabecera">${cabecera}</div>${filas.join('')}`;
        buscador.setAttribute('aria-expanded', 'true');
        if (enfocado >= 0) {
            buscador.setAttribute('aria-activedescendant', 'cx-res-' + enfocado);
            const f = el('cx-res-' + enfocado);
            if (f) f.scrollIntoView({ block: 'nearest' });
        } else {
            buscador.removeAttribute('aria-activedescendant');
        }
    }

    function pintarLista() {
        const cuerpo = el('cx-lista');
        const texto = normalizar(el('cx-filtrar').value.trim());
        const todos = [...estado.cups.values()];
        const filas = todos
            .filter((c) => filtroPct === null || c.porcentaje === filtroPct)
            .filter((c) => !texto || normalizar(c.Cups + ' ' + c.Procedimiento).includes(texto))
            .sort((a, b) => (b.porcentaje - a.porcentaje) || String(a.Cups).localeCompare(String(b.Cups)));

        el('cx-mostrando').textContent = todos.length
            ? (filas.length === todos.length ? plural(todos.length, 'CUPS', 'CUPS') : `${filas.length} de ${todos.length} CUPS`)
            : '';

        if (!todos.length) {
            cuerpo.innerHTML = `<tr><td colspan="5"><div class="cx-vacio-lista"><i class="fas fa-star"></i>${estado.porcentajes.length
                ? 'Todavía no hay CUPS de alto valor. Búsquelos arriba por código o nombre y agréguelos.'
                : 'Esta especialidad no tiene CUPS de alto valor. Si alguno debe pagarse con otro porcentaje, cree el porcentaje y luego busque los CUPS.'}</div></td></tr>`;
            return;
        }
        if (!filas.length) {
            cuerpo.innerHTML = '<tr><td colspan="5"><div class="cx-vacio-lista">Ningún CUPS agregado coincide con el filtro.</div></td></tr>';
            return;
        }
        const opcionesPct = (sel) => estado.porcentajes.map((p) => `<option value="${p}" ${p === sel ? 'selected' : ''}>${pct(p)}</option>`).join('');
        cuerpo.innerHTML = filas.map((c) => {
            const antes = inicial.cups.get(c.OID);
            const clase = antes === undefined ? 'cx-nuevo' : (antes !== c.porcentaje ? 'cx-movido' : '');
            const titulo = antes === undefined ? 'Agregado, sin guardar' : (antes !== c.porcentaje ? `Antes ${pct(antes)}, sin guardar` : '');
            return `<tr class="${clase}" title="${esc(titulo)}">
                <td class="cx-codigo">${esc(c.Cups)}</td>
                <td>${esc(c.Procedimiento)}</td>
                <td class="cx-grupo">${esc(c.GrupoQuiCodigo)}</td>
                <td><select class="form-select" data-mover="${esc(c.OID)}" aria-label="Porcentaje de ${esc(c.Cups)}">${opcionesPct(c.porcentaje)}</select></td>
                <td><button type="button" class="cx-quitar" data-quitar="${esc(c.OID)}" aria-label="Quitar ${esc(c.Cups)}" title="Quitar"><i class="fas fa-trash-alt"></i></button></td>
            </tr>`;
        }).join('');
    }

    /* ------------------------------------------------------------------ cambios */
    function cambios() {
        const lista = [];
        if (!estado) return lista;
        const ahora = foto(estado);
        const modo = el('cx-editor').dataset.modo;
        if (modo === 'nueva') {
            // Todo es nuevo: se resume la regla completa en vez de "antes → después"
            if (!ahora.idEspecialidad) {
                const algoEscrito = ahora.cups.size || ahora.base !== inicial.base || ahora.pctBase !== inicial.pctBase || ahora.maximo !== inicial.maximo;
                if (algoEscrito) lista.push('Falta elegir la especialidad');
                return lista;
            }
            lista.push(`Especialidad: ${estado.nombre}${ahora.activa ? '' : ' (inactiva)'}`);
            lista.push(`Se pagan hasta ${plural(ahora.base, 'CUPS normal', 'CUPS normales')} al ${pct(ahora.pctBase)}, con máximo ${ahora.maximo} por cirugía`);
            const cuenta = porcentajesConCups();
            if (cuenta.size) {
                lista.push('Alto valor: ' + [...cuenta.entries()].sort((a, b) => a[0] - b[0]).map(([p, n]) => `${plural(n, 'CUPS', 'CUPS')} al ${pct(p)}`).join(', '));
            }
            return lista;
        }
        if (ahora.activa !== inicial.activa) lista.push(`Estado: ${inicial.activa ? 'activa' : 'inactiva'} → ${ahora.activa ? 'activa' : 'inactiva'}`);
        if (ahora.base !== inicial.base) lista.push(`CUPS normales que se pagan: ${inicial.base} → ${ahora.base}`);
        if (ahora.pctBase !== inicial.pctBase) lista.push(`Porcentaje de los normales: ${pct(inicial.pctBase)} → ${pct(ahora.pctBase)}`);
        if (ahora.maximo !== inicial.maximo) lista.push(`Máximo por cirugía: ${inicial.maximo} → ${ahora.maximo}`);
        let agregados = 0, quitados = 0, movidos = 0;
        ahora.cups.forEach((p, oid) => {
            if (!inicial.cups.has(oid)) agregados++;
            else if (inicial.cups.get(oid) !== p) movidos++;
        });
        inicial.cups.forEach((_, oid) => { if (!ahora.cups.has(oid)) quitados++; });
        if (agregados) lista.push(plural(agregados, 'CUPS de alto valor agregado', 'CUPS de alto valor agregados'));
        if (quitados) lista.push(plural(quitados, 'CUPS de alto valor quitado', 'CUPS de alto valor quitados'));
        if (movidos) lista.push(plural(movidos, 'CUPS cambió de porcentaje', 'CUPS cambiaron de porcentaje'));
        return lista;
    }
    function hayCambios() {
        return cambios().length > 0;
    }

    function pintarPie() {
        const lista = cambios();
        const caja = el('cx-cambios');
        caja.classList.toggle('cx-sucio', lista.length > 0);
        caja.textContent = lista.length ? 'Sin guardar: ' + lista.join(' · ') : 'Sin cambios';
        el('cx-guardar').disabled = !lista.length || guardando || el('cx-editor').dataset.modo === 'cargando';
        el('cx-descartar').disabled = !lista.length || guardando;
        el('cx-guardar').innerHTML = guardando ? '<span class="spinner-border spinner-border-sm me-2"></span>Guardando…' : 'Guardar cambios';
    }

    function despuesDeCambiar() {
        pintarPorcentajes();
        pintarDestino();
        pintarResultados();
        pintarLista();
        pintarPie();
    }

    /* Regla de pago: leer los campos, ajustar el máximo y validar sin interrumpir */
    function leerRegla(origen) {
        const base = parseInt(el('cx-base').value, 10);
        const maximo = parseInt(el('cx-maximo').value, 10);
        const pctBase = parseFloat(el('cx-pct-base').value);
        estado.base = Number.isFinite(base) ? base : 0;
        estado.maximo = Number.isFinite(maximo) ? maximo : 0;
        estado.pctBase = Number.isFinite(pctBase) ? redondear(pctBase) : 0;
        if (origen === 'cx-base' && estado.maximo < estado.base) {
            estado.maximo = estado.base;
            el('cx-maximo').value = estado.maximo;
        }
        validarRegla(false);
        pintarSimulador();
        pintarPie();
    }

    function validarRegla(alGuardar) {
        const errores = [];
        const marcar = (id, mal) => el(id).classList.toggle('cx-invalido', mal);
        const baseTxt = String(el('cx-base').value).trim();
        const maxTxt = String(el('cx-maximo').value).trim();
        const baseMal = !/^\d+$/.test(baseTxt);
        const maxMal = !/^\d+$/.test(maxTxt) || estado.maximo < 1 || estado.maximo < estado.base;
        const pctMal = !(estado.pctBase >= 0 && estado.pctBase <= 100) || (estado.base > 0 && !(estado.pctBase > 0));
        marcar('cx-base', baseMal);
        marcar('cx-maximo', maxMal);
        marcar('cx-pct-base', pctMal);
        if (baseMal) errores.push(['cx-base', 'Los CUPS normales que se pagan deben ser un número entero (0 o más).']);
        if (pctMal) errores.push(['cx-pct-base', estado.base > 0 ? 'El porcentaje de los normales debe estar entre 0,01 y 100.' : 'El porcentaje debe estar entre 0 y 100.']);
        if (maxMal) errores.push(['cx-maximo', `El máximo por cirugía debe ser un número entero de al menos ${Math.max(estado.base, 1)} (no puede ser menor que los normales).`]);
        if (alGuardar) {
            const modo = el('cx-editor').dataset.modo;
            if (modo === 'nueva' && !estado.idEspecialidad) {
                marcar('cx-especialidad', true);
                errores.unshift(['cx-especialidad', 'Seleccione la especialidad.']);
            }
            if (estado.base === 0 && estado.cups.size === 0) {
                errores.push(['cx-base', 'Configure al menos un CUPS normal o agregue CUPS de alto valor: así no se pagaría nada.']);
            }
        }
        el('cx-error-regla').textContent = errores.map((e) => e[1]).join(' ');
        return errores;
    }

    /* Porcentajes de alto valor */
    function leerPorcentaje(valor) {
        const n = redondear(parseFloat(String(valor).replace(',', '.')));
        return (n > 0 && n <= 100) ? n : null;
    }
    function crearPorcentaje(valor) {
        const p = leerPorcentaje(valor);
        if (p === null) { avisar('warning', 'Escriba un porcentaje entre 0,01 y 100.'); return false; }
        if (!estado.porcentajes.includes(p)) {
            estado.porcentajes.push(p);
            estado.porcentajes.sort((a, b) => a - b);
        }
        destinoPct = p;
        editandoChip = null;
        despuesDeCambiar();
        el('cx-buscar').focus();
        return true;
    }
    function cambiarPorcentaje(viejo, valor) {
        const nuevo = leerPorcentaje(valor);
        if (nuevo === null) { avisar('warning', 'Escriba un porcentaje entre 0,01 y 100.'); return false; }
        editandoChip = null;
        if (nuevo !== viejo) {
            estado.cups.forEach((c) => { if (c.porcentaje === viejo) c.porcentaje = nuevo; });
            estado.porcentajes = [...new Set(estado.porcentajes.map((p) => (p === viejo ? nuevo : p)))].sort((a, b) => a - b);
            if (filtroPct === viejo) filtroPct = nuevo;
            if (destinoPct === viejo) destinoPct = nuevo;
        }
        despuesDeCambiar();
        return true;
    }
    function borrarPorcentaje(p) {
        const n = porcentajesConCups().get(p) || 0;
        const quitar = () => {
            estado.porcentajes = estado.porcentajes.filter((x) => x !== p);
            estado.cups.forEach((c, oid) => { if (c.porcentaje === p) estado.cups.delete(oid); });
            if (filtroPct === p) filtroPct = null;
            despuesDeCambiar();
        };
        if (!n) { quitar(); return; }
        Swal.fire({
            title: `¿Quitar el ${pct(p)}?`,
            html: `${n === 1 ? 'También se quita su <strong>CUPS</strong>' : `También se quitan sus <strong>${n} CUPS</strong>`} de alto valor. Si solo quiere cambiar el valor, use el lápiz.`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: `Quitar ${plural(n, 'CUPS', 'CUPS')}`,
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#d9534f',
        }).then((r) => { if (r.isConfirmed) quitar(); });
    }

    /* CUPS de alto valor */
    function agregar(cups) {
        if (destinoPct === null) {
            avisar('info', 'Primero cree el porcentaje que tendrán estos CUPS (por ejemplo 15 %).');
            editandoChip = 'nuevo';
            pintarPorcentajes();
            return 0;
        }
        let n = 0;
        cups.forEach((c) => {
            if (estado.cups.has(c.OID)) return;
            estado.cups.set(c.OID, {
                OID: c.OID, Cups: c.Cups, Procedimiento: c.Procedimiento, GrupoQuiCodigo: c.GrupoQuiCodigo,
                GrupoQuiNombre: c.GrupoQuiNombre, Tipo: c.Tipo, porcentaje: destinoPct,
            });
            n++;
        });
        despuesDeCambiar();
        return n;
    }

    function agregarTodos() {
        const faltan = resultados.filter((c) => !estado.cups.has(c.OID));
        const hacer = () => {
            const n = agregar(faltan);
            if (n) avisar('success', `${plural(n, 'CUPS agregado', 'CUPS agregados')} al ${pct(destinoPct)}`);
        };
        if (faltan.length <= 20) { hacer(); return; }
        Swal.fire({
            title: `¿Agregar ${faltan.length} CUPS?`,
            text: `Todos los resultados de la búsqueda quedarán como alto valor con ${pct(destinoPct)}.`,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: `Agregar ${faltan.length}`,
            cancelButtonText: 'Cancelar',
        }).then((r) => { if (r.isConfirmed) hacer(); });
    }

    function avisar(icono, texto) {
        const t = aviso();
        if (t) t.fire({ icon: icono, title: texto });
    }

    /* ------------------------------------------------------------------ guardar / descartar / salir */
    function guardar() {
        if (guardando || !estado) return;
        const errores = validarRegla(true);
        if (errores.length) {
            const f = el(errores[0][0]);
            if (f) { f.scrollIntoView({ block: 'center', behavior: 'smooth' }); f.focus({ preventScroll: true }); }
            return;
        }
        const lista = cambios();
        const vacios = estado.porcentajes.filter((p) => !(porcentajesConCups().get(p)));
        const nota = vacios.length
            ? `<p class="mt-3 mb-0 small">${vacios.map(pct).join(', ')} no ${vacios.length === 1 ? 'tiene' : 'tienen'} CUPS y no se ${vacios.length === 1 ? 'guarda' : 'guardan'}.</p>`
            : '';
        Swal.fire({
            title: `¿Guardar ${estado.nombre}?`,
            html: `<ul class="cx-resumen-cambios">${lista.map((x) => `<li>${esc(x)}</li>`).join('')}</ul>${nota}
                   <p class="mt-3 mb-0 small">Aplica a las liquidaciones que todavía no se han guardado.</p>`,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Guardar cambios',
            cancelButtonText: 'Seguir editando',
            confirmButtonColor: '#0f9d87',
        }).then((r) => { if (r.isConfirmed) enviar(); });
    }

    function enviar() {
        const datos = new FormData();
        const editando = el('cx-editor').dataset.modo === 'edicion';
        if (editando) datos.append('IdParametrizacion', estado.id);
        datos.append('IdEspecialidad', estado.idEspecialidad);
        datos.append('CantidadCupsBase', String(estado.base));
        datos.append('PorcentajeBase', String(estado.pctBase));
        datos.append('CantidadMaximaCups', String(estado.maximo));
        datos.append('EstadoParametrizacion', estado.activa ? '1' : '0');
        const grupos = estado.porcentajes
            .map((p) => ({
                porcentaje: p,
                cups: [...estado.cups.values()].filter((c) => c.porcentaje === p).map((c) => ({
                    OID: c.OID, Procedimiento: c.Procedimiento, Cups: c.Cups,
                    GrupoQuiCodigo: c.GrupoQuiCodigo, GrupoQuiNombre: c.GrupoQuiNombre, Tipo: c.Tipo,
                })),
            }))
            .filter((g) => g.cups.length);
        if (grupos.length) datos.append('porcentajesAltoValor', JSON.stringify(grupos));

        guardando = true;
        pintarPie();
        $.ajax({
            url: API_PARAM + '?Accion=' + (editando ? 'Actualizar' : 'Ingresar'),
            method: 'POST',
            data: datos,
            processData: false,
            contentType: false,
            dataType: 'json',
        }).done((r) => {
            if (r && r.success) {
                inicial = foto(estado);
                avisar('success', `Cambios guardados en ${estado.nombre}`);
                if (typeof opciones.alGuardar === 'function') opciones.alGuardar(estado.nombre);
            } else {
                Swal.fire('No se guardó', (r && r.error) || 'El servidor no confirmó el guardado. Revise los datos e intente de nuevo.', 'error');
            }
        }).fail((xhr) => {
            let mensaje = 'Falló la conexión con el servidor (' + xhr.status + '). Los cambios siguen en pantalla: intente de nuevo.';
            try { const j = JSON.parse(xhr.responseText); if (j && j.error) mensaje = j.error; } catch (e) { /* respuesta no JSON */ }
            Swal.fire('No se guardó', mensaje, 'error');
        }).always(() => {
            guardando = false;
            pintarPie();
        });
    }

    function descartar() {
        Swal.fire({
            title: '¿Descartar los cambios?',
            text: 'La parametrización vuelve a como estaba al abrirla.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Descartar cambios',
            cancelButtonText: 'Seguir editando',
        }).then((r) => {
            if (!r.isConfirmed) return;
            const modo = el('cx-editor').dataset.modo;
            if (modo === 'edicion') abrirEdicion(estado.id);
            else abrirNueva();
        });
    }

    function confirmarSalida() {
        if (!estado || !hayCambios()) return Promise.resolve(true);
        return Swal.fire({
            title: 'Hay cambios sin guardar',
            text: 'Si sale ahora se pierden.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Salir sin guardar',
            cancelButtonText: 'Seguir editando',
        }).then((r) => {
            if (r.isConfirmed) inicial = foto(estado);
            return r.isConfirmed;
        });
    }

    /* ------------------------------------------------------------------ eventos */
    function enlazar() {
        const raiz = el('cx-editor');

        el('cx-volver').addEventListener('click', () => {
            confirmarSalida().then((ok) => { if (ok && typeof opciones.alSalir === 'function') opciones.alSalir(); });
        });
        el('cx-activa').addEventListener('change', (e) => { estado.activa = e.target.checked; pintarCabecera(); pintarPie(); });
        el('cx-especialidad').addEventListener('change', (e) => elegirEspecialidad(e.target.value));

        ['cx-base', 'cx-pct-base', 'cx-maximo'].forEach((id) => el(id).addEventListener('input', () => leerRegla(id)));
        ['cx-sim-normales', 'cx-sim-altos'].forEach((id) => el(id).addEventListener('input', (e) => {
            const v = Math.min(Math.max(parseInt(e.target.value, 10) || 0, 0), 20);
            if (id === 'cx-sim-normales') sim.normales = v; else sim.altos = v;
            pintarSimulador();
        }));

        // Botones − / + de los contadores
        raiz.addEventListener('click', (e) => {
            const b = e.target.closest('[data-paso]');
            if (!b) return;
            const campo = el(b.dataset.objetivo);
            const minimo = parseInt(campo.min || '0', 10);
            const maximo = campo.max ? parseInt(campo.max, 10) : Infinity;
            const v = Math.min(Math.max((parseInt(campo.value, 10) || 0) + parseInt(b.dataset.paso, 10), minimo), maximo);
            campo.value = v;
            campo.dispatchEvent(new Event('input', { bubbles: true }));
        });

        // Chips de porcentaje
        el('cx-porcentajes').addEventListener('click', (e) => {
            const t = e.target.closest('button');
            if (!t) return;
            if (t.hasAttribute('data-chip-filtro')) {
                const p = parseFloat(t.dataset.chipFiltro);
                filtroPct = filtroPct === p ? null : p;
                if (filtroPct !== null) destinoPct = filtroPct;
                pintarPorcentajes(); pintarDestino(); pintarResultados(); pintarLista();
            } else if (t.hasAttribute('data-chip-cambiar')) {
                editandoChip = parseFloat(t.dataset.chipCambiar); pintarPorcentajes();
            } else if (t.hasAttribute('data-chip-borrar')) {
                borrarPorcentaje(parseFloat(t.dataset.chipBorrar));
            } else if (t.hasAttribute('data-chip-nuevo')) {
                editandoChip = 'nuevo'; pintarPorcentajes();
            } else if (t.hasAttribute('data-chip-cancelar')) {
                editandoChip = null; pintarPorcentajes();
            } else if (t.hasAttribute('data-chip-confirmar')) {
                const input = t.parentElement.querySelector('input');
                if (input.hasAttribute('data-chip-nuevo-valor')) crearPorcentaje(input.value);
                else cambiarPorcentaje(parseFloat(input.dataset.chipEditar), input.value);
            }
        });
        el('cx-porcentajes').addEventListener('keydown', (e) => {
            const input = e.target.closest('input');
            if (!input) return;
            if (e.key === 'Escape') { editandoChip = null; pintarPorcentajes(); return; }
            if (e.key !== 'Enter') return;
            e.preventDefault();
            if (input.hasAttribute('data-chip-nuevo-valor')) crearPorcentaje(input.value);
            else cambiarPorcentaje(parseFloat(input.dataset.chipEditar), input.value);
        });

        // Buscador
        const buscador = el('cx-buscar');
        let espera = null;
        buscador.addEventListener('input', () => { clearTimeout(espera); espera = setTimeout(buscar, 120); });
        buscador.addEventListener('keydown', (e) => {
            const visibles = Math.min(resultados.length, MAX_VISIBLES);
            if (e.key === 'ArrowDown' && visibles) { e.preventDefault(); enfocado = (enfocado + 1) % visibles; pintarResultados(); }
            else if (e.key === 'ArrowUp' && visibles) { e.preventDefault(); enfocado = enfocado <= 0 ? visibles - 1 : enfocado - 1; pintarResultados(); }
            else if (e.key === 'Enter') {
                e.preventDefault();
                const i = enfocado >= 0 ? enfocado : (visibles === 1 ? 0 : -1);
                if (i >= 0 && !estado.cups.has(resultados[i].OID)) {
                    if (agregar([resultados[i]])) avisar('success', `${resultados[i].Cups} agregado al ${pct(destinoPct)}`);
                }
            } else if (e.key === 'Escape') { buscador.value = ''; buscar(); }
        });
        el('cx-grupo').addEventListener('change', buscar);
        el('cx-destino').addEventListener('change', (e) => { destinoPct = parseFloat(e.target.value); pintarResultados(); });
        el('cx-resultados').addEventListener('click', (e) => {
            if (e.target.closest('[data-recargar-catalogo]')) { cargarCatalogo(true); return; }
            if (e.target.closest('[data-agregar-todos]')) { agregarTodos(); return; }
            const fila = e.target.closest('.cx-resultado');
            if (!fila || fila.classList.contains('cx-ya')) return;
            const c = resultados[parseInt(fila.dataset.indice, 10)];
            if (c && agregar([c])) avisar('success', `${c.Cups} agregado al ${pct(destinoPct)}`);
        });

        // Lista de agregados
        el('cx-filtrar').addEventListener('input', pintarLista);
        el('cx-lista').addEventListener('change', (e) => {
            const sel = e.target.closest('[data-mover]');
            if (!sel) return;
            const c = estado.cups.get(sel.dataset.mover);
            if (c) c.porcentaje = parseFloat(sel.value);
            despuesDeCambiar();
        });
        el('cx-lista').addEventListener('click', (e) => {
            const b = e.target.closest('[data-quitar]');
            if (!b) return;
            const c = estado.cups.get(b.dataset.quitar);
            estado.cups.delete(b.dataset.quitar);
            despuesDeCambiar();
            if (c) avisar('info', `${c.Cups} quitado. "Descartar cambios" lo devuelve.`);
        });

        el('cx-guardar').addEventListener('click', guardar);
        el('cx-descartar').addEventListener('click', descartar);
        window.addEventListener('beforeunload', (e) => {
            if (raiz.closest('.section-content.active') && hayCambios()) { e.preventDefault(); e.returnValue = ''; }
        });
    }

    function iniciar(op) {
        opciones = Object.assign(opciones, op || {});
        if (iniciado || !el('cx-editor')) return;
        iniciado = true;
        estado = estadoVacio();
        inicial = foto(estado);
        enlazar();
    }

    return { iniciar, abrirNueva, abrirEdicion, hayCambios, confirmarSalida };
})();
