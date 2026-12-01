/*
 * CUPS por evento (sección "CUPS Evento" de Vista/FormularioCups.php).
 *
 * Procedimientos que a un médico se le pagan por evento: Modelo/Cirugia2.php los excluye de su liquidación de
 * honorarios de cirugía (tabla cupsevento, columna Cups = OID del procedimiento).
 * A la izquierda los médicos (los que ya tienen CUPS por evento y un buscador para cualquier otro); a la derecha los CUPS
 * del médico elegido, con el buscador del catálogo para agregar uno o varios y quitar con doble clic de confirmación.
 * Cada cambio se guarda al momento (ControladorCupsEvento.php: AgregarVarios / Eliminar).
 *
 * Uso: EventoCups.iniciar(); EventoCups.abrir();
 */
window.EventoCups = (function () {
    'use strict';

    const API = '../Controlador/ControladorCupsEvento.php';
    const API_MEDICOS = '../Controlador/ControladorMedico.php?Accion=listarfull';
    const API_CATALOGO = '../Controlador/ControladorParametrizacionCups.php?Accion=ListarCupsExternos';
    const MAX_VISIBLES = 40;
    const MAX_AGREGAR_TODOS = 300;

    let registros = [];        // filas de cupsevento: IdCupsEvento, DocumentoMedico, Cups (OID), CupsCodigo, Descripcion, NombreMedico
    let medicos = [];          // un médico por documento: {doc, nombre, especialidad, idMedico}
    let catalogo = null;
    let cargandoCatalogo = null;
    let errorCatalogo = '';
    let seleccionado = null;   // documento del médico elegido
    let resultados = [];
    let enfocado = -1;
    let porConfirmar = null;   // IdCupsEvento cuyo botón quitar espera la segunda pulsación
    let ocupado = false;
    let iniciado = false;

    const el = (id) => document.getElementById(id);
    const esc = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    // Descripcion viene guardada con htmlspecialchars: se decodifica antes de volver a escapar
    const texto = (t) => { const a = document.createElement('textarea'); a.innerHTML = String(t ?? ''); return a.value; };
    const normalizar = (t) => String(t ?? '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
    const num = (n) => Number(n || 0).toLocaleString('es-CO');
    const plural = (n, uno, varios) => num(n) + ' ' + (n === 1 ? uno : varios);
    const aviso = (icono, titulo) => window.Swal && Swal.mixin({ toast: true, position: 'top-end', timer: 2600, showConfirmButton: false }).fire({ icon: icono, title: titulo });

    /* ------------------------------------------------------------------ datos */
    function cargarRegistros() {
        return $.ajax({ url: API + '?Accion=Listar', dataType: 'json' })
            .done((d) => { registros = Array.isArray(d) ? d : []; })
            .fail(() => { registros = []; aviso('error', 'No se pudieron cargar los CUPS por evento'); });
    }

    function cargarMedicos() {
        if (medicos.length) return $.Deferred().resolve().promise();
        return $.ajax({ url: API_MEDICOS, dataType: 'json' }).done((d) => {
            const porDoc = new Map();
            (Array.isArray(d) ? d : []).forEach((m) => {
                const doc = String(m.DocumentoMedico || '').trim();
                if (!doc || porDoc.has(doc)) return;
                porDoc.set(doc, { doc, nombre: String(m.NombreMedico || '').trim(), especialidad: m.NombreEspecialidad || '', idMedico: m.IdMedico });
            });
            medicos = [...porDoc.values()].sort((a, b) => a.nombre.localeCompare(b.nombre, 'es'));
        });
    }

    function cargarCatalogo(forzar) {
        if (catalogo && !forzar) return;
        if (cargandoCatalogo) return;
        errorCatalogo = '';
        cargandoCatalogo = $.ajax({ url: API_CATALOGO, dataType: 'json', timeout: 60000 })
            .done((r) => {
                const filas = (r && r.data && Array.isArray(r.data.data)) ? r.data.data : [];
                catalogo = filas.map((c) => ({
                    OID: String(c.OID), Cups: String(c.Cups ?? ''), Procedimiento: c.Procedimiento ?? '',
                    GrupoQuiCodigo: c.GrupoQuiCodigo ?? '', _txt: normalizar((c.Cups ?? '') + ' ' + (c.Procedimiento ?? '')),
                }));
                if (catalogo.length < 50) errorCatalogo = `Solo llegaron ${catalogo.length} CUPS del catálogo del hospital: el servicio no respondió completo.`;
            })
            .fail(() => { catalogo = null; errorCatalogo = 'No se pudo cargar el catálogo de CUPS del hospital.'; })
            .always(() => { cargandoCatalogo = null; buscar(); });
        pintarResultados();
    }

    function delMedico(doc) {
        return registros.filter((r) => String(r.DocumentoMedico) === String(doc));
    }
    function datosMedico(doc) {
        const m = medicos.find((x) => x.doc === String(doc));
        const r = registros.find((x) => String(x.DocumentoMedico) === String(doc));
        return { doc: String(doc), nombre: (m && m.nombre) || (r && r.NombreMedico) || ('Documento ' + doc), especialidad: (m && m.especialidad) || '' };
    }

    /* ------------------------------------------------------------------ abrir / pintar */
    function abrir() {
        el('cx-evento-medicos').innerHTML = '<div class="cx-aviso"><span class="spinner-border spinner-border-sm me-2"></span>Cargando médicos…</div>';
        $.when(cargarRegistros(), cargarMedicos()).always(() => {
            const conCups = medicosConCups();
            if (!seleccionado || (!delMedico(seleccionado).length && !medicos.find((m) => m.doc === seleccionado))) {
                seleccionado = conCups.length ? conCups[0].doc : null;
            }
            pintarMedicos();
            pintarMedico();
        });
        cargarCatalogo();
    }

    function medicosConCups() {
        const cuenta = new Map();
        registros.forEach((r) => cuenta.set(String(r.DocumentoMedico), (cuenta.get(String(r.DocumentoMedico)) || 0) + 1));
        return [...cuenta.entries()].map(([doc, n]) => Object.assign(datosMedico(doc), { n }))
            .sort((a, b) => a.nombre.localeCompare(b.nombre, 'es'));
    }

    function pintarMedicos() {
        const q = normalizar(el('cx-evento-buscar-medico').value.trim());
        const conCups = medicosConCups();
        const docsCon = new Set(conCups.map((m) => m.doc));
        const filtra = (m) => !q || normalizar(m.nombre + ' ' + m.doc + ' ' + m.especialidad).includes(q);
        const item = (m, n) => `<button type="button" class="cx-medico ${m.doc === seleccionado ? 'cx-activo' : ''}" data-medico="${esc(m.doc)}" aria-pressed="${m.doc === seleccionado}">
                <span><strong>${esc(m.nombre)}</strong><small>${esc(m.especialidad || 'Documento ' + m.doc)}</small></span>
                <span class="cx-cuenta">${n ? num(n) : '0'}</span>
            </button>`;
        let html = '';
        const visibles = conCups.filter(filtra);
        html += visibles.length
            ? visibles.map((m) => item(m, m.n)).join('')
            : `<p class="cx-ayuda px-1">${conCups.length ? 'Ningún médico con CUPS por evento coincide.' : 'Ningún médico tiene CUPS por evento todavía.'}</p>`;
        // El médico elegido sin CUPS (recién buscado) también se muestra arriba
        if (seleccionado && !docsCon.has(seleccionado) && filtra(datosMedico(seleccionado))) html = item(datosMedico(seleccionado), 0) + html;
        if (q) {
            const otros = medicos.filter((m) => !docsCon.has(m.doc) && m.doc !== seleccionado && filtra(m)).slice(0, 12);
            if (otros.length) html += `<div class="cx-medicos-sep">Otros médicos</div>` + otros.map((m) => item(m, 0)).join('');
        } else {
            html += `<p class="cx-ayuda px-1 mt-2">Para agregar CUPS por evento a otro médico, búsquelo por nombre o documento.</p>`;
        }
        el('cx-evento-medicos').innerHTML = html;
    }

    function pintarMedico() {
        const sinMedico = !seleccionado;
        el('cx-evento-vacio').hidden = !sinMedico;
        el('cx-evento-detalle').hidden = sinMedico;
        if (sinMedico) return;
        const m = datosMedico(seleccionado);
        const lista = delMedico(seleccionado);
        el('cx-evento-nombre').textContent = m.nombre;
        el('cx-evento-sub').textContent = [m.especialidad, 'Documento ' + m.doc].filter(Boolean).join(' · ');
        el('cx-evento-total').textContent = num(lista.length);
        pintarResultados();
        pintarLista();
    }

    function pintarLista() {
        const cuerpo = el('cx-evento-lista');
        const q = normalizar(el('cx-evento-filtrar').value.trim());
        const todos = delMedico(seleccionado);
        const filas = todos
            .filter((r) => !q || normalizar((r.CupsCodigo || '') + ' ' + r.Cups + ' ' + texto(r.Descripcion)).includes(q))
            .sort((a, b) => String(a.CupsCodigo || 'zz' + a.Cups).localeCompare(String(b.CupsCodigo || 'zz' + b.Cups)));
        el('cx-evento-mostrando').textContent = todos.length
            ? (filas.length === todos.length ? plural(todos.length, 'CUPS', 'CUPS') : `${filas.length} de ${todos.length} CUPS`) : '';
        if (!todos.length) {
            cuerpo.innerHTML = '<tr><td colspan="3"><div class="cx-vacio-lista"><i class="fas fa-hand-holding-medical"></i>Este médico no tiene CUPS por evento. Búsquelos arriba por código o nombre y agréguelos.</div></td></tr>';
            return;
        }
        if (!filas.length) {
            cuerpo.innerHTML = '<tr><td colspan="3"><div class="cx-vacio-lista">Ningún CUPS de este médico coincide con el filtro.</div></td></tr>';
            return;
        }
        // El mismo OID dos veces para el mismo médico: sobra una fila (no cambia la liquidación, pero se puede quitar)
        const veces = new Map();
        todos.forEach((r) => veces.set(String(r.Cups), (veces.get(String(r.Cups)) || 0) + 1));
        cuerpo.innerHTML = filas.map((r) => {
            const id = String(r.IdCupsEvento);
            const confirmar = porConfirmar === id;
            const repetido = veces.get(String(r.Cups)) > 1
                ? '<span class="cx-repetido" title="Este médico tiene este CUPS más de una vez; puede quitar una">repetido</span>' : '';
            return `<tr>
                <td class="cx-codigo">${r.CupsCodigo ? esc(r.CupsCodigo) : `<span class="cx-oid" title="El catálogo del hospital no publica este OID">OID ${esc(r.Cups)}</span>`}</td>
                <td>${esc(texto(r.Descripcion))}${repetido}</td>
                <td class="text-end">${confirmar
                    ? `<button type="button" class="cx-btn cx-btn-peligro" data-quitar="${esc(id)}">Quitar</button>`
                    : `<button type="button" class="cx-quitar" data-quitar="${esc(id)}" aria-label="Quitar ${esc(r.CupsCodigo || 'OID ' + r.Cups)}" title="Quitar"><i class="fas fa-trash-alt"></i></button>`}</td>
            </tr>`;
        }).join('');
    }

    /* ------------------------------------------------------------------ buscador del catálogo */
    function buscar() {
        const q = normalizar(el('cx-evento-buscar').value.trim());
        enfocado = -1;
        if (!catalogo || !q) { resultados = []; pintarResultados(); return; }
        const palabras = q.split(/\s+/).filter(Boolean);
        const soloNumeros = /^\d+$/.test(q);
        resultados = catalogo.filter((c) => (soloNumeros ? c.Cups.includes(q) : palabras.every((p) => c._txt.includes(p))));
        resultados.sort((a, b) => soloNumeros
            ? ((a.Cups.startsWith(q) ? 0 : 1) - (b.Cups.startsWith(q) ? 0 : 1)) || a.Cups.localeCompare(b.Cups)
            : String(a.Procedimiento).localeCompare(String(b.Procedimiento), 'es'));
        pintarResultados();
    }

    function pintarResultados() {
        const caja = el('cx-evento-resultados');
        if (!caja) return;
        const hayConsulta = el('cx-evento-buscar').value.trim();
        if (!catalogo) {
            caja.innerHTML = errorCatalogo
                ? `<div class="cx-aviso cx-alerta"><i class="fas fa-exclamation-triangle me-2"></i>${esc(errorCatalogo)} <button type="button" class="cx-mini ms-2" data-recargar-catalogo>Reintentar</button></div>`
                : (hayConsulta ? '<div class="cx-aviso"><span class="spinner-border spinner-border-sm me-2"></span>Cargando el catálogo de CUPS del hospital…</div>' : '');
            return;
        }
        if (!hayConsulta) { caja.innerHTML = ''; return; }
        if (!resultados.length) {
            caja.innerHTML = '<div class="cx-aviso">Ningún CUPS del catálogo coincide. Pruebe con el código de 6 dígitos o con otra palabra del nombre.</div>';
            return;
        }
        const tiene = new Set(delMedico(seleccionado).map((r) => String(r.Cups)));
        const faltan = resultados.filter((c) => !tiene.has(c.OID));
        let cabecera = `<span>${plural(resultados.length, 'resultado', 'resultados')}${resultados.length > MAX_VISIBLES ? ` · se muestran los primeros ${MAX_VISIBLES}` : ''}</span>`;
        if (faltan.length > 1 && faltan.length <= MAX_AGREGAR_TODOS) cabecera += `<button type="button" class="cx-mini" data-agregar-todos>Agregar los ${faltan.length}</button>`;
        caja.innerHTML = `<div class="cx-resultados-cabecera">${cabecera}</div>` + resultados.slice(0, MAX_VISIBLES).map((c, i) => {
            const ya = tiene.has(c.OID);
            return `<div class="cx-resultado ${ya ? 'cx-ya' : ''} ${i === enfocado ? 'cx-enfocado' : ''}" role="option" data-indice="${i}" aria-selected="${i === enfocado}">
                <span class="cx-codigo">${esc(c.Cups)}</span>
                <span class="cx-nombre">${esc(c.Procedimiento)}</span>
                <span class="cx-grupo">${c.GrupoQuiCodigo ? 'Grupo ' + esc(c.GrupoQuiCodigo) : ''}</span>
                ${ya ? '<span class="cx-marca">Ya lo tiene</span>' : '<span class="cx-mini">Agregar</span>'}
            </div>`;
        }).join('');
    }

    /* ------------------------------------------------------------------ guardar */
    function agregar(cups) {
        if (ocupado || !seleccionado) return;
        const tiene = new Set(delMedico(seleccionado).map((r) => String(r.Cups)));
        const nuevos = cups.filter((c) => !tiene.has(c.OID));
        if (!nuevos.length) return;
        ocupado = true;
        const nombre = datosMedico(seleccionado).nombre;
        $.ajax({ url: API + '?Accion=AgregarVarios', method: 'POST', dataType: 'json',
                 data: { DocumentoMedico: seleccionado, Oids: JSON.stringify(nuevos.map((c) => c.OID)) } })
            .done((r) => {
                (r.agregados || []).forEach((a) => registros.push({ IdCupsEvento: a.IdCupsEvento, DocumentoMedico: seleccionado, Cups: a.Cups,
                    CupsCodigo: a.CupsCodigo, Descripcion: a.Descripcion, NombreMedico: nombre }));
                const n = (r.agregados || []).length;
                if (r.success && n) aviso('success', n === 1 ? `${r.agregados[0].CupsCodigo} agregado a ${nombre}` : `${n} CUPS agregados a ${nombre}`);
                else if (!r.success) Swal.fire('No se agregó todo', r.message || 'El servidor no confirmó el guardado.', 'error');
                if ((r.noEncontrados || []).length) aviso('warning', `${r.noEncontrados.length} no están en el catálogo y no se agregaron`);
                pintarMedicos(); pintarMedico();
            })
            .fail(() => Swal.fire('No se agregó', 'Falló la conexión con el servidor. Intente de nuevo.', 'error'))
            .always(() => { ocupado = false; });
    }

    function agregarTodos() {
        const tiene = new Set(delMedico(seleccionado).map((r) => String(r.Cups)));
        const faltan = resultados.filter((c) => !tiene.has(c.OID));
        if (faltan.length <= 20) { agregar(faltan); return; }
        Swal.fire({
            title: `¿Agregar ${faltan.length} CUPS?`,
            text: `Todos los resultados de la búsqueda quedarán como CUPS por evento de ${datosMedico(seleccionado).nombre}.`,
            icon: 'question', showCancelButton: true, confirmButtonText: `Agregar ${faltan.length}`, cancelButtonText: 'Cancelar',
        }).then((x) => { if (x.isConfirmed) agregar(faltan); });
    }

    function quitar(id) {
        if (porConfirmar !== id) {
            // Primera pulsación: el botón pasa a "Quitar"; la segunda confirma. Vuelve solo a los 4 segundos.
            porConfirmar = id;
            pintarLista();
            clearTimeout(quitar.espera);
            quitar.espera = setTimeout(() => { if (porConfirmar === id) { porConfirmar = null; pintarLista(); } }, 4000);
            return;
        }
        porConfirmar = null;
        const fila = registros.find((r) => String(r.IdCupsEvento) === id);
        $.ajax({ url: API + '?Accion=Eliminar', method: 'POST', dataType: 'json', data: { IdCupsEvento: id } })
            .done((r) => {
                if (r && r.success) {
                    registros = registros.filter((x) => String(x.IdCupsEvento) !== id);
                    aviso('success', `${fila ? (fila.CupsCodigo || 'OID ' + fila.Cups) : 'CUPS'} quitado`);
                } else {
                    Swal.fire('No se quitó', (r && r.message) || 'El servidor no confirmó.', 'error');
                }
                pintarMedicos(); pintarMedico();
            })
            .fail(() => Swal.fire('No se quitó', 'Falló la conexión con el servidor. Intente de nuevo.', 'error'));
    }

    /* ------------------------------------------------------------------ eventos */
    function iniciar() {
        if (iniciado || !el('cx-evento')) return;
        iniciado = true;
        el('cx-evento-buscar-medico').addEventListener('input', pintarMedicos);
        el('cx-evento-medicos').addEventListener('click', (e) => {
            const b = e.target.closest('[data-medico]');
            if (!b) return;
            seleccionado = b.dataset.medico;
            porConfirmar = null;
            el('cx-evento-filtrar').value = '';
            pintarMedicos(); pintarMedico();
            if (window.matchMedia('(max-width: 1100px)').matches) el('cx-evento-detalle').scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
        const buscador = el('cx-evento-buscar');
        let espera = null;
        buscador.addEventListener('input', () => { clearTimeout(espera); espera = setTimeout(buscar, 120); });
        buscador.addEventListener('keydown', (e) => {
            const visibles = Math.min(resultados.length, MAX_VISIBLES);
            if (e.key === 'ArrowDown' && visibles) { e.preventDefault(); enfocado = (enfocado + 1) % visibles; pintarResultados(); }
            else if (e.key === 'ArrowUp' && visibles) { e.preventDefault(); enfocado = enfocado <= 0 ? visibles - 1 : enfocado - 1; pintarResultados(); }
            else if (e.key === 'Enter') {
                e.preventDefault();
                const i = enfocado >= 0 ? enfocado : (visibles === 1 ? 0 : -1);
                if (i >= 0) agregar([resultados[i]]);
            } else if (e.key === 'Escape') { buscador.value = ''; buscar(); }
        });
        el('cx-evento-resultados').addEventListener('click', (e) => {
            if (e.target.closest('[data-recargar-catalogo]')) { cargarCatalogo(true); return; }
            if (e.target.closest('[data-agregar-todos]')) { agregarTodos(); return; }
            const fila = e.target.closest('.cx-resultado');
            if (!fila || fila.classList.contains('cx-ya')) return;
            const c = resultados[parseInt(fila.dataset.indice, 10)];
            if (c) agregar([c]);
        });
        el('cx-evento-filtrar').addEventListener('input', pintarLista);
        el('cx-evento-lista').addEventListener('click', (e) => {
            const b = e.target.closest('[data-quitar]');
            if (b) quitar(b.dataset.quitar);
        });
    }

    return { iniciar, abrir };
})();
