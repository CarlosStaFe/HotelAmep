import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const vista = readFileSync(new URL('../../resources/views/admin/calendarios/calendario.blade.php', import.meta.url), 'utf8');
const inicio = vista.indexOf('        function guardarModalParaEditarPasajero() {');
const fin = vista.indexOf("        document.addEventListener('DOMContentLoaded'", inicio);
assert.ok(inicio !== -1 && fin !== -1);

function entorno() {
    const campos = {
        ocupacion_habitacion_id: { value: '10' },
        ocupacion_fecha_inicio: { value: '2026-12-20' },
        ocupacion_fecha_fin: { value: '2026-12-22' },
        ocupacion_pasajero_id: { value: '2' },
        ocupacion_comanda: { value: 'NO' },
        ocupacion_pension: { value: 'Media' },
        ocupacion_celiaco: { checked: false },
        ocupacion_vegetariano: { checked: true },
        ocupacion_diabetico: { checked: true },
        ocupacion_cochera: { checked: true },
        fecha_inicio: { value: '2026-12-19' },
        fecha_fin: { value: '2026-12-28' },
        estado: { value: 'Disponible' },
        pasajeros: { value: '2' },
        pasajerosModalBody: { rows: [{ dataset: { pasajeroId: '1', comanda: 'SI', pension: 'Completa', celiaco: '1', vegetariano: '0', diabetico: '1' } }] },
        pasajerosModalMensaje: { textContent: '' },
        resultadoBusqueda: { classList: { contains: () => false } },
    };
    const almacenamiento = new Map();
    const sessionStorage = {
        setItem(clave, valor) { almacenamiento.set(clave, valor); },
        getItem(clave) { return almacenamiento.get(clave) ?? null; },
        removeItem(clave) { almacenamiento.delete(clave); },
    };
    const historial = [];
    const contexto = vm.createContext({
        document: { getElementById: id => campos[id] },
        sessionStorage,
        window: {
            location: { href: 'http://localhost/admin/calendarios/calendario?volver_modal=1' },
            history: { replaceState: (estado, titulo, url) => historial.push(url.toString()) },
        },
        URL,
        console: { error() {} },
        calendario: { getDate: () => '2026-12-21', gotoDate(fecha) { this.fecha = fecha; } },
        formatoFechaLocal: fecha => fecha,
        habitaciones: [{ id: 10 }, { id: 11 }],
        habitacionesFiltradasActuales: [{ id: 10 }, { id: 11 }],
        habitacionAnterior: '',
        filtrarCalendario() { contexto.filtroEjecutado = true; },
        abrirModalOcupacion(inicio, fin) {
            contexto.modalAbierto = true;
            campos.ocupacion_habitacion_id.value = contexto.habitacionAnterior;
            campos.ocupacion_fecha_inicio.value = inicio;
            campos.ocupacion_fecha_fin.value = fin;
        },
        seleccionarPasajeroModal(id) {
            campos.ocupacion_pasajero_id.value = String(id);
            return ['1', '2'].includes(String(id));
        },
        establecerPreferenciasModal(datos) {
            campos.ocupacion_pension.value = datos.pension || '';
            campos.ocupacion_celiaco.checked = datos.celiaco === true || datos.celiaco === '1';
            campos.ocupacion_vegetariano.checked = datos.vegetariano === true || datos.vegetariano === '1';
            campos.ocupacion_diabetico.checked = datos.diabetico === true || datos.diabetico === '1';
        },
        agregarPasajeroModal() {
            campos.pasajerosModalBody.rows.push({
                dataset: {
                    pasajeroId: campos.ocupacion_pasajero_id.value, comanda: campos.ocupacion_comanda.value,
                    pension: campos.ocupacion_pension.value, celiaco: campos.ocupacion_celiaco.checked ? '1' : '0',
                    vegetariano: campos.ocupacion_vegetariano.checked ? '1' : '0',
                    diabetico: campos.ocupacion_diabetico.checked ? '1' : '0',
                },
            });
        },
    });
    vm.runInContext(vista.slice(inicio, fin), contexto);
    return { campos, almacenamiento, sessionStorage, historial, contexto };
}

test('guarda y recupera habitación, fechas, filtros y pasajeros al regresar de editar', () => {
    const { campos, almacenamiento, historial, contexto } = entorno();
    assert.equal(contexto.guardarModalParaEditarPasajero(), true);
    campos.pasajerosModalBody.rows = [];
    campos.ocupacion_habitacion_id.value = '';
    campos.ocupacion_fecha_inicio.value = '';
    campos.ocupacion_fecha_fin.value = '';
    campos.ocupacion_pasajero_id.value = '';
    campos.ocupacion_comanda.value = '';
    campos.ocupacion_pension.value = '';
    campos.ocupacion_vegetariano.checked = false;
    campos.ocupacion_diabetico.checked = false;
    campos.ocupacion_cochera.checked = false;
    campos.estado.value = 'Todas';
    contexto.restaurarModalTrasEditarPasajero();
    assert.equal(contexto.modalAbierto, true);
    assert.equal(contexto.filtroEjecutado, true);
    assert.equal(campos.ocupacion_habitacion_id.value, '10');
    assert.equal(campos.ocupacion_fecha_inicio.value, '2026-12-20');
    assert.equal(campos.ocupacion_fecha_fin.value, '2026-12-22');
    assert.equal(campos.estado.value, 'Disponible');
    assert.equal(campos.ocupacion_pasajero_id.value, '2');
    assert.equal(campos.ocupacion_comanda.value, 'NO');
    assert.equal(campos.ocupacion_pension.value, 'Media');
    assert.equal(campos.ocupacion_vegetariano.checked, true);
    assert.equal(campos.ocupacion_diabetico.checked, true);
    assert.equal(campos.ocupacion_cochera.checked, true);
    assert.equal(campos.pasajerosModalBody.rows[0].dataset.pasajeroId, '1');
    assert.equal(campos.pasajerosModalBody.rows[0].dataset.comanda, 'SI');
    assert.equal(campos.pasajerosModalBody.rows[0].dataset.pension, 'Completa');
    assert.equal(campos.pasajerosModalBody.rows[0].dataset.celiaco, '1');
    assert.equal(campos.pasajerosModalBody.rows[0].dataset.diabetico, '1');
    assert.equal(contexto.calendario.fecha, '2026-12-21');
    assert.equal(almacenamiento.size, 0);
    assert.equal(historial[0], 'http://localhost/admin/calendarios/calendario');
});

test('informa si no puede guardar o recuperar el borrador', () => {
    const { campos, sessionStorage, contexto } = entorno();
    sessionStorage.setItem = () => { throw new Error('almacenamiento deshabilitado'); };
    assert.equal(contexto.guardarModalParaEditarPasajero(), false);
    assert.match(campos.pasajerosModalMensaje.textContent, /No se pudo conservar/);
    contexto.restaurarModalTrasEditarPasajero();
    assert.equal(contexto.modalAbierto, true);
    assert.match(campos.pasajerosModalMensaje.textContent, /No se pudo recuperar/);
});

test('avisa y conserva el borrador si falta un pasajero al regresar', () => {
    const { campos, almacenamiento, historial, contexto } = entorno();
    assert.equal(contexto.guardarModalParaEditarPasajero(), true);
    campos.pasajerosModalBody.rows = [];
    contexto.seleccionarPasajeroModal = id => String(id) !== '1';
    contexto.restaurarModalTrasEditarPasajero();
    assert.match(campos.pasajerosModalMensaje.textContent, /No se pudieron recuperar todos/);
    assert.equal(almacenamiento.size, 1);
    assert.equal(historial.length, 0);
});
