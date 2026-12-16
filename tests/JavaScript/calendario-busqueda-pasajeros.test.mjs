import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const vista = readFileSync(new URL('../../resources/views/admin/calendarios/calendario.blade.php', import.meta.url), 'utf8');
const inicio = vista.indexOf('        function iniciarBusquedaPasajeros() {');
const fin = vista.indexOf("        document.addEventListener('DOMContentLoaded'", inicio);
assert.ok(inicio !== -1 && fin !== -1);

function entorno(conDataTables) {
    const buscar = {
        value: '', handlers: {},
        addEventListener(evento, handler) { this.handlers[evento] = handler; },
        escribir(valor) { this.value = valor; this.handlers.input(); },
    };
    const filas = [
        { cells: [{ textContent: 'Ana García' }, { textContent: '12345' }], hidden: false },
        { cells: [{ textContent: 'Luis Pérez' }, { textContent: '98765' }], hidden: false },
    ];
    const cuerpo = { rows: filas, hidden: true };
    const tabla = { tBodies: [cuerpo] };
    const mensaje = { textContent: '' };
    const campos = { buscarPasajeros: buscar, tablaSeleccionPasajeros: tabla, tablaPasajerosMensaje: mensaje };
    const filtros = [];
    let visibles = [];
    let busqueda = '';
    let opciones;
    let mostrarModal;
    const api = {
        columns: { adjust() {} },
        search(valor) { busqueda = valor; return this; },
        draw() {
            visibles = filas.filter(fila => filtros.every(filtro => filtro({ nTable: tabla }))
                && `${fila.cells[0].textContent} ${fila.cells[1].textContent}`.toLowerCase().includes(busqueda.toLowerCase()));
        },
    };
    const jQuery = elemento => {
        if (elemento === '#ocupacionModal') return { on(evento, handler) { mostrarModal = handler; } };
        assert.equal(elemento, tabla);
        return { DataTable(config) { opciones = config; api.draw(); return api; } };
    };
    jQuery.fn = { modal() {}, dataTable: { ext: { search: filtros } } };
    if (conDataTables) jQuery.fn.DataTable = () => {};
    const contexto = vm.createContext({
        document: { getElementById: id => campos[id] },
        window: { jQuery },
        jQuery,
    });
    vm.runInContext(vista.slice(inicio, fin), contexto);
    contexto.iniciarBusquedaPasajeros();
    return { buscar, filas, cuerpo, tabla, mensaje, filtros, opciones, visibles: () => visibles, mostrarModal: () => mostrarModal() };
}

test('DataTable inicia vacío y filtra al escribir por nombre o documento', () => {
    const { buscar, cuerpo, tabla, filtros, opciones, visibles, mostrarModal } = entorno(true);
    assert.equal(cuerpo.hidden, false);
    assert.equal(visibles().length, 0);
    assert.equal(opciones.dom, 'rtip');
    assert.equal(opciones.pageLength, 5);
    assert.equal(filtros[0]({ nTable: {} }), true);
    assert.equal(filtros[0]({ nTable: tabla }), false);
    buscar.escribir('ana');
    assert.deepEqual(visibles().map(fila => fila.cells[1].textContent), ['12345']);
    buscar.escribir('987');
    assert.deepEqual(visibles().map(fila => fila.cells[1].textContent), ['98765']);
    mostrarModal();
    assert.equal(buscar.value, '');
    assert.equal(visibles().length, 0);
    buscar.escribir('no existe');
    assert.equal(visibles().length, 0);
    buscar.escribir('  ');
    assert.equal(visibles().length, 0);
    buscar.escribir('');
    assert.equal(visibles().length, 0);
});

test('sin DataTables mantiene búsqueda funcional y avisa que no hay paginación', () => {
    const { buscar, filas, cuerpo, mensaje, mostrarModal } = entorno(false);
    assert.equal(cuerpo.hidden, false);
    assert.ok(filas.every(fila => fila.hidden));
    assert.match(mensaje.textContent, /sin paginación/);
    buscar.escribir('pérez 987');
    assert.equal(filas[0].hidden, true);
    assert.equal(filas[1].hidden, false);
    mostrarModal();
    assert.equal(buscar.value, '');
    assert.ok(filas.every(fila => fila.hidden));
});
