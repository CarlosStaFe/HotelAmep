import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const vista = readFileSync(new URL('../../resources/views/admin/calendarios/calendario.blade.php', import.meta.url), 'utf8');
const inicio = vista.indexOf('        function seleccionarPasajeroModal(id) {');
const fin = vista.indexOf("        document.addEventListener('DOMContentLoaded'", inicio);
assert.ok(inicio !== -1 && fin !== -1);
const funcion = vista.slice(inicio, fin);

function crearEntorno() {
    const crearElemento = () => ({
        dataset: {},
        children: [],
        textContent: '',
        appendChild(hijo) { this.children.push(hijo); hijo.parent = this; },
        replaceChildren() { this.children = []; },
        setAttribute(nombre, valor) { this[nombre] = valor; },
        addEventListener(nombre, callback) { this[nombre] = callback; },
        remove() { this.parent.children.splice(this.parent.children.indexOf(this), 1); },
    });
    const pasajero = { value: '', dataset: { nombre: '' } };
    const comanda = { value: '' };
    const habitacion = { value: '', focused: false, focus() { this.focused = true; } };
    const fechaInicio = { value: '' };
    const fechaFin = { value: '' };
    const pension = { value: '', focused: false, focus() { this.focused = true; } };
    const celiaco = { checked: false };
    const vegetariano = { checked: false };
    const diabetico = { checked: false };
    const cochera = { checked: false };
    const cuerpo = crearElemento();
    Object.defineProperty(cuerpo, 'rows', { get() { return this.children; } });
    const mensaje = { textContent: '' };
    const elementos = {
        ocupacion_pasajero_id: pasajero,
        pasajeroSeleccionado: { textContent: '' },
        ocupacion_comanda: comanda,
        ocupacion_habitacion_id: habitacion,
        ocupacion_fecha_inicio: fechaInicio,
        ocupacion_fecha_fin: fechaFin,
        ocupacion_pension: pension,
        ocupacion_celiaco: celiaco,
        ocupacion_vegetariano: vegetariano,
        ocupacion_diabetico: diabetico,
        ocupacion_cochera: cochera,
        pasajerosModalBody: cuerpo,
        pasajerosModalMensaje: mensaje,
    };
    const errores = [{ eliminado: false, remove() { this.eliminado = true; } }];
    const contexto = vm.createContext({
        habitacionAnterior: '1',
        habitacionSeleccionadaModal: '',
        pasajerosDisponiblesModal: new Map(),
        habitaciones: [
            { id: 10, plazas: 3 },
            { id: 11, plazas: 1 },
            { id: 12, plazas: 0 },
            { id: 13, plazas: null },
        ],
        document: {
            getElementById(id) { return elementos[id]; },
            createElement: crearElemento,
            querySelectorAll(selector) {
                assert.equal(selector, '#ocupacionModal .ocupacion-error');
                return errores;
            },
        },
    });
    vm.runInContext(funcion, contexto);
    return {
        pasajero, comanda, habitacion, fechaInicio, fechaFin, pension, celiaco, vegetariano, diabetico, cochera, cuerpo, mensaje, errores, contexto,
        agregar: contexto.agregarPasajeroModal,
        cambiarHabitacion: contexto.cambiarHabitacionModal,
        limpiar: contexto.limpiarFormularioOcupacion,
    };
}

test('selecciona pasajeros de distintas páginas y permite recuperar o limpiar la selección', () => {
    const { contexto, pasajero, limpiar, habitacion, comanda, pension, agregar, cuerpo } = crearEntorno();
    const ana = { value: '1', dataset: { nombre: 'Ana - 123 - Edad: 30', cuentaPax: '1' }, checked: false };
    const bebe = { value: '2', dataset: { nombre: 'Bebé - 456 - Edad: 2', cuentaPax: '0' }, checked: false };
    contexto.pasajerosDisponiblesModal.set('1', ana);
    contexto.pasajerosDisponiblesModal.set('2', bebe);

    assert.equal(contexto.seleccionarPasajeroModal('1'), true);
    assert.equal(pasajero.value, '1');
    assert.equal(ana.checked, true);
    assert.equal(contexto.seleccionarPasajeroModal(2), true);
    assert.equal(ana.checked, false);
    assert.equal(bebe.checked, true);
    assert.equal(pasajero.dataset.cuentaPax, '0');
    habitacion.value = '10';
    comanda.value = 'NO';
    pension.value = 'Media';
    agregar();
    assert.equal(cuerpo.rows[0].dataset.pasajeroId, '2');
    assert.equal(cuerpo.rows[0].dataset.cuentaPax, '0');
    assert.match(cuerpo.rows[0].children[0].textContent, /Bebé - 456/);
    limpiar();
    assert.equal(bebe.checked, false);
    assert.equal(pasajero.value, '');
    assert.equal(contexto.seleccionarPasajeroModal('999'), false);
});

test('agrega pasajeros con su comanda, impide duplicados y permite quitarlos', () => {
    const { pasajero, comanda, habitacion, pension, cuerpo, mensaje, agregar } = crearEntorno();
    pasajero.value = '1';
    comanda.value = 'SI';
    agregar();
    assert.equal(mensaje.textContent, 'Seleccione una habitación.');
    assert.equal(habitacion.focused, true);
    assert.equal(cuerpo.rows.length, 0);

    habitacion.value = '10';
    pasajero.value = '';
    agregar();
    assert.match(mensaje.textContent, /Seleccione un pasajero/);
    assert.equal(cuerpo.rows.length, 0);

    pasajero.value = '1';
    pasajero.dataset.nombre = ' Ana - 123 ';
    comanda.value = 'SI';
    pension.value = 'Completa';
    agregar();
    assert.equal(cuerpo.rows.length, 1);
    assert.equal(cuerpo.rows[0].children[0].textContent, 'Ana - 123');
    assert.equal(cuerpo.rows[0].children[1].textContent, 'SI');
    assert.equal(cuerpo.rows[0].children[1].children[0].name, 'pasajeros[p1][id]');
    assert.equal(cuerpo.rows[0].children[1].children[0].value, '1');
    assert.equal(cuerpo.rows[0].children[1].children[1].name, 'pasajeros[p1][comanda]');
    assert.equal(cuerpo.rows[0].children[1].children[1].value, 'SI');

    agregar();
    assert.match(mensaje.textContent, /ya está/);
    assert.equal(cuerpo.rows.length, 1);

    pasajero.value = '2';
    pasajero.dataset.nombre = 'Luis - 456';
    comanda.value = 'NO';
    pension.value = 'Desayuno';
    agregar();
    assert.equal(cuerpo.rows.length, 2);
    assert.equal(cuerpo.rows[1].children[0].textContent, 'Luis - 456');
    assert.equal(cuerpo.rows[1].children[1].textContent, 'NO');
    cuerpo.rows[0].children[3].children[0].click();
    assert.equal(cuerpo.rows.length, 1);
    assert.equal(cuerpo.rows[0].dataset.pasajeroId, '2');
});

test('guarda pensión y preferencias por pasajero y limpia la cochera al cancelar', () => {
    const { pasajero, comanda, habitacion, pension, celiaco, vegetariano, diabetico, cochera, cuerpo, agregar, limpiar } = crearEntorno();
    habitacion.value = '10';
    comanda.value = 'SI';
    cochera.checked = true;
    pasajero.value = '1';
    pasajero.dataset.nombre = 'Ana';
    pension.value = 'Completa';
    celiaco.checked = true;
    diabetico.checked = true;
    agregar();
    assert.equal(cuerpo.rows[0].children[2].textContent, 'Completa · Celíaco · Diabético');
    assert.deepEqual(cuerpo.rows[0].children[2].children.map(input => [input.name, input.value]), [
        ['pasajeros[p1][pension]', 'Completa'],
        ['pasajeros[p1][celiaco]', '1'],
        ['pasajeros[p1][vegetariano]', '0'],
        ['pasajeros[p1][diabetico]', '1'],
    ]);
    assert.equal(pension.value, '');
    assert.equal(celiaco.checked, false);
    assert.equal(diabetico.checked, false);
    assert.equal(cochera.checked, true);
    pasajero.value = '2';
    pasajero.dataset.nombre = 'Luis';
    pension.value = 'Media';
    vegetariano.checked = true;
    agregar();
    assert.equal(cuerpo.rows[1].children[2].textContent, 'Media · Vegetariano');
    assert.equal(cuerpo.rows[0].dataset.vegetariano, '0');
    limpiar();
    assert.equal(cochera.checked, false);
    assert.equal(vegetariano.checked, false);
});

test('recupera vegetariano de un borrador creado con el nombre anterior', () => {
    const { contexto, vegetariano, diabetico } = crearEntorno();
    contexto.establecerPreferenciasModal({ vegano: '1' });
    assert.equal(vegetariano.checked, true);
    assert.equal(diabetico.checked, false);
});

test('exige pensión al cargar y al reservar pasajeros recuperados sin pensión', () => {
    const { contexto, pasajero, comanda, habitacion, pension, cuerpo, mensaje, agregar } = crearEntorno();
    habitacion.value = '10';
    pasajero.value = '1';
    pasajero.dataset.nombre = 'Ana';
    comanda.value = 'SI';
    agregar();
    assert.equal(cuerpo.rows.length, 0);
    assert.match(mensaje.textContent, /Seleccione una pensión/);
    assert.equal(pension.focused, true);
    agregar(true);
    assert.equal(cuerpo.rows.length, 1);
    assert.equal(contexto.validarReservaModal(), false);
    assert.match(mensaje.textContent, /Cada pasajero debe tener una pensión/);
    cuerpo.rows[0].children[3].children[0].click();
    pension.value = 'Sin pensión';
    agregar();
    assert.equal(contexto.validarReservaModal(), true);
    assert.equal(cuerpo.rows[0].dataset.pension, 'Sin pensión');
});

test('Reservar exige al menos un pasajero asignado', () => {
    const { contexto, pasajero, comanda, habitacion, pension, mensaje, agregar, cuerpo } = crearEntorno();
    assert.equal(contexto.validarReservaModal(), false);
    assert.match(mensaje.textContent, /al menos un pasajero/);
    habitacion.value = '10';
    pasajero.value = '1';
    comanda.value = 'SI';
    pension.value = 'Completa';
    agregar();
    assert.equal(contexto.validarReservaModal(), true);
    cuerpo.rows[0].children[3].children[0].click();
    assert.equal(contexto.validarReservaModal(), false);
});

test('Cancelar limpia el formulario, la lista temporal y los mensajes', () => {
    assert.match(vista, /data-dismiss="modal" onclick="limpiarFormularioOcupacion\(\)">Cancelar/);
    const { pasajero, comanda, habitacion, fechaInicio, fechaFin, pension, cuerpo, mensaje, errores, contexto, agregar, limpiar } = crearEntorno();
    habitacion.value = '10';
    fechaInicio.value = '2026-11-06';
    fechaFin.value = '2026-11-07';
    pasajero.value = '1';
    pasajero.dataset.nombre = 'Ana - 123';
    comanda.value = 'SI';
    pension.value = 'Completa';
    agregar();
    pasajero.value = '2';
    pasajero.dataset.nombre = 'Luis - 456';
    pension.value = 'Media';
    agregar();
    agregar();
    assert.equal(cuerpo.rows.length, 2);
    assert.match(mensaje.textContent, /ya está/);

    limpiar();
    assert.equal(cuerpo.rows.length, 0);
    assert.equal(mensaje.textContent, '');
    assert.equal(pasajero.value, '');
    assert.equal(comanda.value, '');
    assert.equal(habitacion.value, '');
    assert.equal(fechaInicio.value, '');
    assert.equal(fechaFin.value, '');
    assert.equal(contexto.habitacionAnterior, '');
    assert.equal(errores[0].eliminado, true);
    habitacion.value = '10';
    pasajero.value = '2';
    comanda.value = 'SI';
    pension.value = 'Completa';
    agregar();
    assert.equal(cuerpo.rows.length, 1);
});

test('respeta las plazas, permite reutilizar un lugar y rechaza habitaciones con menor capacidad', () => {
    assert.match(vista, /onchange="cambiarHabitacionModal\(\)"/);
    const { pasajero, comanda, habitacion, pension, cuerpo, mensaje, agregar, cambiarHabitacion } = crearEntorno();
    habitacion.value = '10';
    cambiarHabitacion();
    comanda.value = 'SI';
    for (let id = 1; id <= 3; id++) {
        pasajero.value = String(id);
        pasajero.dataset.nombre = `Pasajero ${id}`;
        pension.value = 'Completa';
        agregar();
    }
    assert.equal(cuerpo.rows.length, 3);
    pasajero.value = '4';
    pension.value = 'Media';
    agregar();
    assert.equal(cuerpo.rows.length, 3);
    assert.match(mensaje.textContent, /3 plaza/);

    habitacion.value = '11';
    cambiarHabitacion();
    assert.equal(habitacion.value, '10');
    assert.match(mensaje.textContent, /suficientes plazas/);
    habitacion.value = '';
    cambiarHabitacion();
    assert.equal(habitacion.value, '10');

    cuerpo.rows[0].children[3].children[0].click();
    agregar();
    assert.equal(cuerpo.rows.length, 3);
    assert.equal(cuerpo.rows[2].dataset.pasajeroId, '4');
});

test('los menores de 5 años no consumen plazas', () => {
    const { pasajero, comanda, habitacion, pension, cuerpo, mensaje, agregar, cambiarHabitacion } = crearEntorno();
    habitacion.value = '11';
    cambiarHabitacion();
    comanda.value = 'SI';
    pasajero.value = '1';
    pasajero.dataset.nombre = 'Adulto';
    pension.value = 'Completa';
    agregar();
    pasajero.value = '2';
    pasajero.dataset.nombre = 'Bebé';
    pasajero.dataset.cuentaPax = '0';
    pension.value = 'Media';
    agregar();
    assert.equal(cuerpo.rows.length, 2);
    assert.match(cuerpo.rows[1].children[0].textContent, /menor de 5 años/);
    pasajero.value = '3';
    pasajero.dataset.cuentaPax = '1';
    pension.value = 'Desayuno';
    agregar();
    assert.equal(cuerpo.rows.length, 2);
    assert.match(mensaje.textContent, /1 plaza/);
});

test('impide asignar pasajeros si no hay plazas o no se conoce la capacidad', () => {
    const { pasajero, comanda, habitacion, pension, cuerpo, mensaje, agregar, cambiarHabitacion } = crearEntorno();
    pasajero.value = '1';
    comanda.value = 'SI';
    pension.value = 'Completa';
    habitacion.value = '12';
    cambiarHabitacion();
    agregar();
    assert.equal(cuerpo.rows.length, 0);
    assert.match(mensaje.textContent, /0 plaza/);
    habitacion.value = '13';
    cambiarHabitacion();
    agregar();
    assert.equal(cuerpo.rows.length, 0);
    assert.match(mensaje.textContent, /No se pudo determinar/);
});
