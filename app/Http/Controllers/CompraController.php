<?php

namespace App\Http\Controllers;

use App\Models\Articulo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CompraController extends Controller
{
    public function index()
    {
        $compras = DB::table('compras')
            ->leftJoin('proveedores', 'compras.proveedor_id', '=', 'proveedores.id')
            ->orderByDesc('compras.fechaCpra')
            ->orderByDesc('compras.id')
            ->get([
                'compras.id',
                'compras.fechaCpra',
                'proveedores.nombre as proveedor_nombre',
                'proveedores.razonSocial as proveedor_razon_social',
                'compras.tipoCpbte',
                'compras.prefijo',
                'compras.subfijo',
                'compras.total',
                'compras.estado',
                'compras.dias',
                'compras.updated_at',
            ]);

        return view('admin.proveedores.listarcpras', compact('compras'));
    }

    public function show(int $id)
    {
        $compra = DB::table('compras')
            ->leftJoin('proveedores', 'compras.proveedor_id', '=', 'proveedores.id')
            ->where('compras.id', $id)
            ->select('compras.*', 'proveedores.nombre as proveedor_nombre', 'proveedores.razonSocial as proveedor_razon_social')
            ->first();

        abort_if(! $compra, 404);

        $detalles = DB::table('detallecpras')
            ->leftJoin('articulos', 'detallecpras.articulo_id', '=', 'articulos.id')
            ->where('detallecpras.compra_id', (string) $compra->id)
            ->orderBy('detallecpras.id')
            ->get(['detallecpras.*', 'articulos.nombre as articulo_nombre']);

        return view('admin.proveedores.detallecompra', compact('compra', 'detalles'));
    }

    public function marcarPagada(Request $request, int $id)
    {
        $request->merge(['compra_id' => $id]);
        $datos = $request->validate([
            'datos_pago' => ['required', 'string', 'max:255'],
        ], [
            'datos_pago.required' => 'Ingrese los datos del pago.',
            'datos_pago.string' => 'Los datos del pago deben ser texto.',
            'datos_pago.max' => 'Los datos del pago no pueden superar 255 caracteres.',
        ]);

        $actualizada = DB::transaction(function () use ($id, $datos) {
            $compra = DB::table('compras')->where('id', $id)->lockForUpdate()->first();
            abort_if(! $compra, 404);

            if ($compra->estado !== 'Pendiente') {
                return false;
            }

            DB::table('compras')->where('id', $id)->update([
                'estado' => 'Pagada',
                'observacion' => ($compra->observacion !== null && $compra->observacion !== ''
                    ? $compra->observacion."\n" : '').'Pago: '.$datos['datos_pago'],
                'updated_at' => now(),
            ]);

            return true;
        });

        return redirect()->route('compras.index')->with(
            $actualizada ? 'success' : 'error',
            $actualizada ? 'Compra marcada como pagada.' : 'Solo se pueden pagar compras pendientes.'
        );
    }

    public function store(Request $request)
    {
        $datos = $request->validate([
            'proveedor_id' => ['required', 'integer', Rule::exists('proveedores', 'id')->where('activo', true)],
            'fechaCompra' => 'required|date_format:Y-m-d',
            'tipoCpbte' => 'required|in:Factura A,Factura B,Factura C,Recibo',
            'prefijo' => ['required', 'numeric', 'min:0', 'max:2147483647', 'regex:/\A\d{1,10}\z/'],
            'subfijo' => ['required', 'numeric', 'min:0', 'max:2147483647', 'regex:/\A\d{1,10}\z/'],
            'dias' => 'exclude_if:estado,Contado|required|integer|min:0|max:2147483647',
            'estado' => 'required|in:Pendiente,Contado',
            'observacion' => 'nullable|string|max:255',
            'detalles_json' => 'required|json',
        ]);

        $detalles = json_decode($datos['detalles_json'], true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($detalles) || !array_is_list($detalles)) {
            throw ValidationException::withMessages(['detalles_json' => 'La lista de artículos no es válida.']);
        }

        $detalles = Validator::make(['detalles' => $detalles], [
            'detalles' => 'required|array|min:1',
            'detalles.*' => 'required|array:articulo_id,precio,cantidad,subtotal,vence',
            'detalles.*.articulo_id' => 'required|integer|exists:articulos,id',
            'detalles.*.precio' => ['required', 'numeric', 'max:99999999.99', 'regex:/\A\d{1,10}(?:\.\d{1,2})?\z/'],
            'detalles.*.cantidad' => ['required', 'numeric', 'gt:0', 'max:999999999.999', 'regex:/\A\d{1,9}(?:\.\d{1,3})?\z/'],
            'detalles.*.subtotal' => ['sometimes', 'required', 'numeric', 'regex:/\A\d{1,13}(?:\.\d{1,2})?\z/'],
            'detalles.*.vence' => 'nullable|date_format:Y-m-d',
        ], [
            'detalles.*.precio.max' => 'El precio unitario no puede superar 99.999.999,99.',
            'detalles.*.subtotal.required' => 'Ingrese un subtotal válido.',
            'detalles.*.subtotal.numeric' => 'Ingrese un subtotal válido.',
            'detalles.*.subtotal.regex' => 'El subtotal debe ser positivo o cero, con hasta dos decimales y no superar 9.999.999.999.999,99.',
        ])->validate()['detalles'];

        $total = 0;
        foreach ($detalles as &$detalle) {
            [$entero, $decimal] = array_pad(explode('.', (string) $detalle['precio'], 2), 2, '');
            $centavos = (int) $entero * 100 + (int) str_pad($decimal, 2, '0');
            $cantidadMil = $this->aMilesimas($detalle['cantidad']);
            if ($centavos > intdiv(999999999999999 * 1000 + 500, $cantidadMil)) {
                throw ValidationException::withMessages(['detalles_json' => 'El total de la compra supera el máximo permitido.']);
            }
            $calculado = intdiv($centavos * $cantidadMil + 500, 1000);
            $subtotal = $calculado;
            if (array_key_exists('subtotal', $detalle)) {
                [$entero, $decimal] = array_pad(explode('.', (string) $detalle['subtotal'], 2), 2, '');
                $subtotal = (int) $entero * 100 + (int) str_pad($decimal, 2, '0');
                if (abs($subtotal - $calculado) > 100) {
                    throw ValidationException::withMessages(['detalles_json' => 'El subtotal no puede diferir en más de $1 del precio por la cantidad.']);
                }
            }
            if ($subtotal > 999999999999999 - $total) {
                throw ValidationException::withMessages(['detalles_json' => 'El total de la compra supera el máximo permitido.']);
            }
            $total += $subtotal;
            $detalle['subtotal_calculado'] = $this->formatearCentavos($subtotal);
        }
        unset($detalle);

        DB::transaction(function () use ($request, $datos, $detalles, $total) {
            $articulos = array_unique(array_column($detalles, 'articulo_id'));
            sort($articulos, SORT_NUMERIC);
            foreach ($articulos as $id) {
                Articulo::whereKey($id)->lockForUpdate()->firstOrFail();
            }

            $compraId = DB::table('compras')->insertGetId([
                'proveedor_id' => $datos['proveedor_id'],
                'fechaCpra' => $datos['fechaCompra'],
                'tipoCpbte' => $datos['tipoCpbte'],
                'prefijo' => $datos['prefijo'],
                'subfijo' => $datos['subfijo'],
                'dias' => $datos['estado'] === 'Contado' ? 0 : $datos['dias'],
                'total' => $this->formatearCentavos($total),
                'observacion' => $datos['observacion'] ?? null,
                'estado' => $datos['estado'],
                'usuario_id' => $request->user()->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($detalles as $detalle) {
                $stock = DB::table('stocks')->where('articulo_id', $detalle['articulo_id'])
                    ->where('punto', 'Deposito')->orderBy('id')->lockForUpdate()->first();
                if ($stock) {
                    $cantidadStock = (string) $stock->cantidad;
                    $signo = str_starts_with($cantidadStock, '-') ? -1 : 1;
                    [$entero, $decimal] = array_pad(explode('.', ltrim($cantidadStock, '-'), 2), 2, '');
                    $actual = $signo * ((int) $entero * 1000 + (int) str_pad($decimal, 3, '0'));
                    $nuevaCantidad = $actual + $this->aMilesimas($detalle['cantidad']);
                    if ($nuevaCantidad > 999999999999 || $nuevaCantidad < -999999999999) {
                        throw ValidationException::withMessages(['detalles_json' => 'La cantidad supera el máximo de stock permitido.']);
                    }
                    $cantidadAbsoluta = abs($nuevaCantidad);
                    DB::table('stocks')->where('id', $stock->id)->update([
                        'cantidad' => ($nuevaCantidad < 0 ? '-' : '').intdiv($cantidadAbsoluta, 1000).'.'.str_pad((string) ($cantidadAbsoluta % 1000), 3, '0', STR_PAD_LEFT),
                        'precioCto' => $detalle['precio'],
                        'updated_at' => now(),
                    ]);
                } else {
                    $primerStock = DB::table('stocks')->where('articulo_id', $detalle['articulo_id'])
                        ->orderBy('id')->first(['precioVta']);
                    DB::table('stocks')->insert([
                        'articulo_id' => $detalle['articulo_id'],
                        'punto' => 'Deposito',
                        'cantidad' => $detalle['cantidad'],
                        'precioCto' => $detalle['precio'],
                        'precioVta' => $primerStock ? $primerStock->precioVta : 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                DB::table('detallecpras')->insert([
                    'compra_id' => $compraId,
                    'articulo_id' => $detalle['articulo_id'],
                    'cantidad' => $detalle['cantidad'],
                    'precio' => $detalle['precio'],
                    'subtotal' => $detalle['subtotal_calculado'],
                    'vence' => ($detalle['vence'] ?? null) ?: null,
                    'punto' => 'Deposito',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('movimientos')->insert([
                    'articulo_id' => $detalle['articulo_id'],
                    'user_id' => $request->user()->id,
                    'tipo' => 'Compra',
                    'cantidad' => $detalle['cantidad'],
                    'precio' => $detalle['precio'],
                    'fecha' => now()->toDateString(),
                ]);
            }
        });

        return redirect()->route('compras.create')
            ->with('mensaje', 'Compra guardada correctamente.')
            ->with('icono', 'success');
    }

    private function formatearCentavos(int $centavos): string
    {
        return intdiv($centavos, 100).'.'.str_pad((string) ($centavos % 100), 2, '0', STR_PAD_LEFT);
    }

    private function aMilesimas(string|int|float $cantidad): int
    {
        [$entero, $decimal] = array_pad(explode('.', (string) $cantidad, 2), 2, '');

        return (int) $entero * 1000 + (int) str_pad($decimal, 3, '0');
    }
}
