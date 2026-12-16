<?php

namespace App\Http\Controllers;

use App\Models\Caja;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CajaController extends Controller
{
    public function index(): View
    {
        $cajas = DB::table('cajas')
            ->leftJoin('users', 'cajas.user_id', '=', 'users.id')
            ->select('cajas.*', 'users.name as usuario')
            ->orderByDesc('cajas.id')
            ->get();

        if ($cajas->isNotEmpty()) {
            $asignaciones = DB::table('asignadas')
                ->join('habitaciones', 'asignadas.habitacion_id', '=', 'habitaciones.id')
                ->join('pasajeros', 'asignadas.pasajero_id', '=', 'pasajeros.id')
                ->whereIn('habitaciones.numero', $cajas->pluck('habitacion')->unique())
                ->where('asignadas.checkin', '<=', $cajas->max('checkout'))
                ->where('asignadas.checkout', '>=', $cajas->min('checkin'))
                ->orderBy('pasajeros.apelyNombre')
                ->orderBy('pasajeros.id')
                ->get(['habitaciones.numero', 'asignadas.pasajero_id', 'asignadas.checkin', 'asignadas.checkout', 'pasajeros.apelyNombre'])
                ->groupBy('numero');

            foreach ($cajas as $caja) {
                $caja->integrantes = $asignaciones->get($caja->habitacion, collect())
                    ->filter(fn ($asignacion) => $asignacion->checkin <= $caja->checkout && $asignacion->checkout >= $caja->checkin)
                    ->unique('pasajero_id')
                    ->pluck('apelyNombre')
                    ->all();
            }
        }

        return view('admin.caja.index', compact('cajas'));
    }

    public function actualizarControl(Request $request, Caja $caja): RedirectResponse
    {
        abort_unless($request->user()->hasAnyRole(['Administrador', 'Auditor', 'Contador']), 403);
        $datos = $request->validate([
            'controlado' => ['required', 'boolean'],
        ]);
        $caja->controlado = $datos['controlado'];
        $caja->save();

        return redirect()->route('caja.index');
    }
}
