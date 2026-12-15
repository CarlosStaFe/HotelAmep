<?php

namespace App\Http\Controllers;

use App\Models\Articulo;
use App\Models\Proveedor;
use App\Models\Rubro;
use App\Models\Subrubro;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CompraController extends Controller
{
    private const TIPOS_COMPROBANTE = [
        'Factura A',
        'Factura B',
        'Factura C',
        'Nota Credito B',
        'Nota Credito C',
        'Comprobante X',
        'Recibo',
    ];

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

    public function edit(int $id)
    {
        $compra = DB::table('compras')->where('id', $id)->first();
        abort_if(! $compra, 404);

        $detallesIniciales = DB::table('detallecpras')
            ->where('compra_id', (string) $id)
            ->orderBy('id')
            ->get()
            ->map(fn ($detalle) => [
                'articulo_id' => (string) $detalle->articulo_id,
                'precio' => (string) $detalle->precio,
                'cantidad' => ltrim((string) $detalle->cantidad, '-'),
                'subtotal' => ltrim((string) $detalle->subtotal, '-'),
                'vence' => $detalle->vence,
            ])
            ->all();
        $proveedores = Proveedor::where(function ($query) use ($compra) {
            $query->where('activo', true)->orWhere('id', $compra->proveedor_id);
        })->orderBy('nombre')->orderBy('id')->get(['id', 'nombre', 'cuit', 'dias']);
        $rubros = Rubro::orderBy('nombre')->orderBy('id')->get(['id', 'nombre']);
        $subrubros = Subrubro::orderBy('nombre')->orderBy('id')->get(['id', 'rubro_id', 'nombre']);
        $articulos = Articulo::orderBy('nombre')->orderBy('id')->get(['id', 'subrubro_id', 'nombre']);

        return view('admin.proveedores.compras', compact(
            'compra',
            'detallesIniciales',
            'proveedores',
            'rubros',
            'subrubros',
            'articulos'
        ));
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

    public function verificarDuplicado(Request $request)
    {
        $datos = $request->validate([
            'proveedor_id' => ['required', 'integer', Rule::exists('proveedores', 'id')],
            'fechaCompra' => ['required', 'date_format:Y-m-d'],
            'prefijo' => ['required', 'numeric', 'min:0', 'max:2147483647', 'regex:/\A\d{1,10}\z/'],
            'subfijo' => ['required', 'numeric', 'min:0', 'max:2147483647', 'regex:/\A\d{1,10}\z/'],
            'compra_id' => ['nullable', 'integer', 'exists:compras,id'],
        ]);

        return response()->json([
            'existe' => $this->existeCompra(
                $datos['proveedor_id'],
                $datos['fechaCompra'],
                $datos['prefijo'],
                $datos['subfijo'],
                isset($datos['compra_id']) ? (int) $datos['compra_id'] : null
            ),
        ]);
    }

    public function store(Request $request)
    {
        [$datos, $detalles, $total] = $this->validarCompra($request);

        DB::transaction(function () use ($request, $datos, $detalles, $total) {
            if ($this->existeCompra(
                $datos['proveedor_id'],
                $datos['fechaCompra'],
                $datos['prefijo'],
                $datos['subfijo']
            )) {
                throw ValidationException::withMessages([
                    'subfijo' => 'Ya existe una compra con este proveedor, fecha, prefijo y subfijo.',
                ]);
            }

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

    public function update(Request $request, int $id)
    {
        DB::transaction(function () use ($request, $id) {
            $compra = DB::table('compras')->where('id', $id)->lockForUpdate()->first();
            abort_if(! $compra, 404);

            [$datos, $detalles, $total] = $this->validarCompra($request, $compra);
            if ($this->existeCompra(
                $datos['proveedor_id'],
                $datos['fechaCompra'],
                $datos['prefijo'],
                $datos['subfijo'],
                $id
            )) {
                throw ValidationException::withMessages([
                    'subfijo' => 'Ya existe una compra con este proveedor, fecha, prefijo y subfijo.',
                ]);
            }

            $detallesAnteriores = DB::table('detallecpras')
                ->where('compra_id', (string) $id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $this->ajustarStockPorEdicion($id, $request->user()->id, $detallesAnteriores, $detalles);

            DB::table('compras')->where('id', $id)->update([
                'proveedor_id' => $datos['proveedor_id'],
                'fechaCpra' => $datos['fechaCompra'],
                'tipoCpbte' => $datos['tipoCpbte'],
                'prefijo' => $datos['prefijo'],
                'subfijo' => $datos['subfijo'],
                'dias' => $datos['estado'] === 'Contado' ? 0 : $datos['dias'],
                'total' => $this->formatearCentavos($total),
                'observacion' => $datos['observacion'] ?? null,
                'estado' => $datos['estado'],
                'updated_at' => now(),
            ]);

            DB::table('detallecpras')->where('compra_id', (string) $id)->delete();
            foreach ($detalles as $detalle) {
                DB::table('detallecpras')->insert([
                    'compra_id' => $id,
                    'articulo_id' => $detalle['articulo_id'],
                    'cantidad' => $detalle['cantidad'],
                    'precio' => $detalle['precio'],
                    'subtotal' => $detalle['subtotal_calculado'],
                    'vence' => ($detalle['vence'] ?? null) ?: null,
                    'punto' => 'Deposito',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        return redirect()->route('compras.index')->with('success', 'Compra actualizada correctamente.');
    }

    private function validarCompra(Request $request, ?object $compra = null): array
    {
        $proveedorRule = $compra
            ? Rule::exists('proveedores', 'id')->where(function ($query) use ($compra) {
                $query->where('activo', true)->orWhere('id', $compra->proveedor_id);
            })
            : Rule::exists('proveedores', 'id')->where('activo', true);
        $estadoRule = $compra && $compra->estado === 'Pagada'
            ? Rule::in(['Pagada'])
            : Rule::in(['Pendiente', 'Contado']);

        $datos = $request->validate([
            'proveedor_id' => ['required', 'integer', $proveedorRule],
            'fechaCompra' => 'required|date_format:Y-m-d',
            'tipoCpbte' => ['required', Rule::in(self::TIPOS_COMPROBANTE)],
            'prefijo' => ['required', 'numeric', 'min:0', 'max:2147483647', 'regex:/\A\d{1,10}\z/'],
            'subfijo' => ['required', 'numeric', 'min:0', 'max:2147483647', 'regex:/\A\d{1,10}\z/'],
            'dias' => 'exclude_if:estado,Contado|required|integer|min:0|max:2147483647',
            'estado' => ['required', $estadoRule],
            'observacion' => ['nullable', 'string', 'max:'.($compra ? 1024 : 255)],
            'detalles_json' => 'required|json',
        ]);

        $detalles = json_decode($datos['detalles_json'], true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($detalles) || ! array_is_list($detalles)) {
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
        $notaCredito = in_array($datos['tipoCpbte'], ['Nota Credito B', 'Nota Credito C'], true);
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
            $detalle['subtotal_calculado'] = $this->formatearCentavos($notaCredito ? -$subtotal : $subtotal);
            if ($notaCredito) {
                $detalle['cantidad'] = $this->formatearMilesimas(-$cantidadMil);
            }
        }
        unset($detalle);

        return [$datos, $detalles, $notaCredito ? -$total : $total];
    }

    private function ajustarStockPorEdicion(int $compraId, int $usuarioId, $anteriores, array $nuevos): void
    {
        $deltas = [];
        $preciosAnteriores = [];
        $preciosNuevos = [];
        foreach ($anteriores as $detalle) {
            $articuloId = (int) $detalle->articulo_id;
            $deltas[$articuloId] = ($deltas[$articuloId] ?? 0) - $this->aMilesimas($detalle->cantidad);
            $preciosAnteriores[$articuloId] = $detalle->precio;
        }
        foreach ($nuevos as $detalle) {
            $articuloId = (int) $detalle['articulo_id'];
            $deltas[$articuloId] = ($deltas[$articuloId] ?? 0) + $this->aMilesimas($detalle['cantidad']);
            $preciosNuevos[$articuloId] = $detalle['precio'];
        }

        $articulos = array_unique(array_merge(array_keys($deltas), array_keys($preciosNuevos)));
        sort($articulos, SORT_NUMERIC);
        foreach ($articulos as $articuloId) {
            Articulo::whereKey($articuloId)->lockForUpdate()->firstOrFail();
        }

        foreach ($articulos as $articuloId) {
            $delta = $deltas[$articuloId] ?? 0;
            $stock = DB::table('stocks')->where('articulo_id', $articuloId)
                ->where('punto', 'Deposito')->orderBy('id')->lockForUpdate()->first();
            if ($stock) {
                $nuevaCantidad = $this->aMilesimas($stock->cantidad) + $delta;
                if ($nuevaCantidad > 999999999999 || $nuevaCantidad < -999999999999) {
                    throw ValidationException::withMessages(['detalles_json' => 'La cantidad supera el máximo de stock permitido.']);
                }
                $actualizar = [
                    'cantidad' => $this->formatearMilesimas($nuevaCantidad),
                    'updated_at' => now(),
                ];
                if (isset($preciosNuevos[$articuloId])) {
                    $actualizar['precioCto'] = $preciosNuevos[$articuloId];
                }
                DB::table('stocks')->where('id', $stock->id)->update($actualizar);
            } elseif ($delta !== 0) {
                if ($delta > 999999999999 || $delta < -999999999999) {
                    throw ValidationException::withMessages(['detalles_json' => 'La cantidad supera el máximo de stock permitido.']);
                }
                $primerStock = DB::table('stocks')->where('articulo_id', $articuloId)
                    ->orderBy('id')->first(['precioVta']);
                DB::table('stocks')->insert([
                    'articulo_id' => $articuloId,
                    'punto' => 'Deposito',
                    'cantidad' => $this->formatearMilesimas($delta),
                    'precioCto' => $preciosNuevos[$articuloId] ?? $preciosAnteriores[$articuloId] ?? 0,
                    'precioVta' => $primerStock ? $primerStock->precioVta : 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if ($delta !== 0) {
                $this->registrarMovimientoEdicion(
                    $articuloId,
                    $usuarioId,
                    $compraId,
                    $delta,
                    $preciosNuevos[$articuloId] ?? $preciosAnteriores[$articuloId] ?? 0
                );
            }
        }
    }

    private function registrarMovimientoEdicion(int $articuloId, int $usuarioId, int $compraId, int $cantidad, string|int|float $precio): void
    {
        $maximoMovimiento = 999999999999;
        while ($cantidad !== 0) {
            $parte = min(abs($cantidad), $maximoMovimiento) * ($cantidad < 0 ? -1 : 1);
            DB::table('movimientos')->insert([
                'articulo_id' => $articuloId,
                'user_id' => $usuarioId,
                'tipo' => 'Compra',
                'cantidad' => $this->formatearMilesimas($parte),
                'precio' => $precio,
                'observacion' => 'Ajuste por edicion de compra #'.$compraId,
                'fecha' => now()->toDateString(),
            ]);
            $cantidad -= $parte;
        }
    }

    private function existeCompra(
        int|string $proveedorId,
        string $fecha,
        int|string $prefijo,
        int|string $subfijo,
        ?int $exceptoCompraId = null
    ): bool
    {
        $consulta = DB::table('compras')
            ->where('proveedor_id', $proveedorId)
            ->where('fechaCpra', $fecha)
            ->where('prefijo', $prefijo)
            ->where('subfijo', $subfijo);
        if ($exceptoCompraId !== null) {
            $consulta->where('id', '!=', $exceptoCompraId);
        }

        return $consulta->exists();
    }

    private function formatearCentavos(int $centavos): string
    {
        $absoluto = abs($centavos);

        return ($centavos < 0 ? '-' : '').intdiv($absoluto, 100).'.'.str_pad((string) ($absoluto % 100), 2, '0', STR_PAD_LEFT);
    }

    private function aMilesimas(string|int|float $cantidad): int
    {
        $cantidad = (string) $cantidad;
        $signo = str_starts_with($cantidad, '-') ? -1 : 1;
        [$entero, $decimal] = array_pad(explode('.', ltrim($cantidad, '-'), 2), 2, '');

        return $signo * ((int) $entero * 1000 + (int) str_pad($decimal, 3, '0'));
    }

    private function formatearMilesimas(int $cantidad): string
    {
        $absoluta = abs($cantidad);

        return ($cantidad < 0 ? '-' : '').intdiv($absoluta, 1000).'.'.str_pad((string) ($absoluta % 1000), 3, '0', STR_PAD_LEFT);
    }
}
