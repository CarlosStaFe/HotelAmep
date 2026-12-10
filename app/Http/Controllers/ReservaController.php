<?php

namespace App\Http\Controllers;

use App\Models\Asignada;
use App\Models\Calendario;
use App\Models\Habitacion;
use App\Models\Reserva;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReservaController extends Controller
{
    public function cambiarEstado(Request $request, Reserva $reserva)
    {
        $datos = $request->validate([
            'estado' => 'required|in:Confirmada,Ocupada,Liberada,Disponible',
        ]);

        DB::transaction(function () use ($reserva, $datos) {
            $habitacion = Habitacion::whereKey($reserva->habitacion_id)->lockForUpdate()->firstOrFail();
            $reserva = Reserva::whereKey($reserva->id)->lockForUpdate()->firstOrFail();
            $estado = $datos['estado'];
            $transiciones = [
                'Reservada' => ['Confirmada', 'Disponible'],
                'Confirmada' => ['Ocupada', 'Disponible'],
                'Ocupada' => ['Liberada', 'Disponible'],
                'Liberada' => ['Disponible'],
            ];

            if (! in_array($estado, $transiciones[$reserva->estado] ?? [], true)) {
                throw ValidationException::withMessages([
                    'estado' => 'La operación no está permitida para el estado actual de la reserva.',
                ]);
            }

            if (in_array($estado, ['Liberada', 'Disponible'], true) && DB::table('comandas')
                ->where('habitacion', $habitacion->numero)
                ->where('estado', 'Abierta')
                ->exists()) {
                throw ValidationException::withMessages([
                    'estado' => 'No se puede liberar porque tiene comandas abiertas',
                ]);
            }

            $inicio = Carbon::parse($reserva->fecha_inicio)->startOfDay();
            $fin = Carbon::parse($reserva->fecha_fin)->endOfDay();
            $solapada = Reserva::where('habitacion_id', $reserva->habitacion_id)
                ->where('id', '!=', $reserva->id)
                ->where('fecha_inicio', '<=', $reserva->fecha_fin)
                ->where('fecha_fin', '>=', $reserva->fecha_inicio)
                ->lockForUpdate()
                ->exists();
            $eventos = Calendario::where('habitacion_id', $reserva->habitacion_id)
                ->whereBetween('start', [$inicio, $fin])
                ->lockForUpdate()
                ->get();
            $fechas = $eventos->map(fn ($evento) => Carbon::parse($evento->start)->format('Y-m-d'))->unique();
            $dias = (int) $inicio->diffInDays($fin->copy()->startOfDay()) + 1;

            if ($solapada || $fechas->count() !== $dias || $eventos->contains(
                fn ($evento) => $evento->estado !== $reserva->estado
                    || (string) $evento->pasajero_id !== (string) $reserva->pasajero_id
            )) {
                throw ValidationException::withMessages([
                    'estado' => 'No se pudo actualizar: las fechas del calendario no coinciden con la reserva o se superponen con otra reserva.',
                ]);
            }

            $cambios = [
                'estado' => $estado,
                'color' => match ($estado) {
                    'Confirmada' => '#F29727',
                    'Ocupada' => '#B82E27',
                    'Liberada' => '#A69F9F',
                    'Disponible' => '#0CB371',
                },
            ];
            if ($estado === 'Disponible') {
                $cambios['pasajero_id'] = null;
                $cambios['description'] = '';
            }

            Calendario::whereKey($eventos->modelKeys())->update($cambios);
            if ($estado === 'Disponible') {
                $reserva->delete();
            } else {
                Asignada::where('reserva_id', $reserva->id)->update(['estado' => $estado]);
                $reserva->update(['estado' => $estado]);
            }
        });

        return redirect()->route('calendarios.index')
            ->with('success', $datos['estado'] === 'Disponible'
                ? 'Las fechas quedaron disponibles y la reserva fue eliminada.'
                : 'El estado de la reserva se actualizó a '.$datos['estado'].'.');
    }

    public function cambiarHabitacion(Request $request, Reserva $reserva)
    {
        $datos = $request->validate([
            'habitacion_id' => 'required|integer|exists:habitaciones,id',
        ], [
            'habitacion_id.required' => 'Seleccione la nueva habitación.',
            'habitacion_id.exists' => 'La habitación seleccionada no existe.',
        ]);

        $numeroNueva = DB::transaction(function () use ($reserva, $datos) {
            $ids = collect([$reserva->habitacion_id, (int) $datos['habitacion_id']])->unique()->sort()->values();
            $habitaciones = Habitacion::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actual = $habitaciones[$reserva->habitacion_id];
            $nueva = $habitaciones[(int) $datos['habitacion_id']];
            $reserva = Reserva::whereKey($reserva->id)->lockForUpdate()->firstOrFail();

            if ($reserva->habitacion_id !== $actual->id) {
                throw ValidationException::withMessages(['habitacion_id' => 'La reserva cambió de habitación. Actualice la página.']);
            }
            if (! in_array($reserva->estado, ['Reservada', 'Confirmada', 'Ocupada'], true)) {
                throw ValidationException::withMessages(['habitacion_id' => 'No se puede cambiar la habitación en el estado actual de la reserva.']);
            }
            if ($nueva->id === $actual->id) {
                throw ValidationException::withMessages(['habitacion_id' => 'Seleccione una habitación distinta de la actual.']);
            }
            if (! $nueva->venta) {
                throw ValidationException::withMessages(['habitacion_id' => 'La habitación seleccionada no está disponible para la venta.']);
            }

            $asignadas = Asignada::with('pasajero')->where('reserva_id', $reserva->id)->lockForUpdate()->get();
            $ocupantes = $asignadas->unique('pasajero_id')->filter(function ($asignada) {
                $nacimiento = $asignada->pasajero?->fechaNacimiento;
                if (! $nacimiento) {
                    return true;
                }
                $nacimiento = Carbon::parse($nacimiento)->startOfDay();

                return $nacimiento->isFuture() || $nacimiento->diffInYears(today()) >= 5;
            })->count();
            if ($nueva->plazas === null || $ocupantes > $nueva->plazas) {
                throw ValidationException::withMessages(['habitacion_id' => 'La cantidad de pasajeros supera las plazas de la nueva habitación o su capacidad no está definida.']);
            }

            $inicio = Carbon::parse($reserva->fecha_inicio)->startOfDay();
            $fin = Carbon::parse($reserva->fecha_fin)->endOfDay();
            $dias = (int) $inicio->diffInDays($fin->copy()->startOfDay()) + 1;
            $origen = Calendario::where('habitacion_id', $actual->id)->whereBetween('start', [$inicio, $fin])->lockForUpdate()->get();
            $destino = Calendario::where('habitacion_id', $nueva->id)->whereBetween('start', [$inicio, $fin])->lockForUpdate()->get();
            $solapada = Reserva::where('habitacion_id', $nueva->id)
                ->where('fecha_inicio', '<=', $reserva->fecha_fin)
                ->where('fecha_fin', '>=', $reserva->fecha_inicio)
                ->lockForUpdate()->exists();
            $fechasOrigen = $origen->map(fn ($evento) => Carbon::parse($evento->start)->format('Y-m-d'))->unique();

            if ($fechasOrigen->count() !== $dias || $origen->contains(
                fn ($evento) => $evento->estado !== $reserva->estado
                    || (string) $evento->pasajero_id !== (string) $reserva->pasajero_id
            )) {
                throw ValidationException::withMessages(['habitacion_id' => 'No se pudo cambiar: las fechas del calendario no coinciden con la reserva.']);
            }
            $fechasDestino = $destino->map(fn ($evento) => Carbon::parse($evento->start)->format('Y-m-d'))->unique();
            if ($solapada || $fechasDestino->count() !== $dias || $destino->contains(fn ($evento) => $evento->estado !== 'Disponible')) {
                throw ValidationException::withMessages(['habitacion_id' => 'La habitación seleccionada no está disponible en todas las fechas de la reserva.']);
            }

            $referencia = $origen->first();
            Calendario::whereKey($destino->modelKeys())->update([
                'estado' => $reserva->estado,
                'color' => $referencia->color,
                'pasajero_id' => $reserva->pasajero_id,
                'description' => $referencia->description,
            ]);
            Calendario::whereKey($origen->modelKeys())->update([
                'estado' => 'Disponible',
                'color' => '#0CB371',
                'pasajero_id' => null,
                'description' => '',
            ]);
            DB::table('comandas')->where('habitacion', $actual->numero)->where('estado', 'Abierta')
                ->update(['habitacion' => $nueva->numero]);
            Asignada::where('reserva_id', $reserva->id)->update(['habitacion_id' => $nueva->id]);
            $reserva->update(['habitacion_id' => $nueva->id]);

            return $nueva->numero;
        });

        return redirect()->route('calendarios.index')
            ->with('success', 'La reserva se cambió a la habitación '.$numeroNueva.'.');
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(Reserva $reserva)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Reserva $reserva)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Reserva $reserva)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Reserva $reserva)
    {
        //
    }
}
