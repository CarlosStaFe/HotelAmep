<?php

namespace Tests\Feature;

use App\Models\Reserva;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CalendarioReservaTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\WithFullMenuAccess;

    private function habitacion(int $numero, int $plazas = 2): int
    {
        return DB::table('habitaciones')->insertGetId([
            'numero' => (string) $numero,
            'tipo' => 'Habitación',
            'estado' => 'Disponible',
            'plazas' => $plazas,
            'matri' => 1,
            'simple' => 0,
            'venta' => true,
        ]);
    }

    private function pasajero(string $nombre, string $documento, ?string $nacimiento): int
    {
        $localidad = DB::table('localidades')->insertGetId([
            'id_prov' => '06', 'provincia' => 'Buenos Aires',
            'id_local' => $documento, 'localidad' => 'La Plata', 'cod_postal' => '1900',
        ]);

        return DB::table('pasajeros')->insertGetId([
            'tipoDocumento' => 'DNI', 'documento' => $documento, 'apelyNombre' => $nombre,
            'fechaNacimiento' => $nacimiento, 'telefono' => '123', 'direccion' => 'Calle 1',
            'cod_postal_id' => $localidad, 'fecha_creacion' => now(), 'fecha_actualizacion' => now(),
        ]);
    }

    private function evento(int $habitacion, string $fecha, string $estado = 'Disponible'): int
    {
        return DB::table('calendarios')->insertGetId([
            'title' => 'Habitación', 'description' => 'Original', 'start' => $fecha.' 00:00:00',
            'end' => $fecha.' 23:59:59', 'estado' => $estado, 'color' => '#0CB371',
            'habitacion_id' => $habitacion,
        ]);
    }

    private function crearReservaConEventos(): array
    {
        $habitacion = $this->habitacion(1);
        $pasajero = $this->pasajero('Ana Perez', '111', null);
        $detalle = 'Ana Perez (Comanda: SI)';
        $reserva = Reserva::create([
            'habitacion_id' => $habitacion, 'pasajero_id' => $pasajero,
            'fecha_inicio' => '2026-11-10', 'fecha_fin' => '2026-11-11',
            'detalle' => $detalle, 'estado' => 'Reservada',
        ]);
        $eventos = [
            $this->evento($habitacion, '2026-11-10', 'Reservada'),
            $this->evento($habitacion, '2026-11-11', 'Reservada'),
            $this->evento($habitacion, '2026-11-11', 'Reservada'),
        ];
        DB::table('calendarios')->whereIn('id', $eventos)->update([
            'pasajero_id' => $pasajero, 'description' => $detalle, 'color' => '#D2E014',
        ]);

        return [$reserva, $eventos, $habitacion, $pasajero, $detalle];
    }

    public function test_cambios_de_estado_de_reserva_secuenciales_y_liberacion(): void
    {
        [$reserva, $eventos, $habitacion, $pasajero, $detalle] = $this->crearReservaConEventos();
        $fuera = $this->evento($habitacion, '2026-11-12');
        $otra = $this->evento($this->habitacion(2), '2026-11-10');
        $url = route('reservas.cambiar-estado', $reserva);
        $this->patch($url, ['estado' => 'Confirmada'])->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create());

        $this->get(route('calendarios.index'))->assertOk()
            ->assertSee($url, false)->assertSee('value="Confirmada"', false)
            ->assertSee('value="Ocupada"', false)->assertSee('value="Disponible"', false)
            ->assertSee('value="Liberada"', false);
        $this->patch($url, ['estado' => 'Ocupada'])->assertSessionHasErrors('estado');
        $this->patch($url, ['estado' => 'Liberada'])->assertSessionHasErrors('estado');
        $this->assertDatabaseHas('reservas', ['id' => $reserva->id, 'estado' => 'Reservada']);

        foreach (['Confirmada' => '#F29727', 'Ocupada' => '#B82E27', 'Liberada' => '#A69F9F'] as $estado => $color) {
            $this->patch($url, ['estado' => $estado])->assertRedirect(route('calendarios.index'))
                ->assertSessionHasNoErrors();
            $this->assertDatabaseHas('reservas', ['id' => $reserva->id, 'estado' => $estado]);
            foreach ($eventos as $id) {
                $this->assertDatabaseHas('calendarios', [
                    'id' => $id, 'estado' => $estado, 'color' => $color,
                    'pasajero_id' => $pasajero, 'description' => $detalle,
                ]);
            }
        }

        $this->get(route('calendarios.index'))->assertOk()
            ->assertSee('background-color: #A69F9F;', false)
            ->assertSee('Liberada');
        $this->patch($url, ['estado' => 'Disponible'])->assertRedirect(route('calendarios.index'))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('reservas', ['id' => $reserva->id]);
        foreach ($eventos as $id) {
            $this->assertDatabaseHas('calendarios', [
                'id' => $id, 'estado' => 'Disponible', 'color' => '#0CB371',
                'pasajero_id' => null, 'description' => '',
            ]);
        }
        foreach ([$fuera, $otra] as $id) {
            $this->assertDatabaseHas('calendarios', ['id' => $id, 'estado' => 'Disponible', 'description' => 'Original']);
        }
        $this->post(route('calendarios.reservar'), [
            'habitacion_id' => $habitacion, 'fecha_inicio' => '2026-11-10', 'fecha_fin' => '2026-11-11',
            'pasajeros' => [['id' => $pasajero, 'comanda' => 'SI', 'pension' => 'Completa']],
        ])->assertSessionHasNoErrors();
        $this->patch($url, ['estado' => 'Confirmada'])->assertNotFound();
        foreach ($eventos as $id) {
            $this->assertDatabaseHas('calendarios', [
                'id' => $id, 'estado' => 'Reservada', 'pasajero_id' => $pasajero,
            ]);
        }
    }

    public function test_se_puede_liberar_una_reserva_sin_haberla_pagado(): void
    {
        [$reserva, $eventos] = $this->crearReservaConEventos();
        $this->actingAs(User::factory()->create())
            ->patch(route('reservas.cambiar-estado', $reserva), ['estado' => 'Disponible'])
            ->assertSessionHasNoErrors()->assertRedirect(route('calendarios.index'));
        $this->assertDatabaseMissing('reservas', ['id' => $reserva->id]);
        foreach ($eventos as $id) {
            $this->assertDatabaseHas('calendarios', ['id' => $id, 'estado' => 'Disponible', 'pasajero_id' => null]);
        }
    }

    public function test_cambios_de_reserva_actualizan_solo_sus_asignadas(): void
    {
        [$reserva, $eventos, $habitacion, $pasajero] = $this->crearReservaConEventos();
        $otroPasajero = $this->pasajero('Luis Perez', '222', null);
        $otraHabitacion = $this->habitacion(2);
        $otraReserva = Reserva::create([
            'habitacion_id' => $otraHabitacion, 'pasajero_id' => $pasajero,
            'fecha_inicio' => '2026-11-10', 'fecha_fin' => '2026-11-11',
            'detalle' => 'Otra reserva', 'estado' => 'Reservada',
        ]);
        foreach ([$pasajero, $otroPasajero] as $id) {
            DB::table('asignadas')->insert([
                'habitacion_id' => $habitacion, 'pasajero_id' => $id, 'reserva_id' => $reserva->id,
                'estado' => 'Reservada', 'checkin' => '2026-11-10', 'checkout' => '2026-11-11',
            ]);
        }
        $otraAsignada = DB::table('asignadas')->insertGetId([
            'habitacion_id' => $otraHabitacion, 'pasajero_id' => $pasajero, 'reserva_id' => $otraReserva->id,
            'estado' => 'Reservada', 'checkin' => '2026-11-10', 'checkout' => '2026-11-11',
        ]);
        $this->actingAs(User::factory()->create());
        $url = route('reservas.cambiar-estado', $reserva);

        $this->patch($url, ['estado' => 'Ocupada'])->assertSessionHasErrors('estado');
        $this->assertDatabaseCount('asignadas', 3);
        $this->assertDatabaseHas('asignadas', ['reserva_id' => $reserva->id, 'pasajero_id' => $pasajero, 'estado' => 'Reservada']);
        $this->get(route('calendarios.asignadas'))
            ->assertOk()
            ->assertSee('style="background-color: #D2E014; color: #212529;">Reservada</span>', false);
        foreach (['Confirmada' => '#F29727', 'Ocupada' => '#B82E27', 'Liberada' => '#A69F9F'] as $estado => $color) {
            $this->patch($url, ['estado' => $estado])->assertSessionHasNoErrors();
            foreach ([$pasajero, $otroPasajero] as $id) {
                $this->assertDatabaseHas('asignadas', ['reserva_id' => $reserva->id, 'pasajero_id' => $id, 'estado' => $estado]);
            }
            $this->assertDatabaseHas('asignadas', ['id' => $otraAsignada, 'estado' => 'Reservada']);
            $this->get(route('calendarios.asignadas'))
                ->assertOk()
                ->assertSee('style="background-color: '.$color.'; color: #fff;">'.$estado.'</span>', false);
        }

        $this->patch($url, ['estado' => 'Disponible'])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('asignadas', ['reserva_id' => $reserva->id]);
        $this->assertDatabaseHas('asignadas', ['id' => $otraAsignada, 'estado' => 'Reservada']);
    }

    public function test_cambia_la_reserva_a_otra_habitacion_disponible(): void
    {
        [$reserva, $eventos, $habitacion, $pasajero, $detalle] = $this->crearReservaConEventos();
        DB::table('asignadas')->insert([
            'habitacion_id' => $habitacion, 'pasajero_id' => $pasajero, 'reserva_id' => $reserva->id,
            'estado' => 'Reservada', 'checkin' => '2026-11-10', 'checkout' => '2026-11-11',
        ]);
        $nueva = $this->habitacion(2);
        $destino = [$this->evento($nueva, '2026-11-10'), $this->evento($nueva, '2026-11-11')];
        $fuera = $this->evento($nueva, '2026-11-12');
        $this->actingAs(User::factory()->create());

        $this->get(route('calendarios.index'))->assertOk()
            ->assertSee(route('reservas.cambiar-habitacion', $reserva), false)
            ->assertSee('data-disponibles="['.$nueva.']"', false)
            ->assertSee('Cambiar habitación');
        $this->patch(route('reservas.cambiar-habitacion', $reserva), ['habitacion_id' => $nueva])
            ->assertRedirect(route('calendarios.index'))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('reservas', ['id' => $reserva->id, 'habitacion_id' => $nueva, 'estado' => 'Reservada']);
        $this->assertDatabaseHas('asignadas', ['reserva_id' => $reserva->id, 'habitacion_id' => $nueva]);
        foreach ($destino as $id) {
            $this->assertDatabaseHas('calendarios', [
                'id' => $id, 'estado' => 'Reservada', 'color' => '#D2E014',
                'pasajero_id' => $pasajero, 'description' => $detalle,
            ]);
        }
        foreach ($eventos as $id) {
            $this->assertDatabaseHas('calendarios', [
                'id' => $id, 'estado' => 'Disponible', 'color' => '#0CB371',
                'pasajero_id' => null, 'description' => '',
            ]);
        }
        $this->assertDatabaseHas('calendarios', ['id' => $fuera, 'estado' => 'Disponible', 'description' => 'Original']);
    }

    public function test_cambio_de_habitacion_rechaza_destinos_invalidos_sin_modificar_datos(): void
    {
        [$reserva, $eventos, $habitacion, $pasajero] = $this->crearReservaConEventos();
        $url = route('reservas.cambiar-habitacion', $reserva);
        $ocupada = $this->habitacion(2);
        $this->evento($ocupada, '2026-11-10');
        $this->evento($ocupada, '2026-11-11', 'Reservada');
        $incompleta = $this->habitacion(3);
        $this->evento($incompleta, '2026-11-10');
        $chica = $this->habitacion(4, 1);
        $this->evento($chica, '2026-11-10');
        $this->evento($chica, '2026-11-11');
        $otroPasajero = $this->pasajero('Luis Perez', '222', null);
        foreach ([$pasajero, $otroPasajero] as $id) {
            DB::table('asignadas')->insert([
                'habitacion_id' => $habitacion, 'pasajero_id' => $id, 'reserva_id' => $reserva->id,
                'estado' => 'Reservada', 'checkin' => '2026-11-10', 'checkout' => '2026-11-11',
            ]);
        }
        $this->actingAs(User::factory()->create());

        foreach ([$ocupada, $incompleta, $chica, $habitacion, 99999, null] as $destino) {
            $this->patch($url, ['habitacion_id' => $destino])->assertSessionHasErrors('habitacion_id');
        }
        $libre = $this->habitacion(5);
        foreach (['2026-11-10', '2026-11-11'] as $fecha) {
            $this->evento($libre, $fecha);
        }
        $this->get(route('calendarios.index'))->assertOk()
            ->assertSee('data-disponibles="['.$chica.','.$libre.']"', false);
        DB::table('reservas')->where('id', $reserva->id)->update(['estado' => 'Liberada']);
        $this->patch($url, ['habitacion_id' => $libre])->assertSessionHasErrors('habitacion_id');

        $this->assertDatabaseHas('reservas', ['id' => $reserva->id, 'habitacion_id' => $habitacion]);
        $this->assertDatabaseCount('asignadas', 2);
        $this->get(route('calendarios.index'))->assertOk()->assertDontSee('bi bi-car-front', false);
        $this->assertDatabaseMissing('asignadas', ['habitacion_id' => $libre]);
        foreach ($eventos as $id) {
            $this->assertDatabaseHas('calendarios', ['id' => $id, 'habitacion_id' => $habitacion, 'pasajero_id' => $pasajero]);
        }
    }

    public function test_fallo_al_actualizar_reserva_revierte_estado_de_asignadas_y_calendario(): void
    {
        [$reserva, $eventos, $habitacion, $pasajero] = $this->crearReservaConEventos();
        DB::table('asignadas')->insert([
            'habitacion_id' => $habitacion, 'pasajero_id' => $pasajero, 'reserva_id' => $reserva->id,
            'estado' => 'Reservada', 'checkin' => '2026-11-10', 'checkout' => '2026-11-11',
        ]);
        Reserva::updating(function () {
            throw new \RuntimeException('Error de prueba al actualizar reserva');
        });
        try {
            $this->actingAs(User::factory()->create())
                ->patch(route('reservas.cambiar-estado', $reserva), ['estado' => 'Confirmada'])
                ->assertStatus(500);
        } finally {
            Reserva::flushEventListeners();
        }

        $this->assertDatabaseHas('reservas', ['id' => $reserva->id, 'estado' => 'Reservada']);
        $this->assertDatabaseHas('asignadas', ['reserva_id' => $reserva->id, 'estado' => 'Reservada']);
        foreach ($eventos as $id) {
            $this->assertDatabaseHas('calendarios', ['id' => $id, 'estado' => 'Reservada']);
        }
    }

    public function test_cambios_de_estado_rechazan_fechas_inconsistentes_y_reservas_solapadas(): void
    {
        [$reserva, $eventos, $habitacion, $pasajero, $detalle] = $this->crearReservaConEventos();
        $url = route('reservas.cambiar-estado', $reserva);
        $this->actingAs(User::factory()->create());

        DB::table('calendarios')->where('id', $eventos[0])->update(['pasajero_id' => null]);
        $this->from(route('calendarios.index'))->patch($url, ['estado' => 'Disponible'])
            ->assertRedirect(route('calendarios.index'))->assertSessionHasErrors('estado');
        $this->assertDatabaseHas('reservas', ['id' => $reserva->id, 'estado' => 'Reservada']);
        $this->assertDatabaseHas('calendarios', ['id' => $eventos[1], 'estado' => 'Reservada']);
        DB::table('calendarios')->where('id', $eventos[0])->update(['pasajero_id' => $pasajero]);

        $solapada = Reserva::create([
            'habitacion_id' => $habitacion, 'pasajero_id' => $pasajero, 'detalle' => $detalle,
            'fecha_inicio' => '2026-11-11', 'fecha_fin' => '2026-11-12', 'estado' => 'Reservada',
        ]);
        $this->patch($url, ['estado' => 'Confirmada'])->assertSessionHasErrors('estado');
        $this->assertDatabaseHas('reservas', ['id' => $solapada->id, 'estado' => 'Reservada']);
        $this->assertDatabaseHas('calendarios', ['id' => $eventos[0], 'estado' => 'Reservada']);

        $solapada->delete();
        DB::table('calendarios')->whereIn('id', [$eventos[1], $eventos[2]])->delete();
        $this->patch($url, ['estado' => 'Confirmada'])->assertSessionHasErrors('estado');
        $this->assertDatabaseHas('reservas', ['id' => $reserva->id, 'estado' => 'Reservada']);
        $this->patch($url, ['estado' => 'Invalido'])->assertSessionHasErrors('estado');
    }

    public function test_liberar_reserva_revierte_calendario_si_falla_el_borrado(): void
    {
        [$reserva, $eventos] = $this->crearReservaConEventos();
        Reserva::deleting(function () {
            throw new \RuntimeException('Error de prueba al eliminar reserva');
        });

        try {
            $this->actingAs(User::factory()->create())
                ->patch(route('reservas.cambiar-estado', $reserva), ['estado' => 'Disponible'])
                ->assertStatus(500);
        } finally {
            Reserva::flushEventListeners();
        }

        $this->assertDatabaseHas('reservas', ['id' => $reserva->id, 'estado' => 'Reservada']);
        foreach ($eventos as $id) {
            $this->assertDatabaseHas('calendarios', ['id' => $id, 'estado' => 'Reservada']);
        }
    }

    public function test_las_rutas_muestran_el_calendario_y_el_listado_de_reservas(): void
    {
        $habitacion = $this->habitacion(98);
        $pasajero = $this->pasajero('Ana Perez', '111', null);
        DB::table('reservas')->insert([
            'habitacion_id' => $habitacion, 'pasajero_id' => $pasajero,
            'fecha_inicio' => '2026-11-10', 'fecha_fin' => '2026-11-11',
            'detalle' => 'Ana Perez (Comanda: SI)', 'estado' => 'Reservada',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->get('/admin/calendarios/calendario')->assertRedirect(route('login'));
        $this->get('/admin/calendarios/index')->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())
            ->get('/admin/calendarios/calendario')
            ->assertOk()->assertViewIs('admin.calendarios.calendario');
        $this->get('/admin/calendarios/index')
            ->assertOk()->assertViewIs('admin.calendarios.index')
            ->assertSee('2026-11-10')->assertSee('2026-11-11')
            ->assertSee('98')->assertSee('Ana Perez')
            ->assertSee('Ana Perez (Comanda: SI)')->assertSee('Reservada')
            ->assertSee(route('calendarios.calendario'), false);
    }

    public function test_calendario_permite_filtrar_fechas_pasadas_sin_limite(): void
    {
        $this->travelTo(Carbon::parse('2026-12-04 12:00:00'));

        $html = $this->actingAs(User::factory()->create())
            ->get(route('calendarios.calendario'))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('/<input\b(?=[^>]*id="fecha_inicio")(?![^>]*\bmin=)[^>]*>/s', $html);
        $this->assertMatchesRegularExpression('/<input\b(?=[^>]*id="fecha_fin")(?![^>]*\bmin=)[^>]*>/s', $html);
        $this->assertMatchesRegularExpression('/id="fecha_inicio"[^>]*value="2026-12-02"/', $html);
    }

    public function test_menu_muestra_asignadas_y_sus_acciones_apuntan_a_la_reserva_correspondiente(): void
    {
        $habitacion = $this->habitacion(1);
        $otraHabitacion = $this->habitacion(2);
        $pasajero = $this->pasajero('Ana Perez', '111', null);
        $datos = [
            'pasajero_id' => $pasajero,
            'fecha_inicio' => '2026-11-10',
            'fecha_fin' => '2026-11-10',
            'detalle' => 'Ana Perez - 111',
            'estado' => 'Reservada',
        ];
        $otraReserva = Reserva::create($datos + ['habitacion_id' => $otraHabitacion]);
        $reserva = Reserva::create($datos + ['habitacion_id' => $habitacion]);
        $evento = $this->evento($habitacion, '2026-11-10', 'Reservada');
        DB::table('calendarios')->where('id', $evento)->update(['pasajero_id' => $pasajero]);
        $asignada = DB::table('asignadas')->insertGetId([
            'habitacion_id' => $habitacion,
            'pasajero_id' => $pasajero,
            'reserva_id' => $reserva->id,
            'estado' => 'Reservada',
            'checkin' => '2026-11-10',
            'checkout' => '2026-11-10',
        ]);
        $this->assertNotEquals($reserva->id, $asignada);

        $this->get(route('calendarios.asignadas'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())
            ->get(route('calendarios.asignadas'))
            ->assertOk()
            ->assertViewIs('admin.calendarios.asignadas')
            ->assertSee('/admin/calendarios/asignar', false)
            ->assertSee('Habitaciones asignadas')
            ->assertSee('Ana Perez')
            ->assertSee(route('reservas.cambiar-estado', $reserva), false)
            ->assertDontSee(route('reservas.cambiar-estado', $otraReserva), false);

        $this->patch(route('reservas.cambiar-estado', $reserva), ['estado' => 'Confirmada'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('reservas', ['id' => $otraReserva->id, 'estado' => 'Reservada']);
        $this->get(route('calendarios.asignadas'))
            ->assertOk()
            ->assertSee('Confirmada');
    }

    public function test_listado_de_asignadas_conserva_las_fechas_para_mostrar_y_ordenar(): void
    {
        $habitacion = $this->habitacion(1);
        $pasajero = $this->pasajero('Ana Perez', '111', null);
        $reserva = Reserva::create([
            'habitacion_id' => $habitacion, 'pasajero_id' => $pasajero,
            'fecha_inicio' => '2026-11-10', 'fecha_fin' => '2026-12-01',
            'detalle' => 'Ana Perez - 111', 'estado' => 'Reservada',
        ]);
        DB::table('asignadas')->insert([
            'habitacion_id' => $habitacion, 'pasajero_id' => $pasajero,
            'reserva_id' => $reserva->id, 'estado' => 'Reservada',
            'checkin' => '2026-11-10', 'checkout' => '2026-12-01',
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('calendarios.asignadas'))
            ->assertOk()
            ->assertSee('<td data-order="2026-11-10"><span class="fecha-checkin">10-11-2026</span></td>', false)
            ->assertSee('<td data-order="2026-12-01"><span class="fecha-checkout">01-12-2026</span></td>', false)
            ->assertSee('<span class="numero-habitacion" data-habitacion-id="'.$habitacion.'">1</span>', false);
    }

    public function test_listado_de_asignadas_incluye_datos_de_cochera_para_el_pdf(): void
    {
        [$reserva, , $habitacion, $pasajero] = $this->crearReservaConEventos();
        $reserva->update(['cochera' => true]);
        DB::table('asignadas')->insert([
            'habitacion_id' => $habitacion, 'pasajero_id' => $pasajero, 'reserva_id' => $reserva->id,
            'estado' => 'Reservada', 'checkin' => '2026-11-10', 'checkout' => '2026-11-11',
        ]);
        DB::table('asignadas')->insert([
            'habitacion_id' => $habitacion, 'pasajero_id' => $pasajero, 'reserva_id' => $reserva->id,
            'estado' => 'Liberada', 'checkin' => '2026-11-12', 'checkout' => '2026-11-13',
        ]);

        $this->actingAs(User::factory()->create())->get(route('calendarios.asignadas'))
            ->assertOk()
            ->assertSee('id="listarAsignadasPdf"', false)
            ->assertSee('data-target="#listarAsignadasModal"', false)
            ->assertSee('id="asignadasPdfCheckin"', false)
            ->assertSee('id="asignadasPdfCheckout"', false)
            ->assertSee('value="Reservada" checked', false)
            ->assertSee('value="Confirmada" checked', false)
            ->assertSee('value="Ocupada" checked', false)
            ->assertSee('value="Liberada" >', false)
            ->assertSee('data-estado="Reservada" data-cochera="Sí"', false)
            ->assertSee('data-habitacion-id="'.$habitacion.'" data-reserva-id="'.$reserva->id.'"', false)
            ->assertSee('data-estado="Liberada" data-cochera="Sí"', false);

        $reserva->update(['cochera' => false]);
        $this->get(route('calendarios.asignadas'))
            ->assertSee('data-estado="Reservada" data-cochera="No"', false);
    }

    public function test_listado_de_asignadas_muestra_si_cada_pasajero_usa_comanda(): void
    {
        $habitacion = $this->habitacion(1);
        $conComanda = $this->pasajero('Ana Perez', '111', null);
        $sinComanda = $this->pasajero('Luis Perez', '222', null);
        DB::table('pasajeros')->where('id', $conComanda)->update(['usaComanda' => true]);
        $reserva = Reserva::create([
            'habitacion_id' => $habitacion, 'pasajero_id' => $conComanda,
            'fecha_inicio' => '2026-11-10', 'fecha_fin' => '2026-11-11',
            'detalle' => 'Ana Perez - 111', 'estado' => 'Reservada',
        ]);
        foreach ([$conComanda, $sinComanda] as $pasajero) {
            DB::table('asignadas')->insert([
                'habitacion_id' => $habitacion, 'pasajero_id' => $pasajero,
                'reserva_id' => $reserva->id, 'estado' => 'Reservada',
                'checkin' => '2026-11-10', 'checkout' => '2026-11-11',
            ]);
        }

        $this->actingAs(User::factory()->create())
            ->get(route('calendarios.asignadas'))
            ->assertOk()
            ->assertSeeInOrder(['Ana Perez', '111', '<span class="badge badge-success">SI</span>'], false)
            ->assertSeeInOrder(['Luis Perez', '222', '<span class="badge badge-danger">NO</span>'], false);
    }

    public function test_modal_asigna_pasajeros_a_reserva_existente_y_actualiza_comanda(): void
    {
        $habitacion = $this->habitacion(1, 3);
        $titular = $this->pasajero('Ana Perez', '111', null);
        $primero = $this->pasajero('Luis Perez', '222', null);
        $segundo = $this->pasajero('Maria Perez', '333', null);
        DB::table('pasajeros')->where('id', $segundo)->update(['usaComanda' => true]);
        $reserva = Reserva::create([
            'habitacion_id' => $habitacion, 'pasajero_id' => $titular,
            'fecha_inicio' => '2026-11-10', 'fecha_fin' => '2026-11-11',
            'detalle' => 'Ana Perez - 111', 'estado' => 'Confirmada',
        ]);
        DB::table('asignadas')->insert([
            'habitacion_id' => $habitacion, 'pasajero_id' => $titular, 'reserva_id' => $reserva->id,
            'estado' => 'Reservada', 'checkin' => '2026-11-10', 'checkout' => '2026-11-11',
        ]);
        $datos = [
            'formulario' => 'asignacion', 'reserva_id' => $reserva->id,
            'pasajeros' => [
                'p'.$primero => ['id' => $primero, 'comanda' => 'SI', 'pension' => 'Completa', 'celiaco' => '1', 'diabetico' => '1'],
                'p'.$segundo => ['id' => $segundo, 'comanda' => 'NO', 'pension' => 'Sin pensión', 'vegetariano' => '1'],
            ],
        ];
        $url = route('calendarios.asignadas.store');
        $this->post($url, $datos)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())
            ->get(route('calendarios.asignadas'))
            ->assertOk()
            ->assertSee('data-target="#asignarModal"', false)
            ->assertSee('action="'.$url.'"', false)
            ->assertSee('id="tablaPasajerosAsignacion"', false)
            ->assertSee('id="buscarPasajerosAsignacion"', false)
            ->assertSee("iniciarBusquedaPasajeros('buscarPasajerosAsignacion'", false)
            ->assertSee('name="pension_actual"', false)
            ->assertSee('Ana Perez - 111')
            ->assertSee('Luis Perez');
        $this->post($url, $datos)->assertSessionHasNoErrors()
            ->assertRedirect(route('calendarios.asignadas'));
        $this->assertDatabaseCount('reservas', 1);
        $this->assertDatabaseCount('asignadas', 3);
        foreach ([$primero, $segundo] as $pasajero) {
            $this->assertDatabaseHas('asignadas', [
                'habitacion_id' => $habitacion, 'pasajero_id' => $pasajero, 'reserva_id' => $reserva->id,
                'estado' => 'Confirmada', 'checkin' => '2026-11-10', 'checkout' => '2026-11-11',
            ]);
        }
        $this->assertDatabaseHas('asignadas', [
            'reserva_id' => $reserva->id, 'pasajero_id' => $primero, 'pension' => 'Completa',
            'celiaco' => true, 'vegetariano' => false, 'diabetico' => true,
        ]);
        $this->assertDatabaseHas('asignadas', [
            'reserva_id' => $reserva->id, 'pasajero_id' => $segundo, 'pension' => 'Sin pensión',
            'celiaco' => false, 'vegetariano' => true, 'diabetico' => false,
        ]);
        $this->assertDatabaseHas('pasajeros', ['id' => $primero, 'usaComanda' => true]);
        $this->assertDatabaseHas('pasajeros', ['id' => $segundo, 'usaComanda' => false]);
        $this->assertDatabaseHas('reservas', ['id' => $reserva->id, 'detalle' => 'Ana Perez - 111']);
    }

    public function test_asignar_rechaza_duplicados_exceso_de_plazas_y_reservas_no_habilitadas(): void
    {
        $habitacion = $this->habitacion(1, 1);
        $titular = $this->pasajero('Ana', '111', null);
        $nuevo = $this->pasajero('Luis', '222', null);
        $reserva = Reserva::create([
            'habitacion_id' => $habitacion, 'pasajero_id' => $titular,
            'fecha_inicio' => '2026-11-10', 'fecha_fin' => '2026-11-11',
            'detalle' => 'Ana - 111', 'estado' => 'Reservada',
        ]);
        DB::table('asignadas')->insert([
            'habitacion_id' => $habitacion, 'pasajero_id' => $titular, 'reserva_id' => $reserva->id,
            'estado' => 'Reservada', 'checkin' => '2026-11-10', 'checkout' => '2026-11-11',
        ]);
        $datos = [
            'formulario' => 'asignacion', 'reserva_id' => $reserva->id,
            'pasajeros' => [['id' => $nuevo, 'comanda' => 'SI', 'pension' => 'Media']],
        ];
        $this->actingAs(User::factory()->create())
            ->from(route('calendarios.asignadas'))
            ->post(route('calendarios.asignadas.store'), $datos)
            ->assertSessionHasErrors('pasajeros')
            ->assertRedirect(route('calendarios.asignadas'));
        $this->get(route('calendarios.asignadas'))->assertOk()
            ->assertSee('La cantidad de pasajeros supera las plazas')
            ->assertSee("$('#asignarModal').modal('show')", false);
        $datos['pasajeros'][0]['id'] = $titular;
        $this->post(route('calendarios.asignadas.store'), $datos)->assertSessionHasErrors('pasajeros');
        $reserva->update(['estado' => 'Ocupada']);
        $datos['pasajeros'][0]['id'] = $nuevo;
        $this->post(route('calendarios.asignadas.store'), $datos)->assertSessionHasErrors('reserva_id');
        $this->assertDatabaseCount('asignadas', 1);
        $this->assertDatabaseHas('pasajeros', ['id' => $nuevo, 'usaComanda' => false]);
    }

    public function test_asignar_exige_pension_y_valida_preferencias(): void
    {
        $habitacion = $this->habitacion(1);
        $pasajero = $this->pasajero('Ana', '111', null);
        $reserva = Reserva::create([
            'habitacion_id' => $habitacion, 'pasajero_id' => $pasajero,
            'fecha_inicio' => '2026-11-10', 'fecha_fin' => '2026-11-11', 'detalle' => 'Ana', 'estado' => 'Reservada',
        ]);
        $datos = [
            'formulario' => 'asignacion', 'reserva_id' => $reserva->id,
            'pasajeros' => [['id' => $pasajero, 'comanda' => 'SI', 'diabetico' => 'invalido']],
        ];
        $this->actingAs(User::factory()->create())->post(route('calendarios.asignadas.store'), $datos)
            ->assertSessionHasErrors(['pasajeros.0.pension', 'pasajeros.0.diabetico']);
        $this->assertDatabaseCount('asignadas', 0);
    }

    public function test_asignar_admite_menor_de_cinco_anos_sin_consumir_plaza(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 10)->startOfDay());
        $habitacion = $this->habitacion(1, 1);
        $titular = $this->pasajero('Ana', '111', null);
        $menor = $this->pasajero('Luis', '222', '2022-11-11');
        $reserva = Reserva::create([
            'habitacion_id' => $habitacion, 'pasajero_id' => $titular,
            'fecha_inicio' => '2026-11-10', 'fecha_fin' => '2026-11-11',
            'detalle' => 'Ana - 111', 'estado' => 'Reservada',
        ]);
        DB::table('asignadas')->insert([
            'habitacion_id' => $habitacion, 'pasajero_id' => $titular, 'reserva_id' => $reserva->id,
            'estado' => 'Reservada', 'checkin' => '2026-11-10', 'checkout' => '2026-11-11',
        ]);
        $this->actingAs(User::factory()->create())
            ->get(route('calendarios.asignadas'))
            ->assertOk()
            ->assertSee('value="'.$reserva->id.'" data-plazas="1" data-ocupadas="1"', false)
            ->assertSee('id="asignarSeleccion'.$menor.'"', false)
            ->assertSee('id="asignarSeleccion'.$titular.'"', false)
            ->assertSee('data-comanda="NO" data-cuenta-pax="0"', false)
            ->assertSee('data-comanda="NO" data-cuenta-pax="1"', false);
        $this->post(route('calendarios.asignadas.store'), [
            'reserva_id' => $reserva->id, 'pasajeros' => [['id' => $menor, 'comanda' => 'NO', 'pension' => 'Desayuno']],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('asignadas', ['reserva_id' => $reserva->id, 'pasajero_id' => $menor]);
        $this->get(route('calendarios.asignadas'))
            ->assertOk()
            ->assertSee('value="'.$reserva->id.'" data-plazas="1" data-ocupadas="1"', false);
    }

    public function test_eliminar_asignada_solo_quita_la_fila_seleccionada(): void
    {
        $habitacion = $this->habitacion(1);
        $otraHabitacion = $this->habitacion(2);
        $pasajero = $this->pasajero('Ana Perez', '111', null);
        $datos = [
            'pasajero_id' => $pasajero,
            'fecha_inicio' => '2026-11-10',
            'fecha_fin' => '2026-11-11',
            'detalle' => 'Ana Perez - 111',
            'estado' => 'Reservada',
        ];
        $reserva = Reserva::create($datos + ['habitacion_id' => $habitacion]);
        $otraReserva = Reserva::create($datos + ['habitacion_id' => $otraHabitacion]);
        $asignada = DB::table('asignadas')->insertGetId([
            'habitacion_id' => $habitacion, 'pasajero_id' => $pasajero, 'reserva_id' => $reserva->id,
            'estado' => 'Reservada', 'checkin' => '2026-11-10', 'checkout' => '2026-11-11',
        ]);
        $otraAsignada = DB::table('asignadas')->insertGetId([
            'habitacion_id' => $otraHabitacion, 'pasajero_id' => $pasajero, 'reserva_id' => $otraReserva->id,
            'estado' => 'Reservada', 'checkin' => '2026-11-10', 'checkout' => '2026-11-11',
        ]);
        $url = route('calendarios.asignadas.destroy', $asignada);

        $this->delete($url)->assertRedirect(route('login'));
        $this->assertDatabaseHas('asignadas', ['id' => $asignada]);
        $this->actingAs(User::factory()->create())
            ->get(route('calendarios.asignadas'))
            ->assertOk()
            ->assertSee('action="'.$url.'"', false)
            ->assertSee('name="_method" value="DELETE"', false);
        $this->delete($url)
            ->assertRedirect(route('calendarios.asignadas'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('asignadas', ['id' => $asignada]);
        $this->assertDatabaseHas('asignadas', ['id' => $otraAsignada, 'pasajero_id' => $pasajero]);
        $this->assertDatabaseHas('pasajeros', ['id' => $pasajero]);
        $this->assertDatabaseHas('reservas', ['id' => $reserva->id]);
        $this->assertDatabaseHas('reservas', ['id' => $otraReserva->id]);
        $this->delete($url)->assertNotFound();
    }

    public function test_reserva_actualiza_todos_los_eventos_del_rango_y_solo_la_habitacion_elegida(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 10)->startOfDay());
        $habitacion = $this->habitacion(1, 1);
        $otra = $this->habitacion(2);
        $adulto = $this->pasajero('Ana Perez', '111', '1990-01-01');
        $menor = $this->pasajero('Luis Perez', '222', '2022-11-11');
        $primero = $this->evento($habitacion, '2026-11-10');
        $segundo = $this->evento($habitacion, '2026-11-11');
        $duplicado = $this->evento($habitacion, '2026-11-11');
        $fuera = $this->evento($habitacion, '2026-11-12');
        $otraHabitacion = $this->evento($otra, '2026-11-10');

        $this->actingAs(User::factory()->create())->post(route('calendarios.reservar'), [
            'habitacion_id' => $habitacion, 'fecha_inicio' => '2026-11-10', 'fecha_fin' => '2026-11-11',
            'pasajeros' => [
                'p'.$adulto => ['id' => $adulto, 'comanda' => 'SI', 'pension' => 'Completa'],
                'p'.$menor => ['id' => $menor, 'comanda' => 'NO', 'pension' => 'Media'],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect(route('calendarios.calendario'));

        foreach ([$primero, $segundo, $duplicado] as $id) {
            $this->assertDatabaseHas('calendarios', [
                'id' => $id, 'description' => 'Ana Perez (Comanda: SI), Luis Perez (Comanda: NO)',
                'estado' => 'Reservada', 'color' => '#E38919',
                'habitacion_id' => $habitacion, 'pasajero_id' => $adulto,
            ]);
        }
        foreach ([$fuera, $otraHabitacion] as $id) {
            $this->assertDatabaseHas('calendarios', ['id' => $id, 'estado' => 'Disponible', 'description' => 'Original']);
        }
        $this->assertDatabaseCount('calendarios', 5);
        $this->assertDatabaseCount('reservas', 1);
        $this->assertDatabaseHas('reservas', [
            'habitacion_id' => $habitacion,
            'pasajero_id' => $adulto,
            'fecha_inicio' => '2026-11-10',
            'fecha_fin' => '2026-11-11',
            'detalle' => 'Ana Perez - 111',
            'estado' => 'Reservada',
        ]);
    }

    public function test_rechaza_reserva_sin_pasajeros_o_con_datos_invalidos(): void
    {
        $habitacion = $this->habitacion(1);
        $evento = $this->evento($habitacion, '2026-11-10');
        $datos = ['habitacion_id' => $habitacion, 'fecha_inicio' => '2026-11-10', 'fecha_fin' => '2026-11-10'];
        $usuario = User::factory()->create();

        $this->actingAs($usuario)->post(route('calendarios.reservar'), $datos)
            ->assertSessionHasErrors('pasajeros');
        $this->actingAs($usuario)->post(route('calendarios.reservar'), $datos + [
            'pasajeros' => [['id' => 99999, 'comanda' => 'INVALIDO']],
        ])->assertSessionHasErrors(['pasajeros.0.id', 'pasajeros.0.comanda']);
        $this->assertDatabaseHas('calendarios', ['id' => $evento, 'estado' => 'Disponible']);
        $this->assertDatabaseCount('reservas', 0);
    }

    public function test_reserva_guarda_asignaciones_para_todos_los_pasajeros_temporales(): void
    {
        $habitacion = $this->habitacion(1);
        $primero = $this->pasajero('Ana Perez', '111', null);
        $segundo = $this->pasajero('Luis Perez', '222', null);
        $evento = $this->evento($habitacion, '2026-11-10');

        $this->actingAs(User::factory()->create())->post(route('calendarios.reservar'), [
            'habitacion_id' => $habitacion,
            'fecha_inicio' => '2026-11-10',
            'fecha_fin' => '2026-11-10',
            'pasajeros' => [
                'p'.$primero => ['id' => $primero, 'comanda' => 'SI', 'pension' => 'Completa'],
                'p'.$segundo => ['id' => $segundo, 'comanda' => 'NO', 'pension' => 'Completa'],
            ],
        ])->assertSessionHasNoErrors();

        $reserva = Reserva::firstOrFail();
        $this->assertDatabaseHas('reservas', ['id' => $reserva->id, 'cochera' => false]);
        $descripcion = 'Ana Perez (Comanda: SI), Luis Perez (Comanda: NO)';
        $this->assertSame('Ana Perez - 111', $reserva->detalle);
        $this->assertDatabaseCount('asignadas', 2);
        foreach ([$primero, $segundo] as $pasajeroId) {
            $this->assertDatabaseHas('asignadas', [
                'habitacion_id' => $habitacion,
                'pasajero_id' => $pasajeroId,
                'reserva_id' => $reserva->id,
                'estado' => 'Reservada',
                'checkin' => '2026-11-10',
                'checkout' => '2026-11-10',
                'pension' => 'Completa',
                'celiaco' => false,
                'vegetariano' => false,
                'diabetico' => false,
            ]);
        }
        $this->assertDatabaseHas('calendarios', [
            'id' => $evento,
            'description' => $descripcion,
            'estado' => 'Reservada',
        ]);

        $this->patch(route('reservas.cambiar-estado', $reserva), ['estado' => 'Confirmada'])
            ->assertRedirect(route('calendarios.index'))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('reservas', [
            'id' => $reserva->id,
            'detalle' => 'Ana Perez - 111',
            'estado' => 'Confirmada',
        ]);
        $this->assertDatabaseHas('calendarios', [
            'id' => $evento,
            'description' => $descripcion,
            'estado' => 'Confirmada',
        ]);
    }

    public function test_reserva_guarda_pension_y_dietas_por_pasajero_y_cochera_por_reserva(): void
    {
        $habitacion = $this->habitacion(1);
        $primero = $this->pasajero('Ana Perez', '111', null);
        $segundo = $this->pasajero('Luis Perez', '222', null);
        $this->evento($habitacion, '2026-11-10');
        $this->actingAs(User::factory()->create())->post(route('calendarios.reservar'), [
            'habitacion_id' => $habitacion, 'fecha_inicio' => '2026-11-10', 'fecha_fin' => '2026-11-10',
            'cochera' => '1',
            'pasajeros' => [
                ['id' => $primero, 'comanda' => 'SI', 'pension' => 'Completa', 'celiaco' => '1', 'vegetariano' => '0', 'diabetico' => '1'],
                ['id' => $segundo, 'comanda' => 'NO', 'pension' => 'Media', 'celiaco' => '0', 'vegetariano' => '1', 'diabetico' => '0'],
            ],
        ])->assertSessionHasNoErrors();

        $reserva = Reserva::firstOrFail();
        $this->assertDatabaseHas('reservas', ['id' => $reserva->id, 'cochera' => true]);
        $this->assertDatabaseHas('asignadas', [
            'reserva_id' => $reserva->id, 'pasajero_id' => $primero,
            'pension' => 'Completa', 'celiaco' => true, 'vegetariano' => false, 'diabetico' => true,
        ]);
        $this->assertDatabaseHas('asignadas', [
            'reserva_id' => $reserva->id, 'pasajero_id' => $segundo,
            'pension' => 'Media', 'celiaco' => false, 'vegetariano' => true, 'diabetico' => false,
        ]);
        $asignadas = $this->get(route('calendarios.asignadas'))->assertOk()
            ->assertSeeText('Pensión')->assertSeeText('Celíaco')->assertSeeText('Vegetariano')->assertSeeText('Diabético')
            ->assertSeeText('Completa')->assertSeeText('Media');
        $this->assertSame(3, substr_count($asignadas->getContent(), '<td style="text-align: center;"><span class="badge badge-success">SI</span></td>'));
        $this->assertSame(3, substr_count($asignadas->getContent(), '<td style="text-align: center;"> No </td>'));
        $this->get(route('calendarios.index'))->assertOk()->assertSeeText('Cochera')
            ->assertSee('class="bi bi-car-front text-success" role="img" aria-label="Tiene cochera"', false);
    }

    public function test_reserva_acepta_preferencia_de_formulario_anterior(): void
    {
        $habitacion = $this->habitacion(1);
        $pasajero = $this->pasajero('Ana', '111', null);
        $this->evento($habitacion, '2026-11-10');
        $this->actingAs(User::factory()->create())->post(route('calendarios.reservar'), [
            'habitacion_id' => $habitacion, 'fecha_inicio' => '2026-11-10', 'fecha_fin' => '2026-11-10',
            'pasajeros' => [['id' => $pasajero, 'comanda' => 'SI', 'pension' => 'Completa', 'vegano' => '1']],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('asignadas', ['pasajero_id' => $pasajero, 'vegetariano' => true, 'diabetico' => false]);
    }

    public function test_migracion_conserva_los_valores_de_vegano_y_agrega_diabetico(): void
    {
        [$reserva, , $habitacion, $pasajero] = $this->crearReservaConEventos();
        $migracion = require database_path('migrations/2026_12_16_193000_rename_vegano_and_add_diabetico_to_asignadas_table.php');
        $migracion->down();
        $id = DB::table('asignadas')->insertGetId([
            'habitacion_id' => $habitacion, 'reserva_id' => $reserva->id, 'pasajero_id' => $pasajero,
            'estado' => 'Reservada', 'checkin' => '2026-11-10', 'checkout' => '2026-11-11', 'vegano' => true,
        ]);
        $migracion->up();
        $this->assertDatabaseHas('asignadas', ['id' => $id, 'vegetariano' => true, 'diabetico' => false]);
    }

    public function test_puede_reservar_un_pasajero_sin_pension(): void
    {
        $habitacion = $this->habitacion(1);
        $pasajero = $this->pasajero('Ana', '111', null);
        $this->evento($habitacion, '2026-11-10');
        $this->actingAs(User::factory()->create())
            ->get(route('calendarios.calendario'))
            ->assertOk()->assertSee('<option value="Sin pensión"', false);
        $this->post(route('calendarios.reservar'), [
            'habitacion_id' => $habitacion, 'fecha_inicio' => '2026-11-10', 'fecha_fin' => '2026-11-10',
            'pasajeros' => [['id' => $pasajero, 'comanda' => 'SI', 'pension' => 'Sin pensión']],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('asignadas', ['pasajero_id' => $pasajero, 'pension' => 'Sin pensión']);
        $this->get(route('calendarios.asignadas'))->assertOk()->assertSeeText('Sin pensión');
    }

    public function test_rechaza_reserva_si_un_pasajero_no_tiene_pension(): void
    {
        $habitacion = $this->habitacion(1);
        $primero = $this->pasajero('Ana', '111', null);
        $segundo = $this->pasajero('Luis', '222', null);
        $evento = $this->evento($habitacion, '2026-11-10');
        $datos = [
            'habitacion_id' => $habitacion, 'fecha_inicio' => '2026-11-10', 'fecha_fin' => '2026-11-10',
            'pasajeros' => [
                ['id' => $primero, 'comanda' => 'SI', 'pension' => 'Completa'],
                ['id' => $segundo, 'comanda' => 'NO'],
            ],
        ];
        $this->actingAs(User::factory()->create())->post(route('calendarios.reservar'), $datos)
            ->assertSessionHasErrors('pasajeros.1.pension');
        $datos['pasajeros'][1]['pension'] = '';
        $this->post(route('calendarios.reservar'), $datos)->assertSessionHasErrors('pasajeros.1.pension');
        $this->assertDatabaseCount('reservas', 0);
        $this->assertDatabaseHas('calendarios', ['id' => $evento, 'estado' => 'Disponible']);
    }

    public function test_rechaza_preferencias_de_reserva_invalidas(): void
    {
        $habitacion = $this->habitacion(1);
        $pasajero = $this->pasajero('Ana', '111', null);
        $this->evento($habitacion, '2026-11-10');
        $this->actingAs(User::factory()->create())->post(route('calendarios.reservar'), [
            'habitacion_id' => $habitacion, 'fecha_inicio' => '2026-11-10', 'fecha_fin' => '2026-11-10',
            'cochera' => 'otro',
            'pasajeros' => [['id' => $pasajero, 'comanda' => 'SI', 'pension' => 'Otra', 'celiaco' => 'otro', 'vegetariano' => 'otro', 'diabetico' => 'otro']],
        ])->assertSessionHasErrors(['cochera', 'pasajeros.0.pension', 'pasajeros.0.celiaco', 'pasajeros.0.vegetariano', 'pasajeros.0.diabetico']);
        $this->assertDatabaseCount('reservas', 0);
    }

    public function test_rechaza_rango_incompleto_o_ya_reservado_sin_modificar_eventos(): void
    {
        $habitacion = $this->habitacion(1);
        $pasajero = $this->pasajero('Ana', '111', null);
        $primero = $this->evento($habitacion, '2026-11-10');
        $datos = [
            'habitacion_id' => $habitacion, 'fecha_inicio' => '2026-11-10', 'fecha_fin' => '2026-11-11',
            'pasajeros' => [['id' => $pasajero, 'comanda' => 'SI', 'pension' => 'Completa']],
        ];
        $usuario = User::factory()->create();

        $this->actingAs($usuario)->post(route('calendarios.reservar'), $datos)->assertSessionHasErrors('fecha_inicio');
        $reservada = $this->evento($habitacion, '2026-11-11', 'Reservada');
        $this->actingAs($usuario)->post(route('calendarios.reservar'), $datos)->assertSessionHasErrors('fecha_inicio');
        $this->assertDatabaseHas('calendarios', ['id' => $primero, 'estado' => 'Disponible', 'description' => 'Original']);
        $this->assertDatabaseHas('calendarios', ['id' => $reservada, 'estado' => 'Reservada', 'description' => 'Original']);
        $this->assertDatabaseCount('reservas', 0);
    }

    public function test_rechaza_exceso_de_plazas_y_cuenta_a_quien_cumple_cinco_anos(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 10)->startOfDay());
        $habitacion = $this->habitacion(1, 1);
        $adulto = $this->pasajero('Ana', '111', null);
        $cinco = $this->pasajero('Luis', '222', '2021-11-10');
        $evento = $this->evento($habitacion, '2026-11-10');
        $this->actingAs(User::factory()->create())->post(route('calendarios.reservar'), [
            'habitacion_id' => $habitacion, 'fecha_inicio' => '2026-11-10', 'fecha_fin' => '2026-11-10',
            'pasajeros' => [['id' => $adulto, 'comanda' => 'SI', 'pension' => 'Completa'], ['id' => $cinco, 'comanda' => 'NO', 'pension' => 'Media']],
        ])->assertSessionHasErrors('pasajeros');
        $this->assertDatabaseHas('calendarios', ['id' => $evento, 'estado' => 'Disponible']);
        $this->assertDatabaseCount('reservas', 0);
    }

    public function test_detalle_usa_el_primer_pasajero_y_conserva_la_descripcion_completa_del_calendario(): void
    {
        $habitacion = $this->habitacion(1, 3);
        $pasajeros = [];
        $nombres = [];
        $primerNombre = '';
        for ($i = 1; $i <= 3; $i++) {
            $nombre = str_repeat((string) $i, 95);
            $id = $this->pasajero($nombre, (string) $i, null);
            $pasajeros[] = ['id' => $id, 'comanda' => 'SI', 'pension' => 'Completa'];
            $nombres[] = $nombre.' (Comanda: SI)';
            if ($i === 1) {
                $primerNombre = $nombre;
            }
        }
        $evento = $this->evento($habitacion, '2026-11-10');
        $this->actingAs(User::factory()->create())->post(route('calendarios.reservar'), [
            'habitacion_id' => $habitacion, 'fecha_inicio' => '2026-11-10', 'fecha_fin' => '2026-11-10',
            'pasajeros' => $pasajeros,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('reservas', 1);
        $this->assertDatabaseHas('reservas', ['detalle' => $primerNombre.' - 1']);
        $this->assertDatabaseHas('calendarios', [
            'id' => $evento,
            'description' => implode(', ', $nombres),
        ]);
    }

    public function test_fallo_al_guardar_reserva_revierte_cambios_del_calendario(): void
    {
        $habitacion = $this->habitacion(1);
        $pasajero = $this->pasajero('Ana', '111', null);
        $evento = $this->evento($habitacion, '2026-11-10');
        Reserva::creating(function () {
            throw new \RuntimeException('Error de prueba al guardar reserva');
        });

        try {
            $this->actingAs(User::factory()->create())->post(route('calendarios.reservar'), [
                'habitacion_id' => $habitacion, 'fecha_inicio' => '2026-11-10', 'fecha_fin' => '2026-11-10',
                'pasajeros' => [['id' => $pasajero, 'comanda' => 'SI', 'pension' => 'Completa']],
            ])->assertStatus(500);
        } finally {
            Reserva::flushEventListeners();
        }

        $this->assertDatabaseHas('calendarios', [
            'id' => $evento, 'estado' => 'Disponible', 'description' => 'Original',
            'color' => '#0CB371', 'pasajero_id' => null,
        ]);
        $this->assertDatabaseCount('reservas', 0);
    }

    public function test_modal_muestra_tabla_de_pasajeros_con_documento_y_datos_para_asignarlos(): void
    {
        Carbon::setTestNow('2026-12-15 12:00:00');
        $adulto = $this->pasajero('Ana <Test>', '111', '1990-01-01');
        $menor = $this->pasajero('Luis', '222', '2024-01-01');

        $this->actingAs(User::factory()->create())->get(route('calendarios.calendario'))
            ->assertOk()
            ->assertSee('id="tablaSeleccionPasajeros"', false)
            ->assertSee('id="buscarPasajeros"', false)
            ->assertSeeInOrder(['<th>Apellido y nombre</th>', '<th>Documento</th>', '<th>Acción</th>'], false)
            ->assertSee('value="'.$adulto.'"', false)
            ->assertSee('Ana &lt;Test&gt;', false)
            ->assertSee('aria-label="Seleccionar Ana &lt;Test&gt;, documento 111"', false)
            ->assertSeeInOrder(['id="seleccionPasajero'.$adulto.'"', 'Ana &lt;Test&gt;', '>111</td>', 'href="'.route('pasajeros.edit', ['id' => $adulto, 'origen' => 'calendario']).'"'], false)
            ->assertSee('aria-label="Editar Ana &lt;Test&gt;, documento 111"', false)
            ->assertSee('onclick="return guardarModalParaEditarPasajero()"', false)
            ->assertSee('data-cuenta-pax="0"', false)
            ->assertSee('value="'.$menor.'"', false)
            ->assertSee('>222</td>', false)
            ->assertDontSee('<select class="form-control" id="ocupacion_pasajero_id">', false);
        Carbon::setTestNow();
    }

    public function test_modal_oculta_edicion_de_pasajeros_sin_permiso(): void
    {
        $pasajero = $this->pasajero('Ana', '111', null);
        $usuario = User::factory()->create();
        DB::table('user_menu_access')->insert(['user_id' => $usuario->id, 'menu_key' => 'calendarios.calendario']);

        $this->be($usuario)->get(route('calendarios.calendario'))
            ->assertOk()
            ->assertSee('aria-label="Seleccionar Ana, documento 111"', false)
            ->assertDontSee('href="'.route('pasajeros.edit', ['id' => $pasajero, 'origen' => 'calendario']).'"', false);
        $this->get(route('pasajeros.edit', $pasajero))->assertForbidden();
    }

    public function test_la_pantalla_recupera_datos_del_modal_si_la_reserva_falla(): void
    {
        $habitacion = $this->habitacion(1);
        $pasajero = $this->pasajero('Ana', '111', null);
        $usuario = User::factory()->create();
        $datos = [
            'formulario' => 'reserva', 'habitacion_id' => $habitacion,
            'fecha_inicio' => '2026-11-10', 'fecha_fin' => '2026-11-11',
            'cochera' => '1', 'pension_actual' => 'Media', 'vegetariano_actual' => '1', 'diabetico_actual' => '1',
            'pasajeros' => ['p'.$pasajero => ['id' => $pasajero, 'comanda' => 'SI', 'pension' => 'Completa', 'celiaco' => '1']],
        ];

        $this->actingAs($usuario)->from(route('calendarios.calendario'))
            ->post(route('calendarios.reservar'), $datos)
            ->assertSessionHasErrors('fecha_inicio')
            ->assertRedirect(route('calendarios.calendario'));
        $this->get(route('calendarios.calendario'))
            ->assertOk()
            ->assertSeeText('Vegetariano')
            ->assertSeeText('Diabético')
            ->assertSee('La habitación no está disponible en todas las fechas seleccionadas.')
            ->assertSee('Object.values({"p'.$pasajero.'":{"id":'.$pasajero.',"comanda":"SI","pension":"Completa","celiaco":"1"}})', false)
            ->assertSee('<option value="Media" selected>Media</option>', false)
            ->assertSee('name="vegetariano_actual" value="1" checked', false)
            ->assertSee('name="diabetico_actual" value="1" checked', false)
            ->assertSee('name="cochera" value="1" checked', false);
    }
}
