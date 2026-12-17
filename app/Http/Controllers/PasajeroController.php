<?php

namespace App\Http\Controllers;

use App\Models\Asignada;
use App\Models\Habitacion;
use App\Models\Pasajero;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class PasajeroController extends Controller
{
    public function getByHabitacion(Habitacion $habitacion): JsonResponse
    {
        $pasajeros = Pasajero::query()
            ->select(['id', 'apelyNombre', 'documento'])
            ->addSelect(['pension' => Asignada::query()
                ->select('asignadas.pension')
                ->whereColumn('pasajero_id', 'pasajeros.id')
                ->where('habitacion_id', $habitacion->id)
                ->where('estado', 'Ocupada')
                ->orderByDesc('checkin')
                ->orderByDesc('id')
                ->limit(1)])
            ->whereIn('id', Asignada::query()
                ->select('pasajero_id')
                ->where('habitacion_id', $habitacion->id)
                ->where('estado', 'Ocupada'))
            ->orderBy('apelyNombre')
            ->orderBy('id')
            ->get()
            ->map(fn (Pasajero $pasajero) => [
                'id' => $pasajero->id,
                'nombre' => $pasajero->apelyNombre,
                'documento' => $pasajero->documento,
                'pension' => $pasajero->pension,
            ]);

        return response()->json($pasajeros);
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return view('admin.pasajeros.index');
    }

    public function buscar(Request $request): JsonResponse
    {
        $datos = $request->validate(['q' => 'nullable|string|max:100']);
        $busqueda = trim($datos['q'] ?? '');
        if ($busqueda === '') {
            return response()->json([]);
        }

        $consulta = Pasajero::query();
        foreach (preg_split('/\s+/u', mb_strtolower($busqueda)) as $termino) {
            $patron = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $termino).'%';
            $consulta->where(function ($query) use ($patron, $termino) {
                foreach (['apelyNombre', 'tipoDocumento', 'documento', 'telefono', 'email'] as $columna) {
                    $query->orWhereRaw("LOWER($columna) LIKE ? ESCAPE '!'", [$patron]);
                }
                if (str_contains('sí', $termino)) {
                    $query->orWhere('usaComanda', true);
                }
                if (str_contains('no', $termino)) {
                    $query->orWhere('usaComanda', false);
                }
            });
        }

        $pasajeros = $consulta->orderBy('id')
            ->get(['id', 'apelyNombre', 'tipoDocumento', 'documento', 'telefono', 'email', 'usaComanda'])
            ->map(fn (Pasajero $pasajero, int $indice) => [
                'orden' => $indice + 1,
                'id' => $pasajero->id,
                'apelyNombre' => $pasajero->apelyNombre,
                'tipoDocumento' => $pasajero->tipoDocumento,
                'documento' => $pasajero->documento,
                'telefono' => $pasajero->telefono,
                'email' => $pasajero->email,
                'usaComanda' => (bool) $pasajero->usaComanda,
            ]);

        return response()->json($pasajeros);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('admin.pasajeros.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'tipoDocumento' => 'required|in:DNI,CI,PAS,LE',
            'documento' => 'required|string|max:9',
            'apelyNombre' => 'required|string|max:100',
            'fechaNacimiento' => 'nullable|date_format:Y-m-d',
            'telefono' => 'nullable|string|max:50',
            'direccion' => 'nullable|string|max:100',
            'cod_postal_id' => 'nullable|exists:localidades,id',
            'email' => 'nullable|email|max:100',
            'usaComanda' => 'required|boolean',
        ]);

        Pasajero::create([
            'tipoDocumento' => $validated['tipoDocumento'],
            'documento' => $validated['documento'],
            'apelyNombre' => $validated['apelyNombre'],
            'fechaNacimiento' => $validated['fechaNacimiento'] ?? null,
            'telefono' => $validated['telefono'] ?? null,
            'email' => $validated['email'] ?? null,
            'direccion' => $validated['direccion'] ?? null,
            'usaComanda' => $validated['usaComanda'],
            'cod_postal_id' => $validated['cod_postal_id'] ?? null,
            'fecha_creacion' => now(),
            'fecha_actualizacion' => now(),
        ]);

        return redirect()->route($request->user()->canAccessMenu('pasajeros.index') ? 'pasajeros.index' : 'pasajeros.create')
            ->with('mensaje', 'Pasajero creado exitosamente.')
            ->with('icono', 'success')
            ->with('showConfirmButton', false)
            ->with('textoBoton', '');
    }

    /**
     * Display the specified resource.
     */
    public function show($id)
    {
        $pasajero = Pasajero::with('localidad')->findOrFail($id);
        return view('admin.pasajeros.show', compact('pasajero'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit($id)
    {
        $pasajero = Pasajero::with('localidad')->findOrFail($id);
        return view('admin.pasajeros.edit', compact('pasajero'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        $pasajero = Pasajero::findOrFail($id);

        $validated = $request->validate([
            'tipoDocumento' => 'required|in:DNI,CI,PAS,LE',
            'documento' => 'required|string|max:9',
            'apelyNombre' => 'required|string|max:100',
            'fechaNacimiento' => 'nullable|date_format:Y-m-d',
            'telefono' => 'nullable|string|max:50',
            'direccion' => 'nullable|string|max:100',
            'cod_postal_id' => 'nullable|exists:localidades,id',
            'email' => 'nullable|email|max:100',
            'usaComanda' => 'required|boolean',
            'origen' => 'nullable|in:calendario,asignadas',
        ]);

        $pasajero->update([
            'tipoDocumento' => $validated['tipoDocumento'],
            'documento' => $validated['documento'],
            'apelyNombre' => $validated['apelyNombre'],
            'fechaNacimiento' => $validated['fechaNacimiento'] ?? null,
            'telefono' => $validated['telefono'] ?? null,
            'email' => $validated['email'] ?? null,
            'direccion' => $validated['direccion'] ?? null,
            'usaComanda' => $validated['usaComanda'],
            'cod_postal_id' => $validated['cod_postal_id'] ?? null,
            'fecha_actualizacion' => now(),
        ]);

        $ruta = match ($validated['origen'] ?? null) {
            'calendario' => 'calendarios.calendario',
            'asignadas' => 'calendarios.asignadas',
            default => 'pasajeros.index',
        };
        return redirect()->route($ruta, $ruta === 'pasajeros.index' ? [] : ['volver_modal' => '1'])
            ->with('mensaje', 'Pasajero actualizado correctamente.')
            ->with('icono', 'success')
            ->with('showConfirmButton', false)
            ->with('textoBoton', '');        
    }

    /**
     * Show delete confirmation for the specified resource.
     */
    public function delete($id)
    {
        $pasajero = Pasajero::with('localidad')->findOrFail($id);

        return view('admin.pasajeros.delete', compact('pasajero'));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        $pasajero = Pasajero::findOrFail($id);
        $pasajero->delete();

        return redirect()->route('pasajeros.index')
            ->with('mensaje', 'Pasajero eliminado correctamente.');
    }
}
