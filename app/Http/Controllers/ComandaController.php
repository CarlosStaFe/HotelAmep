<?php

namespace App\Http\Controllers;

use App\Mail\ComandaMail;
use App\Models\Articulo;
use App\Models\Asignada;
use App\Models\Comanda;
use App\Models\Habitacion;
use App\Models\Pasajero;
use App\Models\Reserva;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\ExceptionInterface as MailException;

class ComandaController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $filtros = $request->validate([
            'estado' => ['nullable', Rule::in(['Abierta', 'Cerrada', 'Todas'])],
            'fecha_desde' => ['nullable', 'date_format:Y-m-d'],
            'fecha_hasta' => array_merge(
                ['nullable', 'date_format:Y-m-d'],
                $request->filled('fecha_desde') ? ['after_or_equal:fecha_desde'] : []
            ),
        ]);
        $estado = $filtros['estado'] ?? 'Abierta';
        $fechaDesde = $filtros['fecha_desde'] ?? null;
        $fechaHasta = $filtros['fecha_hasta'] ?? null;

        $consulta = DB::table('comandas')
            ->leftJoin('articulos', 'comandas.articulo_id', '=', 'articulos.id')
            ->leftJoin('pasajeros', 'comandas.pasajero_id', '=', 'pasajeros.id')
            ->leftJoin('users', 'comandas.user_id', '=', 'users.id')
            ->select('comandas.*', 'articulos.nombre as articulo', 'pasajeros.apelyNombre as pasajero', 'users.name as usuario')
            ->orderByDesc('comandas.fecha')
            ->orderByDesc('comandas.id');
        $comandasAbiertas = (clone $consulta)->where('comandas.estado', 'Abierta')->get();
        $listado = clone $consulta;
        if ($estado !== 'Todas') {
            $listado->where('comandas.estado', $estado);
        }
        if ($fechaDesde) {
            $listado->where('comandas.fecha', '>=', $fechaDesde.' 00:00:00');
        }
        if ($fechaHasta) {
            $listado->where('comandas.fecha', '<=', $fechaHasta.' 23:59:59');
        }
        $comandas = $estado === 'Abierta' && ! $fechaDesde && ! $fechaHasta
            ? $comandasAbiertas
            : $listado->get();
        $habitacionesAbiertas = $comandasAbiertas->pluck('habitacion')
            ->unique()->sort(SORT_NATURAL)->values();

        return view('admin.comandas.index', compact('habitacionesAbiertas', 'comandas', 'comandasAbiertas', 'estado', 'fechaDesde', 'fechaHasta'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function comanda()
    {
        return view('admin.comandas.comanda');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'habitacion' => 'required|integer|exists:habitaciones,id',
            'punto' => 'required|in:Comedor,Bar,Recepcion',
            'detalles' => 'required|array|min:1',
            'detalles.*' => 'required|array:articulo_id,pasajero_id,cantidad,precio,moza,devolucion',
            'detalles.*.articulo_id' => 'required|integer|exists:articulos,id',
            'detalles.*.pasajero_id' => 'required|integer|exists:pasajeros,id',
            'detalles.*.cantidad' => ['required', 'numeric', 'gt:0', 'regex:/\A\d{1,9}(?:\.\d{1,3})?\z/'],
            'detalles.*.precio' => ['required', 'numeric', 'regex:/\A\d{1,10}(?:\.\d{1,2})?\z/'],
            'detalles.*.moza' => ['required', 'numeric', 'gt:0', 'max:9007199254740991', 'regex:/\A\d{1,16}\z/'],
            'detalles.*.devolucion' => 'sometimes|boolean',
        ]);

        if (!array_is_list($datos['detalles'])) {
            throw ValidationException::withMessages(['detalles' => 'La lista de consumos no es válida.']);
        }

        $punto = $datos['punto'] === 'Recepcion' ? 'Recepción' : $datos['punto'];
        $fecha = now();
        $mensajes = DB::transaction(function () use ($request, $datos, $punto, $fecha) {
            $habitacion = Habitacion::whereKey($datos['habitacion'])->lockForUpdate()->firstOrFail();
            if (!Reserva::where('habitacion_id', $habitacion->id)->where('estado', 'Ocupada')->exists()) {
                throw ValidationException::withMessages(['habitacion' => 'La habitación ya no tiene una reserva ocupada.']);
            }

            $pasajeroIds = array_unique(array_column($datos['detalles'], 'pasajero_id'));
            $asignaciones = Asignada::where('habitacion_id', $habitacion->id)->where('estado', 'Ocupada')
                ->whereIn('pasajero_id', $pasajeroIds)->get(['pasajero_id', 'checkin'])->groupBy('pasajero_id');
            if ($asignaciones->count() !== count($pasajeroIds)) {
                throw ValidationException::withMessages(['detalles' => 'Hay pasajeros que ya no están asignados a esta habitación.']);
            }
            $pasajeros = Pasajero::whereIn('id', $pasajeroIds)->get()->keyBy('id');

            $articuloIds = array_unique(array_column($datos['detalles'], 'articulo_id'));
            sort($articuloIds, SORT_NUMERIC);
            $articulos = Articulo::whereIn('id', $articuloIds)->where('activo', true)->where('comanda', true)
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($articulos->count() !== count($articuloIds)) {
                throw ValidationException::withMessages(['detalles' => 'Hay artículos que ya no están disponibles para comanda.']);
            }

            $necesario = [];
            $devuelto = [];
            foreach ($datos['detalles'] as $detalle) {
                $id = $detalle['articulo_id'];
                $cantidad = $this->escalar($detalle['cantidad'], 3);
                if (!empty($detalle['devolucion'])) {
                    $pasajeroId = $detalle['pasajero_id'];
                    $devuelto[$pasajeroId][$id] = ($devuelto[$pasajeroId][$id] ?? 0) + $cantidad;
                    $necesario[$id] = ($necesario[$id] ?? 0) - $cantidad;
                } else {
                    $necesario[$id] = ($necesario[$id] ?? 0) + $cantidad;
                }
                if (abs($necesario[$id]) > 999999999999) {
                    throw ValidationException::withMessages(['detalles' => 'La cantidad solicitada supera el stock permitido.']);
                }
            }

            foreach ($devuelto as $pasajeroId => $articulosDevueltos) {
                $ingresos = $asignaciones[$pasajeroId]->pluck('checkin')->unique();
                if ($ingresos->count() !== 1) {
                    throw ValidationException::withMessages(['detalles' => 'No se puede determinar el ingreso de la estadía para la devolución.']);
                }
                foreach ($articulosDevueltos as $id => $cantidad) {
                    $consumido = 0;
                    $comandas = DB::table('comandas')->where('pasajero_id', $pasajeroId)
                        ->where('articulo_id', $id)->where('habitacion', $habitacion->numero)
                        ->where('puntoVenta', $punto)->where('fecha', '>=', $ingresos->first().' 00:00:00')
                        ->where('fecha', '<=', $fecha)->lockForUpdate()->get(['cantidad']);
                    foreach ($comandas as $comanda) {
                        $consumido += $this->escalar($comanda->cantidad, 3);
                    }
                    if ($cantidad > $consumido) {
                        throw ValidationException::withMessages(['detalles' => 'La devolución de '.$articulos[$id]->nombre.' supera el consumo disponible del pasajero en esta estadía y punto.']);
                    }
                }
            }

            foreach ($articuloIds as $id) {
                $stocks = DB::table('stocks')->where('articulo_id', $id)->where('punto', $punto)
                    ->orderBy('id')->lockForUpdate()->get();
                if ($stocks->count() > 1) {
                    throw ValidationException::withMessages(['detalles' => 'Hay registros de stock duplicados para '.$articulos[$id]->nombre.' en '.$punto.'.']);
                }
                $stock = $stocks->first();
                $cantidadStock = $stock ? $this->escalar($stock->cantidad, 3) : 0;
                if ($cantidadStock < $necesario[$id]) {
                    throw ValidationException::withMessages(['detalles' => 'No hay stock suficiente de '.$articulos[$id]->nombre.' en '.$punto.'.']);
                }
                $primerStock = DB::table('stocks')->where('articulo_id', $id)->orderBy('id')->first(['precioVta']);
                if (!$primerStock) {
                    throw ValidationException::withMessages(['detalles' => 'No hay precio registrado para '.$articulos[$id]->nombre.'.']);
                }
                foreach ($datos['detalles'] as $detalle) {
                    if ((int) $detalle['articulo_id'] === (int) $id
                        && $this->escalar($detalle['precio'], 2) !== $this->escalar($primerStock->precioVta, 2)) {
                        throw ValidationException::withMessages(['detalles' => 'El precio de '.$articulos[$id]->nombre.' cambió. Vuelva a cargar el consumo.']);
                    }
                }
                $restante = $cantidadStock - $necesario[$id];
                if ($restante > 999999999999) {
                    throw ValidationException::withMessages(['detalles' => 'La devolución supera el stock máximo permitido de '.$articulos[$id]->nombre.'.']);
                }
                if ($stock) {
                    DB::table('stocks')->where('id', $stock->id)->update([
                        'cantidad' => $this->formatear($restante, 3),
                        'updated_at' => $fecha,
                    ]);
                } else {
                    DB::table('stocks')->insert([
                        'articulo_id' => $id, 'punto' => $punto, 'cantidad' => $this->formatear($restante, 3),
                        'precioVta' => $primerStock->precioVta, 'created_at' => $fecha, 'updated_at' => $fecha,
                    ]);
                }
            }

            $mensajes = [];
            foreach ($datos['detalles'] as $detalle) {
                $centavos = $this->escalar($detalle['precio'], 2);
                $milesimas = $this->escalar($detalle['cantidad'], 3);
                if ($centavos > intdiv(999999999999499, $milesimas)) {
                    throw ValidationException::withMessages(['detalles' => 'El importe de un consumo supera el máximo permitido.']);
                }
                $total = intdiv($centavos * $milesimas + 500, 1000);
                $precio = $this->formatear($centavos, 2);
                $importe = $this->formatear($total, 2);
                $devolucion = !empty($detalle['devolucion']);
                $cantidadComanda = ($devolucion ? '-' : '').$detalle['cantidad'];
                $importeComanda = ($devolucion && $total > 0 ? '-' : '').$importe;
                DB::table('comandas')->insert([
                    'articulo_id' => $detalle['articulo_id'],
                    'pasajero_id' => $detalle['pasajero_id'],
                    'user_id' => $request->user()->id,
                    'fecha' => $fecha,
                    'puntoVenta' => $punto,
                    'habitacion' => $habitacion->numero,
                    'cantidad' => $cantidadComanda,
                    'precio' => $precio,
                    'total' => $importeComanda,
                    'moza' => (string) $detalle['moza'],
                    'observacion' => $devolucion ? 'Devolucion' : null,
                    'estado' => 'Abierta',
                    'fecha_creacion' => $fecha,
                    'fecha_actualizacion' => $fecha,
                ]);
                DB::table('movimientos')->insert([
                    'articulo_id' => $detalle['articulo_id'],
                    'user_id' => $request->user()->id,
                    'tipo' => $devolucion ? 'Devolucion' : 'Comanda',
                    'cantidad' => $detalle['cantidad'],
                    'precio' => $precio,
                    'fecha' => $fecha->toDateString(),
                ]);
                $pasajero = $pasajeros[$detalle['pasajero_id']];
                $mensajes[$pasajero->id]['pasajero'] = $pasajero;
                $mensajes[$pasajero->id]['habitacion'] = (string) $habitacion->numero;
                $mensajes[$pasajero->id]['total'] = ($mensajes[$pasajero->id]['total'] ?? 0) + ($devolucion ? -$total : $total);
                $mensajes[$pasajero->id]['consumos'][] = [
                    'articulo' => $articulos[$detalle['articulo_id']]->nombre.($devolucion ? ' (Devolución)' : ''),
                    'cantidad' => $cantidadComanda,
                    'precio' => $precio,
                    'total' => $importeComanda,
                    'moza' => (string) $detalle['moza'],
                ];
            }

            return $mensajes;
        });

        $advertencias = [];
        $correosEnviados = 0;
        foreach ($mensajes as $mensaje) {
            $pasajero = $mensaje['pasajero'];
            if (!$pasajero->usaComanda) {
                $advertencias[] = 'No se envió el correo a '.$pasajero->apelyNombre.': el pasajero no tiene habilitada la comanda.';
                continue;
            }
            if (Validator::make(['email' => $pasajero->email], ['email' => 'required|email'])->fails()) {
                $advertencias[] = 'No se envió el correo a '.$pasajero->apelyNombre.': dirección no válida.';
                continue;
            }
            try {
                Mail::to($pasajero->email)->send(new ComandaMail(
                    $pasajero->apelyNombre, $punto, $fecha->format('d/m/Y H:i'), $mensaje['consumos'],
                    $this->formatear($mensaje['total'], 2), $mensaje['habitacion']
                ));
                $correosEnviados++;
            } catch (MailException $error) {
                Log::warning('No se pudo enviar el correo de comanda.', [
                    'pasajero_id' => $pasajero->id,
                    'exception' => get_class($error),
                ]);
                $advertencias[] = 'No se pudo enviar el correo a '.$pasajero->apelyNombre.'.';
            }
        }

        return response()->json([
            'mensaje' => 'Comanda guardada correctamente.',
            'correos_enviados' => $correosEnviados,
            'advertencias' => $advertencias,
        ]);
    }

    public function cerrar(Request $request)
    {
        $datos = $request->validate([
            'habitacion' => 'required|string|max:10',
            'efectivo' => ['nullable', 'required_without_all:transferencia,tarjeta', 'regex:/\A(?:\d{1,13}|\d{1,3}(?:,\d{3}){1,4})(?:\.\d{1,2})?\z/'],
            'transferencia' => ['nullable', 'required_without_all:efectivo,tarjeta', 'regex:/\A(?:\d{1,13}|\d{1,3}(?:,\d{3}){1,4})(?:\.\d{1,2})?\z/'],
            'tarjeta' => ['nullable', 'required_without_all:efectivo,transferencia', 'regex:/\A(?:\d{1,13}|\d{1,3}(?:,\d{3}){1,4})(?:\.\d{1,2})?\z/'],
        ]);

        foreach (['efectivo', 'transferencia', 'tarjeta'] as $medio) {
            if (isset($datos[$medio])) {
                $datos[$medio] = str_replace(',', '', (string) $datos[$medio]);
            }
        }
        Validator::make($datos, [
            'efectivo' => ['nullable', 'numeric', 'max:9999999999999.99', 'regex:/\A\d{1,13}(?:\.\d{1,2})?\z/'],
            'transferencia' => ['nullable', 'numeric', 'max:9999999999999.99', 'regex:/\A\d{1,13}(?:\.\d{1,2})?\z/'],
            'tarjeta' => ['nullable', 'numeric', 'max:9999999999999.99', 'regex:/\A\d{1,13}(?:\.\d{1,2})?\z/'],
        ])->validate();

        $pagos = [];
        foreach (['efectivo', 'transferencia', 'tarjeta'] as $medio) {
            $pagos[$medio] = $this->escalar($datos[$medio] ?? '0', 2);
        }
        $totalPagado = array_sum($pagos);
        if ($totalPagado > 999999999999999) {
            throw ValidationException::withMessages(['total' => 'El total del pago supera el máximo permitido.']);
        }

        DB::transaction(function () use ($request, $datos, $pagos, $totalPagado) {
            $habitacion = Habitacion::where('numero', $datos['habitacion'])->lockForUpdate()->first();
            if (!$habitacion) {
                throw ValidationException::withMessages(['habitacion' => 'La habitación seleccionada no existe.']);
            }

            $reservas = Reserva::where('habitacion_id', $habitacion->id)->where('estado', 'Ocupada')
                ->lockForUpdate()->get(['fecha_inicio', 'fecha_fin']);
            if ($reservas->count() !== 1) {
                throw ValidationException::withMessages(['habitacion' => 'La habitación debe tener una única reserva ocupada para cerrar la comanda.']);
            }

            $comandas = DB::table('comandas')->where('habitacion', $habitacion->numero)
                ->where('estado', 'Abierta')->orderBy('id')->lockForUpdate()->get(['id', 'total']);
            if ($comandas->isEmpty()) {
                throw ValidationException::withMessages(['habitacion' => 'No hay comandas abiertas para la habitación seleccionada.']);
            }
            $totalComanda = $comandas->sum(fn ($comanda) => $this->escalar($comanda->total, 2));
            if ($totalPagado !== $totalComanda) {
                throw ValidationException::withMessages([
                    'total' => 'La suma de los pagos debe coincidir con el total de las comandas abiertas: '.preg_replace('/\B(?=(\d{3})+(?:\.|$))/', ',', $this->formatear($totalComanda, 2)).'.',
                ]);
            }

            $fecha = now();
            DB::table('cajas')->insert([
                'checkin' => $reservas->first()->fecha_inicio,
                'checkout' => $reservas->first()->fecha_fin,
                'habitacion' => $habitacion->numero,
                'efectivo' => $this->formatear($pagos['efectivo'], 2),
                'transferencia' => $this->formatear($pagos['transferencia'], 2),
                'tarjeta' => $this->formatear($pagos['tarjeta'], 2),
                'total' => $this->formatear($totalPagado, 2),
                'user_id' => $request->user()->id,
                'created_at' => $fecha,
                'updated_at' => $fecha,
            ]);
            DB::table('comandas')->whereIn('id', $comandas->pluck('id'))->update([
                'estado' => 'Cerrada',
                'fecha_actualizacion' => $fecha,
            ]);
        });

        return redirect()->route('comandas.index')->with('comanda_cerrada', 'Comanda cerrada y pago registrado correctamente.');
    }

    private function escalar(string|int|float $valor, int $decimales): int
    {
        $valor = (string) $valor;
        $negativo = str_starts_with($valor, '-');
        [$entero, $decimal] = array_pad(explode('.', ltrim($valor, '-'), 2), 2, '');
        $resultado = (int) $entero * (10 ** $decimales) + (int) str_pad($decimal, $decimales, '0');

        return $negativo ? -$resultado : $resultado;
    }

    private function formatear(int $valor, int $decimales): string
    {
        $factor = 10 ** $decimales;

        if ($valor < 0) {
            return '-'.$this->formatear(-$valor, $decimales);
        }

        return intdiv($valor, $factor).'.'.str_pad((string) ($valor % $factor), $decimales, '0', STR_PAD_LEFT);
    }

    /**
     * Display the specified resource.
     */
    public function show(Comanda $comanda)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Comanda $comanda)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Comanda $comanda)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Comanda $comanda)
    {
        //
    }

}
