/*
 * Tablero y lista de Parametrización de CUPS (secciones Dashboard y Parametrizaciones de Vista/FormularioCups.php).
 *
 * Tablero: una tarjeta por especialidad con regla de pago activa: una mini bandeja con sus cupos (verde = caben
 * normales, ámbar punteado = solo alto valor), sus porcentajes de alto valor y su actividad reciente. Debajo, las
 * especialidades que tuvieron cirugías facturadas y no tienen regla activa (en la liquidación esas cirugías no suman
 * honorarios).
 * Lista: todas las parametrizaciones (también las inactivas, para poder reactivarlas) con buscador, la misma lectura
 * de la regla y las acciones editar / ver / eliminar.
 * La actividad sale de ControladorParametrizacionCups.php?Accion=ResumenTablero (solo lee).
 *
 * Uso: TableroCups.iniciar({ especialidades: fn, parametrizaciones: fn, alEditar: fn(id), alVer: fn(id),
 *                            alNueva: fn([idEspecialidad]), alEvento: fn(), alEliminar: fn(id, nombre) });
 *      TableroCups.refrescar([recargarActividad]); TableroCups.pintarLista();
 */
window.TableroCups = (function () {
    'use strict';

    const API_RESUMEN = '../Controlador/ControladorParametrizacionCups.php?Accion=ResumenTablero';
    const MAX_CUPOS_VISIBLES = 8;

    let op = { especialidades: null, parametrizaciones: null, alEditar: null, alVer: null, alNueva: null, alEvento: null, alEliminar: null };
    let resumen = null;
    let cargando = null;
    let fallo = false;
    let iniciado = false;
    let filtroTexto = '';
    let filtroEstado = 'todas';

    const el = (id) => document.getElementById(id);
    function esc(t) {
        return String(t ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }
    const normalizar = (t) => String(t ?? '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
    const num = (n) => Number(n || 0).toLocaleString('es-CO');
    const pct = (n) => Number(n).toLocaleString('es-CO', { maximumFractionDigits: 2 }) + ' %';
    const plural = (n, uno, varios) => num(n) + ' ' + (Number(n) === 1 ? uno : varios);
    const lista = (fn) => { const v = typeof fn === 'function' ? fn() : null; return Array.isArray(v) ? v : []; };
    const activa = (p) => String(p.EstadoParametrizacion) === '1';
    const meses = () => (resumen && resumen.meses) || 3;
    const actividadPorEspecialidad = () => new Map(((resumen && resumen.actividad) || []).map((a) => [String(a.IdEspecialidad), a]));

    function cargarResumen(forzar) {
        if (resumen && !forzar) return $.Deferred().resolve(resumen).promise();
        if (cargando) return cargando;
        fallo = false;
        cargando = $.ajax({ url: API_RESUMEN, dataType: 'json', timeout: 30000 })
            .done((r) => { resumen = r && Array.isArray(r.actividad) ? r : null; fallo = !resumen; })
            .fail(() => { fallo = true; })
            .always(() => { cargando = null; });
        return cargando;
    }

    function refrescar(recargarActividad) {
        pintar();
        pintarLista();
        cargarResumen(!!recargarActividad).always(() => { pintar(); pintarLista(); });
    }

    /* ------------------------------------------------------------------ piezas comunes */
    /** Mini bandeja y la regla en palabras. */
    function regla(p) {
        const base = parseInt(p.CantidadCupsBase, 10) || 0;
        const maxParam = parseInt(p.CantidadMaximaCups, 10);
        const maximo = maxParam > 0 ? maxParam : base;
        const normales = Math.min(base, maximo);
        const soloAlto = Math.max(maximo - normales, 0);
        const cupos = [];
        for (let i = 0; i < Math.min(normales, MAX_CUPOS_VISIBLES); i++) cupos.push('<span class="cx-mini-cupo"></span>');
        for (let i = 0; i < Math.min(soloAlto, MAX_CUPOS_VISIBLES - cupos.length); i++) cupos.push('<span class="cx-mini-cupo cx-solo-alto"></span>');
        return {
            bandeja: `<div class="cx-mini-bandeja" aria-hidden="true">${cupos.join('')}</div>`,
            principal: normales ? `Hasta ${plural(normales, 'normal', 'normales')} al ${pct(p.PorcentajeBase || 0)}` : 'Sin CUPS normales',
            detalle: soloAlto
                ? `Máximo ${maximo} por cirugía: ${plural(soloAlto, 'cupo', 'cupos')} solo para alto valor`
                : `Máximo ${maximo} por cirugía, contando el alto valor`,
        };
    }

    function altoValor(p, conTitulo) {
        const porcentajes = String(p.PorcentajesAltoCosto || '').split(',').map((x) => parseFloat(x)).filter((x) => x > 0).sort((a, b) => a - b);
        const altos = parseInt(p.CantidadCupsAltoCosto, 10) || 0;
        if (!altos) return 'Sin CUPS de alto valor';
        return `${conTitulo ? 'Alto valor: ' : ''}${porcentajes.map((x) => `<span class="cx-chip-fijo">${pct(x)}</span>`).join('')} · ${plural(altos, 'CUPS', 'CUPS')}`;
    }

    function fechaCorta(texto) {
        if (!texto) return '';
        const d = new Date(String(texto).replace(' ', 'T'));
        return isNaN(d) ? '' : d.toLocaleDateString('es-CO', { day: 'numeric', month: 'short', year: 'numeric' });
    }

    /* ------------------------------------------------------------------ tablero */
    function pintar() {
        if (!el('cx-tablero')) return;
        const params = lista(op.parametrizaciones);
        const activas = params.filter(activa);
        const inactivas = params.length - activas.length;
        const actividad = actividadPorEspecialidad();

        pintarCifras(activas);

        const ordenadas = activas.slice().sort((a, b) => {
            const pa = Number((actividad.get(String(a.IdEspecialidad)) || {}).Procedimientos || 0);
            const pb = Number((actividad.get(String(b.IdEspecialidad)) || {}).Procedimientos || 0);
            return (pb - pa) || String(a.NombreEspecialidad).localeCompare(String(b.NombreEspecialidad), 'es');
        });
        const notas = [];
        if (activas.length) notas.push('Ordenadas por cirugías de los últimos ' + meses() + ' meses');
        if (inactivas) notas.push(plural(inactivas, 'inactiva en la lista', 'inactivas en la lista'));
        el('cx-tarjetas-nota').textContent = notas.join(' · ');
        el('cx-tarjetas').innerHTML = ordenadas.length
            ? ordenadas.map((p) => tarjeta(p, actividad.get(String(p.IdEspecialidad)))).join('')
            : '<div class="cx-tarjeta cx-tarjeta-vacia">Todavía no hay reglas de pago activas. Cree la primera con "Nueva parametrización".</div>';

        pintarSinRegla(params, activas, actividad);
    }

    function pintarCifras(activas) {
        const totalAlto = activas.reduce((s, p) => s + (parseInt(p.CantidadCupsAltoCosto, 10) || 0), 0);
        const evento = resumen && resumen.evento;
        el('cx-cifras').innerHTML = `
            <div class="cx-cifra"><b>${num(activas.length)}</b><span>${activas.length === 1 ? 'especialidad con regla de pago' : 'especialidades con regla de pago'}</span></div>
            <div class="cx-cifra cx-de-alto"><b>${num(totalAlto)}</b><span>CUPS de alto valor configurados</span></div>
            <button type="button" class="cx-cifra" data-evento>
                <b>${evento ? num(evento.Cups) : '…'}</b>
                <span>CUPS que se pagan por evento</span>
                <small>${evento ? plural(evento.Medicos, 'médico', 'médicos') + ' · Ver' : 'Ver'}</small>
            </button>`;
    }

    function textoActividad(act) {
        if (act) return `${plural(act.Procedimientos, 'procedimiento', 'procedimientos')} · ${plural(act.Especialistas, 'especialista', 'especialistas')} en ${meses()} meses`;
        return resumen ? `Sin cirugías facturadas en los últimos ${meses()} meses` : '';
    }

    function tarjeta(p, act) {
        const r = regla(p);
        return `<article class="cx-tarjeta">
            <div>
                <h4>${esc(p.NombreEspecialidad)}</h4>
                <div class="cx-tarjeta-actividad">${textoActividad(act)}</div>
            </div>
            <div class="cx-tarjeta-regla">${r.bandeja}<p><strong>${r.principal}</strong><span>${r.detalle}</span></p></div>
            <div class="cx-tarjeta-altos">${altoValor(p, true)}</div>
            <div class="cx-tarjeta-acciones">
                <button type="button" class="cx-btn cx-btn-pri" data-editar="${esc(p.IdParametrizacion)}">Editar</button>
                <button type="button" class="cx-btn cx-btn-sec" data-ver="${esc(p.IdParametrizacion)}">Ver detalle</button>
            </div>
        </article>`;
    }

    function pintarSinRegla(params, activas, actividad) {
        const caja = el('cx-sin-regla');
        if (fallo) {
            caja.innerHTML = `<p class="cx-ayuda"><i class="fas fa-exclamation-triangle cx-aviso-icono"></i>No se pudo cargar la actividad de cirugías. <button type="button" class="cx-btn cx-btn-sec ms-2" data-recargar>Reintentar</button></p>`;
            return;
        }
        if (!resumen) { caja.innerHTML = ''; return; }
        const especialidades = lista(op.especialidades);
        const nombreDe = (id) => (especialidades.find((e) => String(e.IdEspecialidad) === String(id)) || {}).NombreEspecialidad;
        const conRegla = new Set(activas.map((p) => String(p.IdEspecialidad)));
        const faltan = [...actividad.values()]
            .filter((a) => a.IdEspecialidad !== null && !conRegla.has(String(a.IdEspecialidad)) && Number(a.Procedimientos) > 0)
            .sort((a, b) => Number(b.Procedimientos) - Number(a.Procedimientos));
        if (!faltan.length) { caja.innerHTML = ''; return; }
        const filas = faltan.map((a) => {
            const nombre = nombreDe(a.IdEspecialidad) || ('Especialidad ' + a.IdEspecialidad);
            const ultima = fechaCorta(a.UltimaFactura).replace(/ de \d{4}$/, '');
            const desactivada = params.find((p) => String(p.IdEspecialidad) === String(a.IdEspecialidad) && !activa(p));
            const accion = desactivada
                ? `<button type="button" class="cx-btn cx-btn-sec" data-editar="${esc(desactivada.IdParametrizacion)}">Reactivar regla</button>`
                : `<button type="button" class="cx-btn cx-btn-sec" data-nueva="${esc(a.IdEspecialidad)}">Crear regla</button>`;
            return `<div class="cx-fila-sin-regla">
                <div>
                    <strong>${esc(nombre)}</strong>
                    <span>${plural(a.Procedimientos, 'procedimiento', 'procedimientos')} · ${plural(a.Especialistas, 'especialista', 'especialistas')}${ultima ? ' · última factura ' + esc(ultima) : ''}${desactivada ? ' · tiene una regla desactivada' : ''}</span>
                </div>
                ${accion}
            </div>`;
        }).join('');
        caja.innerHTML = `
            <div class="cx-seccion-titulo"><h3><i class="fas fa-exclamation-triangle cx-aviso-icono"></i>Con cirugías y sin regla de pago</h3><span>${plural(faltan.length, 'especialidad', 'especialidades')}</span></div>
            <div class="cx-panel cx-sin-regla">
                <p>Tuvieron cirugías facturadas en los últimos ${meses()} meses y no tienen regla de pago activa: en la liquidación esas cirugías no suman honorarios. Si alguna se paga de otra forma, puede dejarla así.</p>
                ${filas}
            </div>`;
    }

    /* ------------------------------------------------------------------ lista */
    function pintarLista() {
        const caja = el('cx-lista-param');
        if (!caja) return;
        const params = lista(op.parametrizaciones);
        const actividad = actividadPorEspecialidad();
        const nActivas = params.filter(activa).length;
        const nInactivas = params.length - nActivas;
        if (!nInactivas) filtroEstado = 'todas';

        // Filtro por estado: solo tiene sentido si hay inactivas
        el('cx-filtro-estado').innerHTML = nInactivas ? [
            ['todas', `Todas · ${params.length}`],
            ['activas', `Activas · ${nActivas}`],
            ['inactivas', `Inactivas · ${nInactivas}`],
        ].map(([v, t]) => `<button type="button" class="cx-segmento ${filtroEstado === v ? 'cx-activo' : ''}" data-filtro-estado="${v}" aria-pressed="${filtroEstado === v}">${t}</button>`).join('') : '';

        const q = normalizar(filtroTexto.trim());
        const filas = params
            .filter((p) => filtroEstado === 'todas' || (filtroEstado === 'activas') === activa(p))
            .filter((p) => !q || normalizar(p.NombreEspecialidad + ' ' + p.IdParametrizacion).includes(q));

        el('cx-param-cuenta').textContent = params.length
            ? (filas.length === params.length ? plural(params.length, 'parametrización', 'parametrizaciones') : `${filas.length} de ${params.length}`)
            : '';

        if (!params.length) {
            caja.innerHTML = '<div class="cx-vacio-lista"><i class="fas fa-sliders-h"></i>Todavía no hay parametrizaciones. Cree la primera con "Nueva parametrización".</div>';
            return;
        }
        if (!filas.length) {
            caja.innerHTML = `<div class="cx-vacio-lista">Ninguna parametrización coincide${q ? ' con “' + esc(filtroTexto.trim()) + '”' : ''}.</div>`;
            return;
        }
        const cabecera = `<div class="cx-fila-param cx-cabecera-param" role="row">
            <div role="columnheader">Especialidad</div><div role="columnheader">Regla de pago</div><div role="columnheader">Alto valor</div>
            <div role="columnheader">Últimos ${meses()} meses</div><div role="columnheader">Estado</div><div role="columnheader"><span class="visually-hidden">Acciones</span></div>
        </div>`;
        caja.innerHTML = cabecera + filas.map((p) => filaParam(p, actividad.get(String(p.IdEspecialidad)))).join('');
    }

    function filaParam(p, act) {
        const r = regla(p);
        const on = activa(p);
        const creada = fechaCorta(p.FechaCreacion);
        const actividad = act
            ? `${plural(act.Procedimientos, 'procedimiento', 'procedimientos')}<span>${plural(act.Especialistas, 'especialista', 'especialistas')}</span>`
            : (resumen ? '<span>Sin cirugías</span>' : '<span>…</span>');
        return `<div class="cx-fila-param ${on ? '' : 'cx-inactiva'}" role="row">
            <div class="cx-col-esp" role="cell"><strong>${esc(p.NombreEspecialidad)}</strong><span>${creada ? 'Creada ' + esc(creada) + ' · ' : ''}ID ${esc(p.IdParametrizacion)}</span></div>
            <div class="cx-col-regla" role="cell" data-etiqueta="Regla de pago">${r.bandeja}<p><strong>${r.principal}</strong><span>${r.detalle}</span></p></div>
            <div class="cx-col-altos" role="cell" data-etiqueta="Alto valor">${altoValor(p, false)}</div>
            <div class="cx-col-act" role="cell" data-etiqueta="Últimos ${meses()} meses">${actividad}</div>
            <div class="cx-col-estado" role="cell"><span class="cx-estado-chip ${on ? 'cx-on' : ''}">${on ? 'Activa' : 'Inactiva'}</span></div>
            <div class="cx-col-acciones" role="cell">
                <button type="button" class="cx-btn cx-btn-pri" data-editar="${esc(p.IdParametrizacion)}">Editar</button>
                <button type="button" class="cx-btn cx-btn-sec" data-ver="${esc(p.IdParametrizacion)}">Ver</button>
                <button type="button" class="cx-quitar" data-eliminar="${esc(p.IdParametrizacion)}" data-nombre="${esc(p.NombreEspecialidad)}"
                        aria-label="Eliminar la parametrización de ${esc(p.NombreEspecialidad)}" title="Eliminar"><i class="fas fa-trash-alt"></i></button>
            </div>
        </div>`;
    }

    /* ------------------------------------------------------------------ eventos */
    function alPulsar(e) {
        const b = e.target.closest('button');
        if (!b) return;
        if (b.dataset.editar && op.alEditar) op.alEditar(b.dataset.editar);
        else if (b.dataset.ver && op.alVer) op.alVer(b.dataset.ver);
        else if (b.dataset.eliminar && op.alEliminar) op.alEliminar(b.dataset.eliminar, b.dataset.nombre || '');
        else if (b.hasAttribute('data-nueva') && op.alNueva) op.alNueva(b.dataset.nueva || undefined);
        else if (b.hasAttribute('data-evento') && op.alEvento) op.alEvento();
        else if (b.hasAttribute('data-recargar')) refrescar(true);
        else if (b.dataset.filtroEstado) { filtroEstado = b.dataset.filtroEstado; pintarLista(); }
    }

    function iniciar(opciones) {
        op = Object.assign(op, opciones || {});
        if (iniciado) return;
        iniciado = true;
        ['cx-tablero', 'cx-lista-seccion'].forEach((id) => { if (el(id)) el(id).addEventListener('click', alPulsar); });
        const buscador = el('cx-buscar-param');
        if (buscador) buscador.addEventListener('input', () => { filtroTexto = buscador.value; pintarLista(); });
    }

    return { iniciar, refrescar, pintarLista };
})();
