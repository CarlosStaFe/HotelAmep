import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const vista = readFileSync(new URL('../../resources/views/admin/proveedores/listarcpras.blade.php', import.meta.url), 'utf8');
const inicio = vista.indexOf('        async function generarPdfCompras(tabla)');
const fin = vista.indexOf('        $(function()', inicio);
assert.ok(inicio !== -1 && fin !== -1);

function fila(fecha, estado, nombre, atraso = '0') {
    return {
        dataset: { fecha, estado },
        cells: [fecha, nombre, 'Proveedor SA', 'Factura A', '1', '23', '123.45',
            estado, '30', atraso, '-', 'Acciones'].map(textContent => ({ textContent })),
    };
}

function preparar(filas) {
    const campos = {
        comprasFechaDesde: { value: '2026-12-01' },
        comprasFechaHasta: { value: '2026-12-31' },
        comprasEstadoPdf: { value: 'Todas' },
        comprasPdfMensaje: {},
        generarComprasPdf: { dataset: { logoUrl: '/logo.png' } },
    };
    let documento;
    let archivo;
    const contexto = {
        document: { getElementById: id => campos[id] },
        fetch: async url => {
            assert.equal(url, '/logo.png');
            return { ok: true, blob: async () => 'imagen' };
        },
        FileReader: class {
            readAsDataURL() { this.result = 'data:image/png;base64,logo'; this.onload(); }
        },
        pdfMake: { createPdf(doc) { documento = doc; return { download(nombre) { archivo = nombre; } }; } },
    };
    const tabla = {
        rows(opciones) {
            assert.equal(opciones.search, 'none');
            assert.equal(opciones.order, 'applied');
            assert.equal(opciones.page, undefined);
            return { nodes: () => ({ toArray: () => filas }) };
        },
    };
    vm.runInNewContext(vista.slice(inicio, fin), contexto);
    return { campos, contexto, tabla, resultado: () => ({ documento, archivo }) };
}

test('el PDF incluye todas las páginas y filtra fechas inclusivas y estados', async () => {
    const prueba = preparar([
        fila('2026-11-30', 'Pendiente', 'Anterior'),
        fila('2026-12-01', 'Pendiente', 'Inicio', '5'),
        fila('2026-12-15', 'Contado', 'Contado', '-1'),
        fila('2026-12-31', 'Pagada', 'Final'),
        fila('2027-01-01', 'Pendiente', 'Posterior'),
    ]);

    for (const [estado, nombres] of [
        ['Todas', ['Inicio', 'Contado', 'Final']],
        ['Pendiente', ['Inicio']],
        ['Contado', ['Contado']],
        ['Pagada', ['Final']],
    ]) {
        prueba.campos.comprasEstadoPdf.value = estado;
        await prueba.contexto.generarPdfCompras(prueba.tabla);
        const { documento, archivo } = prueba.resultado();
        assert.equal(archivo, 'compras_2026-12-01_2026-12-31.pdf');
        assert.equal(documento.content[0].columns[1].text, 'Hotel Pinar del Río');
        assert.match(documento.content[2].text, new RegExp(`Estado: ${estado}`));
        const cuerpo = documento.content[3].table.body;
        assert.deepEqual(Array.from(cuerpo.slice(1), renglon => renglon[1]), nombres);
        assert.equal(cuerpo[1].length, 11);
        for (const celda of cuerpo[0]) assert.equal(celda.fillColor, '#eeeeee');
        for (const columna of [4, 5, 6]) {
            assert.equal(cuerpo[0][columna].alignment, 'right');
            for (const renglon of cuerpo.slice(1)) assert.equal(renglon[columna].alignment, 'right');
        }
        assert.deepEqual(Array.from(cuerpo[1].slice(4, 7), celda => celda.text), ['1', '23', '123.45']);
        assert.equal(cuerpo[0][8].alignment, 'center');
        for (const renglon of cuerpo.slice(1)) {
            assert.equal(renglon[8].alignment, 'center');
            assert.equal(renglon[8].text, '30');
        }
        assert.equal(cuerpo[0][9].alignment, 'center');
        for (const renglon of cuerpo.slice(1)) {
            assert.equal(renglon[9].alignment, 'center');
            assert.equal(renglon[9].text, renglon[1] === 'Inicio' ? '5' : '');
        }
        assert.equal(prueba.campos.generarComprasPdf.disabled, false);
    }
});

test('informa rango inválido, estado inválido y ausencia de compras', async () => {
    const prueba = preparar([fila('2026-12-01', 'Pendiente', 'Proveedor')]);
    prueba.campos.comprasFechaDesde.value = '2027-01-01';
    await prueba.contexto.generarPdfCompras(prueba.tabla);
    assert.match(prueba.campos.comprasPdfMensaje.textContent, /rango de fechas válido/);

    prueba.campos.comprasFechaDesde.value = '2026-12-01';
    prueba.campos.comprasEstadoPdf.value = 'Inexistente';
    await prueba.contexto.generarPdfCompras(prueba.tabla);
    assert.match(prueba.campos.comprasPdfMensaje.textContent, /estado válido/);

    prueba.campos.comprasEstadoPdf.value = 'Pagada';
    await prueba.contexto.generarPdfCompras(prueba.tabla);
    assert.match(prueba.campos.comprasPdfMensaje.textContent, /No hay compras/);
    assert.equal(prueba.resultado().documento, undefined);
});

test('informa errores de la herramienta y del logo', async () => {
    const prueba = preparar([fila('2026-12-01', 'Pendiente', 'Proveedor')]);
    delete prueba.contexto.pdfMake;
    await prueba.contexto.generarPdfCompras(prueba.tabla);
    assert.match(prueba.campos.comprasPdfMensaje.textContent, /herramienta/);

    prueba.contexto.pdfMake = { createPdf() { assert.fail('No debe generar un PDF sin logo'); } };
    prueba.contexto.fetch = async () => ({ ok: false, status: 404 });
    prueba.contexto.console = { error() {} };
    await prueba.contexto.generarPdfCompras(prueba.tabla);
    assert.match(prueba.campos.comprasPdfMensaje.textContent, /logo/);
    assert.equal(prueba.campos.generarComprasPdf.disabled, false);
});
