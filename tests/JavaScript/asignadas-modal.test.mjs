import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const vista = readFileSync(new URL('../../resources/views/admin/calendarios/asignadas.blade.php', import.meta.url), 'utf8');
const inicio = vista.indexOf('        function seleccionarPasajeroAsignacion(');
const fin = vista.indexOf('        $(function()', inicio);
assert.ok(inicio !== -1 && fin !== -1);

function entorno() {
    function elemento() {
        return {
            dataset: {}, children: [], textContent: '',
            appendChild(hijo) { this.children.push(hijo); hijo.parent = this; },
            replaceChildren() { this.children = []; },
            setAttribute(nombre, valor) { this[nombre] = valor; },
            addEventListener(nombre, callback) { this[nombre] = callback; },
            remove() { this.parent.children.splice(this.parent.children.indexOf(this), 1); },
        };
    }
    const pasajero = { value: '', dataset: { nombre: 'Ana - 111', cuentaPax: '1' } };
    const radios = new Map(['7', '8', '9', '10'].map(value => [value, {
        value, dataset: { nombre: 'Ana - 111', comanda: 'SI', cuentaPax: '1' }, checked: false,
    }]));
    const comanda = { value: '' };
    const pension = { value: '', focus() {} };
    const celiaco = { checked: false };
    const vegetariano = { checked: false };
    const diabetico = { checked: false };
    const reserva = {
        value: '', selectedIndex: 0, dataset: { anterior: '' }, focused: false,
        options: [{ dataset: { plazas: '3', ocupadas: '1' } }],
        focus() { this.focused = true; },
    };
    const cuerpo = elemento();
    Object.defineProperty(cuerpo, 'rows', { get() { return this.children; } });
    const mensaje = { textContent: '' };
    const elementos = {
        asignar_reserva: reserva, asignar_pasajero: pasajero, asignar_comanda: comanda,
        asignar_pension: pension, asignar_celiaco: celiaco, asignar_vegetariano: vegetariano, asignar_diabetico: diabetico,
        buscarPasajerosAsignacion: { value: '' }, asignarSeleccionado: { textContent: '' },
        asignarPasajeros: cuerpo, asignarMensaje: mensaje,
    };
    const almacen = new Map();
    const storage = {
        setItem(key, value) { almacen.set(key, value); },
        getItem(key) { return almacen.get(key) || null; },
        removeItem(key) { almacen.delete(key); },
    };
    const contexto = vm.createContext({
        pasajerosDisponiblesAsignacion: radios,
        document: { getElementById(id) { return elementos[id]; }, createElement: elemento, querySelectorAll() { return []; } },
        sessionStorage: storage,
        window: { location: { href: 'http://example.test/asignadas?volver_modal=1' }, history: { replaceState() {} } },
        URL, console: { error() {} }, $: () => ({ modal() {} }),
    });
    vm.runInContext(vista.slice(inicio, fin), contexto);
    return { reserva, pasajero, comanda, pension, celiaco, vegetariano, diabetico, cuerpo, mensaje, contexto, almacen, radios, storage };
}

test('carga pasajeros con su comanda, rechaza duplicados y permite quitarlos', () => {
    const { reserva, pasajero, comanda, pension, diabetico, cuerpo, mensaje, contexto } = entorno();
    assert.equal(contexto.validarAsignacion(), false);
    reserva.value = '3';
    contexto.seleccionarPasajeroAsignacion('7');
    assert.equal(comanda.value, 'SI');
    comanda.value = 'NO';
    pension.value = 'Sin pensión';
    diabetico.checked = true;
    contexto.cargarPasajeroAsignacion();
    assert.equal(contexto.validarAsignacion(), true);
    assert.equal(cuerpo.rows[0].children[1].children[0].name, 'pasajeros[p7][id]');
    assert.equal(cuerpo.rows[0].children[1].children[1].value, 'NO');
    assert.equal(cuerpo.rows[0].children[2].textContent, 'Sin pensión · Diabético');
    assert.equal(cuerpo.rows[0].children[2].children[3].name, 'pasajeros[p7][diabetico]');
    assert.equal(cuerpo.rows[0].children[2].children[3].value, '1');
    contexto.cargarPasajeroAsignacion();
    assert.match(mensaje.textContent, /ya está/);
    cuerpo.rows[0].children[3].children[0].click();
    assert.equal(contexto.validarAsignacion(), false);
});

test('cuenta los pasajeros existentes y nuevos, pero no los menores de cinco años', () => {
    const { reserva, pasajero, comanda, pension, cuerpo, mensaje, contexto } = entorno();
    pasajero.value = '7';
    comanda.value = 'SI';
    pension.value = 'Media';
    contexto.cargarPasajeroAsignacion();
    assert.match(mensaje.textContent, /Seleccione una reserva/);
    assert.equal(reserva.focused, true);
    reserva.value = '3';
    contexto.cambiarReservaAsignacion();
    contexto.cargarPasajeroAsignacion();
    pasajero.value = '8';
    pension.value = 'Media';
    contexto.cargarPasajeroAsignacion();
    pasajero.value = '9';
    pension.value = 'Media';
    contexto.cargarPasajeroAsignacion();
    assert.equal(cuerpo.rows.length, 2);
    assert.match(mensaje.textContent, /3 plaza/);
    pasajero.dataset.cuentaPax = '0';
    contexto.cargarPasajeroAsignacion();
    assert.equal(cuerpo.rows.length, 3);
    assert.match(cuerpo.rows[2].children[0].textContent, /menor de 5 años/);
    cuerpo.rows[0].children[3].children[0].click();
    pasajero.value = '10';
    pasajero.dataset.cuentaPax = '1';
    pension.value = 'Media';
    contexto.cargarPasajeroAsignacion();
    assert.equal(cuerpo.rows.length, 3);
});

test('rechaza reservas sin capacidad o con plazas insuficientes al cambiar de reserva', () => {
    const { reserva, pasajero, comanda, pension, cuerpo, mensaje, contexto } = entorno();
    reserva.value = '3';
    contexto.cambiarReservaAsignacion();
    pasajero.value = '7';
    comanda.value = 'SI';
    pension.value = 'Completa';
    contexto.cargarPasajeroAsignacion();
    reserva.value = '4';
    reserva.options[0].dataset = { plazas: '1', ocupadas: '1' };
    contexto.cambiarReservaAsignacion();
    assert.equal(reserva.value, '3');
    assert.match(mensaje.textContent, /suficientes plazas/);
    assert.equal(cuerpo.rows.length, 1);
    reserva.options[0].dataset.plazas = '';
    pasajero.value = '8';
    pension.value = 'Completa';
    contexto.cargarPasajeroAsignacion();
    assert.match(mensaje.textContent, /No se pudo determinar/);
    assert.equal(contexto.validarAsignacion(), false);
});

test('restaura los pasajeros luego de un error aun si la capacidad cambió', () => {
    const { reserva, pasajero, comanda, pension, cuerpo, contexto } = entorno();
    reserva.value = '3';
    reserva.options[0].dataset = { plazas: '1', ocupadas: '1' };
    pasajero.value = '7';
    comanda.value = 'SI';
    pension.value = 'Completa';
    contexto.cargarPasajeroAsignacion(true);
    assert.equal(cuerpo.rows.length, 1);
    assert.equal(contexto.validarAsignacion(), false);
});

test('exige pensión y conserva el borrador al editar un pasajero', () => {
    const { reserva, pasajero, comanda, pension, celiaco, diabetico, cuerpo, mensaje, contexto, almacen } = entorno();
    reserva.value = '3';
    contexto.seleccionarPasajeroAsignacion('7');
    contexto.cargarPasajeroAsignacion();
    assert.match(mensaje.textContent, /Seleccione una pensión/);
    pension.value = 'Completa';
    diabetico.checked = true;
    contexto.cargarPasajeroAsignacion();
    contexto.seleccionarPasajeroAsignacion('8');
    pension.value = 'Media';
    celiaco.checked = true;
    comanda.value = 'NO';
    assert.equal(contexto.guardarAsignacionParaEditar(), true);
    assert.ok(almacen.has('asignacionPendiente'));
    contexto.limpiarFormularioAsignacion();
    contexto.restaurarAsignacionTrasEditar();
    assert.equal(reserva.value, '3');
    assert.equal(pasajero.value, '8');
    assert.equal(comanda.value, 'NO');
    assert.equal(pension.value, 'Media');
    assert.equal(celiaco.checked, true);
    assert.equal(cuerpo.rows[0].dataset.pension, 'Completa');
    assert.equal(cuerpo.rows[0].dataset.diabetico, '1');
    assert.equal(almacen.has('asignacionPendiente'), false);
});

test('avisa y conserva el borrador si no se puede recuperar un pasajero', () => {
    const { reserva, pension, contexto, mensaje, almacen, radios } = entorno();
    reserva.value = '3';
    contexto.seleccionarPasajeroAsignacion('7');
    pension.value = 'Completa';
    contexto.cargarPasajeroAsignacion();
    contexto.guardarAsignacionParaEditar();
    contexto.limpiarFormularioAsignacion();
    radios.delete('7');
    contexto.restaurarAsignacionTrasEditar();
    assert.match(mensaje.textContent, /No se pudieron recuperar/);
    assert.ok(almacen.has('asignacionPendiente'));
});

test('no abre la edición si no puede guardar el borrador', () => {
    const { contexto, storage, mensaje } = entorno();
    storage.setItem = () => { throw new Error('sin almacenamiento'); };
    assert.equal(contexto.guardarAsignacionParaEditar(), false);
    assert.match(mensaje.textContent, /No se pudo conservar/);
});

test('limpia la lista y los campos al cerrar el modal', () => {
    const { reserva, pasajero, comanda, pension, cuerpo, mensaje, contexto } = entorno();
    reserva.value = '3';
    pasajero.value = '7';
    comanda.value = 'SI';
    pension.value = 'Completa';
    contexto.cargarPasajeroAsignacion();
    contexto.limpiarFormularioAsignacion();
    assert.equal(cuerpo.rows.length, 0);
    assert.equal(reserva.value, '');
    assert.equal(pasajero.value, '');
    assert.equal(comanda.value, '');
    assert.equal(mensaje.textContent, '');
});
