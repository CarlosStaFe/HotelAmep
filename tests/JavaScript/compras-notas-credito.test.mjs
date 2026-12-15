import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const vista = readFileSync(new URL('../../resources/views/admin/proveedores/compras.blade.php', import.meta.url), 'utf8');

function scriptCon(texto) {
    const posicion = vista.indexOf(texto);
    const inicio = vista.lastIndexOf("        document.addEventListener('DOMContentLoaded'", posicion);
    const fin = vista.indexOf('    </script>', posicion);
    assert.ok(posicion !== -1 && inicio !== -1 && fin !== -1);
    return vista.slice(inicio, fin);
}

function entorno(tipo = 'Factura B', detalles = []) {
    function elemento(value = '') {
        return {
            value, textContent: '', children: [], handlers: {}, disabled: false,
            validity: { valid: true, badInput: false },
            get valueAsNumber() { return Number(this.value); },
            addEventListener(evento, handler) { (this.handlers[evento] ??= []).push(handler); },
            disparar(evento) { for (const handler of this.handlers[evento] ?? []) handler(); },
            appendChild(child) { this.children.push(child); },
            replaceChildren(...children) { this.children = children; },
            checkValidity() { return true; },
            reportValidity() {},
        };
    }

    const campos = {};
    for (const id of [
        'formCompra', 'rubro_id', 'subrubro_id', 'articulo_id', 'precio', 'cantidad', 'subtotal',
        'fechaVto', 'detalleMensaje', 'tablaDetalles', 'totalCompra', 'subtotalMensaje',
        'cargarArticulo', 'guardarCompra', 'proveedor_id', 'fechaCompra', 'prefijo', 'subfijo', 'compraDuplicada',
    ]) campos[id] = elemento();
    campos.tipoCpbte = elemento(tipo);
    campos.detalles_json = elemento(JSON.stringify(detalles));
    const document = {
        getElementById(id) { return campos[id]; },
        createElement() { return elemento(); },
        addEventListener(evento, handler) { if (evento === 'DOMContentLoaded') handler(); },
    };
    const contexto = { document };
    vm.runInNewContext(scriptCon('function calcularSubtotal()'), contexto);
    vm.runInNewContext(scriptCon('function subtotalDetalle(item)')
        .replace("@json(route('compras.verificar-duplicado'))", '"/verificar"')
        .replace('@json($compra->id ?? null)', 'null')
        .replace('@json($articulos)', JSON.stringify([{ id: 111, nombre: 'Agua' }])), contexto);
    return campos;
}

test('notas de crédito muestran subtotal y total negativos y conservan magnitudes positivas para enviar', () => {
    for (const tipo of ['Nota Credito B', 'Nota Credito C']) {
        const campos = entorno(tipo);
        campos.rubro_id.value = '1';
        campos.subrubro_id.value = '11';
        campos.articulo_id.value = '111';
        campos.precio.value = '2.50';
        campos.cantidad.value = '2';
        campos.cantidad.disparar('input');
        assert.equal(campos.subtotal.value, '-5.00');
        assert.equal(campos.subtotal.max, '0');
        campos.subtotal.value = '-4.90';
        campos.cargarArticulo.disparar('click');
        assert.equal(campos.tablaDetalles.children[0].children[4].textContent, '-4.90');
        assert.equal(campos.totalCompra.textContent, '-4.90');
        assert.equal(JSON.parse(campos.detalles_json.value)[0].subtotal, '4.90');
    }
});

test('al cambiar el comprobante se actualizan los importes sin perder ajustes', () => {
    const campos = entorno('Factura B', [{ articulo_id: '111', precio: '2.50', cantidad: '2', subtotal: '4.90' }]);
    campos.subtotal.value = '3.50';
    campos.tipoCpbte.value = 'Nota Credito C';
    campos.tipoCpbte.disparar('change');
    assert.equal(campos.subtotal.value, '-3.50');
    assert.equal(campos.totalCompra.textContent, '-4.90');
    campos.tipoCpbte.value = 'Factura B';
    campos.tipoCpbte.disparar('change');
    assert.equal(campos.subtotal.value, '3.50');
    assert.equal(campos.totalCompra.textContent, '4.90');
});
