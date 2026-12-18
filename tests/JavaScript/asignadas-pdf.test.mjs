import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const vista = readFileSync(new URL('../../resources/views/admin/calendarios/asignadas.blade.php', import.meta.url), 'utf8');
const inicio = vista.indexOf('        async function generarPdfAsignadas(tabla)');
const fin = vista.indexOf('        function ocultarValoresRepetidos', inicio);
assert.ok(inicio !== -1 && fin !== -1);

function fila(estado, cochera, pasajero, { habitacion = '03', reserva = '1', checkin = '17-01-2027', checkout = '20-01-2027' } = {}) {
    const cells = [checkin, checkout, habitacion, pasajero, '123', 'SI', 'Media',
        'No', 'SI', 'No', estado, 'Acciones'].map(textContent => ({ textContent }));
    cells[0].dataset = { order: checkin.split('-').reverse().join('-') };
    cells[1].dataset = { order: checkout.split('-').reverse().join('-') };
    return {
        dataset: { estado, cochera, habitacionId: habitacion, reservaId: reserva },
        cells,
    };
}

function herramientasLogo(mensaje) {
    const boton = { dataset: { logoUrl: '/assets/img/pinarverde.png' } };
    const campos = {
        generarAsignadasPdf: boton,
        asignadasPdfMensaje: mensaje,
        asignadasPdfCheckin: { value: '2027-01-01' },
        asignadasPdfCheckout: { value: '2027-12-31' },
    };
    const estados = ['Reservada', 'Confirmada', 'Ocupada'];
    return {
        boton, campos, estados,
        document: {
            getElementById: id => campos[id],
            querySelectorAll: () => estados.map(value => ({ value })),
        },
        fetch: async url => {
            assert.equal(url, '/assets/img/pinarverde.png');
            return { ok: true, blob: async () => 'imagen' };
        },
        FileReader: class {
            readAsDataURL(imagen) {
                assert.equal(imagen, 'imagen');
                this.result = 'data:image/png;base64,logo';
                this.onload();
            }
        },
    };
}

test('el PDF incluye el logo y las filas filtradas excepto las liberadas', async () => {
    const mensaje = {};
    let documento;
    let archivo;
    const filas = [fila('Reservada', 'Sí', 'Ana'), fila('Liberada', 'No', 'Luis'),
        fila('Ocupada', 'No', 'Eva', { reserva: '2' }), fila('Confirmada', 'Sin datos', 'Pedro', { reserva: '3' })];
    const tabla = {
        rows(opciones) {
            assert.equal(opciones.search, 'applied');
            assert.equal(opciones.order, 'applied');
            assert.equal(opciones.page, undefined);
            return { nodes: () => ({ toArray: () => filas }) };
        },
    };
    const contexto = {
        ...herramientasLogo(mensaje),
        pdfMake: { createPdf(doc) { documento = doc; return { download(nombre) { archivo = nombre; } }; } },
    };
    vm.runInNewContext(vista.slice(inicio, fin), contexto);
    await contexto.generarPdfAsignadas(tabla);

    assert.equal(archivo, 'habitaciones_asignadas.pdf');
    assert.equal(documento.pageOrientation, 'landscape');
    assert.equal(documento.content[0].columns[0].image, 'data:image/png;base64,logo');
    assert.equal(documento.content[0].columns[1].text, 'Hotel Pinar del Río');
    assert.equal(contexto.boton.disabled, false);
    const cuerpo = documento.content[3].table.body;
    assert.equal(cuerpo.length, 4);
    for (const celda of cuerpo[0]) assert.equal(celda.fillColor, '#eeeeee');
    assert.equal(cuerpo[0][11].text, 'Cochera');
    assert.deepEqual(Array.from(cuerpo.slice(1), row => [row[3], row[10], row[11].text]), [
        ['Ana', 'Reservada', 'Sí'], ['Eva', 'Ocupada', 'No'], ['Pedro', 'Confirmada', 'Sin datos'],
    ]);
    assert.equal(mensaje.hidden, true);
});

test('agrupa fechas, habitación y cochera por estadía', async () => {
    let documento;
    const filas = [
        fila('Reservada', 'Sí', 'Ana'),
        fila('Ocupada', 'No', 'Eva', { habitacion: '04', reserva: '2' }),
        fila('Reservada', 'Sí', 'Luis'),
        fila('Confirmada', 'No', 'Pedro', { reserva: '3', checkin: '21-01-2027', checkout: '25-01-2027' }),
        fila('Confirmada', 'No', 'Marta', { reserva: '4' }),
        fila('Reservada', 'Sí', 'María', { checkin: '18-01-2027' }),
        fila('Liberada', 'No', 'Excluida'),
    ];
    const contexto = {
        ...herramientasLogo({}),
        pdfMake: { createPdf(doc) { documento = doc; return { download() {} }; } },
    };
    vm.runInNewContext(vista.slice(inicio, fin), contexto);
    await contexto.generarPdfAsignadas({
        rows: () => ({ nodes: () => ({ toArray: () => filas }) }),
    });

    const cuerpo = documento.content[3].table.body;
    assert.deepEqual(Array.from(cuerpo.slice(1), row => [row[0], row[1], row[2].text, row[3]]), [
        ['17-01-2027', '20-01-2027', '03', 'Ana'],
        ['', '', '', 'Luis'],
        ['17-01-2027', '20-01-2027', '04', 'Eva'],
        ['21-01-2027', '25-01-2027', '03', 'Pedro'],
        ['17-01-2027', '20-01-2027', '03', 'Marta'],
        ['18-01-2027', '20-01-2027', '03', 'María'],
    ]);
    assert.deepEqual(Array.from(cuerpo.slice(1), row => row[11].text), ['Sí', '', 'No', 'No', 'No', 'Sí']);
    assert.deepEqual(Array.from(cuerpo[1].slice(7, 10), celda => celda.text), ['', 'SI', '']);
    assert.equal(cuerpo[1][5].text, 'SI');
    assert.equal(cuerpo[1][11].text, 'Sí');
    for (const columna of [2, 5, 7, 8, 9, 11]) {
        assert.equal(cuerpo[0][columna].alignment, 'center');
        for (const fila of cuerpo.slice(1)) assert.equal(fila[columna].alignment, 'center');
    }
});

test('informa cuando falta la herramienta o no hay filas para el PDF', async () => {
    const mensaje = {};
    const contexto = herramientasLogo(mensaje);
    vm.runInNewContext(vista.slice(inicio, fin), contexto);
    await contexto.generarPdfAsignadas({});
    assert.equal(mensaje.hidden, false);
    assert.match(mensaje.textContent, /herramienta/);

    contexto.pdfMake = { createPdf() { assert.fail('No debe generar un PDF vacío'); } };
    await contexto.generarPdfAsignadas({
        rows: () => ({ nodes: () => ({ toArray: () => [fila('Liberada', 'No', 'Luis')] }) }),
    });
    assert.equal(mensaje.hidden, false);
    assert.match(mensaje.textContent, /No hay asignaciones/);
});

test('filtra por fechas superpuestas y estados seleccionados, incluida Liberada', async () => {
    let documento;
    const mensaje = {};
    const contexto = {
        ...herramientasLogo(mensaje),
        pdfMake: { createPdf(doc) { documento = doc; return { download() {} }; } },
    };
    contexto.campos.asignadasPdfCheckin.value = '2027-01-17';
    contexto.campos.asignadasPdfCheckout.value = '2027-01-20';
    contexto.estados.splice(0, contexto.estados.length, 'Ocupada', 'Liberada');
    const filas = [
        fila('Ocupada', 'No', 'Salida límite', { checkout: '17-01-2027', checkin: '10-01-2027' }),
        fila('Liberada', 'Sí', 'Entrada límite', { checkin: '20-01-2027', checkout: '22-01-2027', reserva: '2' }),
        fila('Ocupada', 'No', 'Antes', { checkin: '10-01-2027', checkout: '16-01-2027', reserva: '3' }),
        fila('Ocupada', 'No', 'Después', { checkin: '21-01-2027', checkout: '22-01-2027', reserva: '4' }),
        fila('Reservada', 'No', 'Estado no seleccionado', { reserva: '5' }),
    ];
    vm.runInNewContext(vista.slice(inicio, fin), contexto);
    await contexto.generarPdfAsignadas({ rows: () => ({ nodes: () => ({ toArray: () => filas }) }) });

    assert.deepEqual(Array.from(documento.content[3].table.body.slice(1), row => row[3]), [
        'Salida límite', 'Entrada límite',
    ]);
    assert.match(documento.content[2].text, /Ocupada, Liberada/);
});

test('valida el rango y exige seleccionar al menos un estado', async () => {
    const mensaje = {};
    const contexto = herramientasLogo(mensaje);
    vm.runInNewContext(vista.slice(inicio, fin), contexto);
    contexto.campos.asignadasPdfCheckin.value = '2028-01-01';
    await contexto.generarPdfAsignadas({});
    assert.match(mensaje.textContent, /rango de fechas válido/);

    contexto.campos.asignadasPdfCheckin.value = '2027-01-01';
    contexto.estados.length = 0;
    await contexto.generarPdfAsignadas({});
    assert.match(mensaje.textContent, /al menos un estado/);
});

test('informa si falla la carga del logo y vuelve a habilitar el botón', async () => {
    const mensaje = {};
    const contexto = {
        ...herramientasLogo(mensaje),
        fetch: async () => ({ ok: false, status: 404 }),
        console: { error() {} },
        pdfMake: { createPdf() { assert.fail('No debe generar un PDF sin el logo'); } },
    };
    vm.runInNewContext(vista.slice(inicio, fin), contexto);
    await contexto.generarPdfAsignadas({
        rows: () => ({ nodes: () => ({ toArray: () => [fila('Reservada', 'Sí', 'Ana')] }) }),
    });
    assert.equal(mensaje.hidden, false);
    assert.match(mensaje.textContent, /logo/);
    assert.equal(contexto.boton.disabled, false);
});
