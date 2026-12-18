<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CalendarioDisponibilidadTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\WithFullMenuAccess;

    public function test_form_restores_required_description_after_validation_error(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['_old_input' => ['estado' => 'No Disponible', 'descripcion' => 'Mantenimiento']])
            ->get(route('calendarios.disponibilidad'))
            ->assertOk()
            ->assertSee('<div class="col-md-3" id="descripcion-grupo" >', false)
            ->assertSee('required >Mantenimiento</textarea>', false);
    }

    public function test_disponibilidad_is_saved_without_a_passenger(): void
    {
        $user = User::factory()->create();
        $habitacionId = DB::table('habitaciones')->insertGetId([
            'numero' => '99',
            'tipo' => 'Habitación',
            'estado' => 'Disponible',
            'plazas' => 2,
            'matri' => 1,
            'simple' => 0,
            'venta' => true,
        ]);

        $response = $this->actingAs($user)->post(route('calendarios.store'), [
            'habitacion_id' => $habitacionId,
            'estado' => 'Disponible',
            'fecha_inicio' => '2026-11-01',
            'fecha_fin' => '2026-11-03',
        ]);

        $response->assertRedirect(route('calendarios.disponibilidad'));
        $this->assertDatabaseCount('calendarios', 3);
        $this->assertDatabaseHas('calendarios', [
            'habitacion_id' => $habitacionId,
            'pasajero_id' => null,
            'estado' => 'Disponible',
            'color' => '#0CB371',
            'start' => '2026-11-01 00:00:00',
            'end' => '2026-11-01 23:59:59',
        ]);
        $this->assertDatabaseHas('calendarios', [
            'habitacion_id' => $habitacionId,
            'estado' => 'Disponible',
            'start' => '2026-11-02 00:00:00',
            'end' => '2026-11-02 23:59:59',
        ]);
        $this->assertDatabaseHas('calendarios', [
            'habitacion_id' => $habitacionId,
            'estado' => 'Disponible',
            'start' => '2026-11-03 00:00:00',
            'end' => '2026-11-03 23:59:59',
        ]);
    }

    public function test_genera_disponibilidad_a_partir_del_17_de_enero_de_2027(): void
    {
        $usuario = User::factory()->create();
        $habitacion = DB::table('habitaciones')->insertGetId([
            'numero' => '95', 'tipo' => 'Habitación', 'estado' => 'Disponible',
            'plazas' => 2, 'matri' => 1, 'simple' => 0, 'venta' => true,
        ]);

        $this->actingAs($usuario)->post(route('calendarios.store'), [
            'habitacion_id' => $habitacion,
            'estado' => 'Disponible',
            'fecha_inicio' => '2027-01-17',
            'fecha_fin' => '2027-01-19',
        ])->assertRedirect(route('calendarios.disponibilidad'))->assertSessionHasNoErrors();

        $this->assertDatabaseCount('calendarios', 3);
        foreach (['17', '18', '19'] as $dia) {
            $this->assertDatabaseHas('calendarios', [
                'habitacion_id' => $habitacion,
                'start' => "2027-01-{$dia} 00:00:00",
                'estado' => 'Disponible',
            ]);
        }
    }

    public function test_no_disponible_requires_a_description_and_saves_it_for_each_day(): void
    {
        $user = User::factory()->create();
        $habitacionId = DB::table('habitaciones')->insertGetId([
            'numero' => '97',
            'tipo' => 'Habitación',
            'estado' => 'Disponible',
            'plazas' => 2,
            'matri' => 1,
            'simple' => 0,
            'venta' => true,
        ]);
        $datos = [
            'habitacion_id' => $habitacionId,
            'estado' => 'No Disponible',
            'fecha_inicio' => '2026-11-01',
            'fecha_fin' => '2026-11-03',
        ];

        foreach ([null, '', '   ', ['texto']] as $descripcion) {
            $this->actingAs($user)
                ->post(route('calendarios.store'), $datos + ['descripcion' => $descripcion])
                ->assertSessionHasErrors('descripcion');
        }
        $this->assertDatabaseCount('calendarios', 0);

        $this->actingAs($user)
            ->post(route('calendarios.store'), $datos + ['descripcion' => 'Mantenimiento'])
            ->assertRedirect(route('calendarios.disponibilidad'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('calendarios', 3);
        foreach (['01', '02', '03'] as $dia) {
            $this->assertDatabaseHas('calendarios', [
                'habitacion_id' => $habitacionId,
                'estado' => 'No Disponible',
                'description' => 'Mantenimiento',
                'color' => '#E687DA',
                'start' => "2026-11-{$dia} 00:00:00",
            ]);
        }

        DB::table('calendarios')->where('habitacion_id', $habitacionId)->update(['color' => '#0CB371']);

        $this->actingAs($user)
            ->get(route('calendarios.calendario'))
            ->assertOk()
            ->assertViewHas('calendario', function ($eventos) {
                return $eventos->count() === 3
                    && $eventos->every(fn ($evento) => $evento->color === '#E687DA');
            });
        $this->assertDatabaseHas('calendarios', [
            'habitacion_id' => $habitacionId,
            'estado' => 'No Disponible',
            'color' => '#0CB371',
        ]);
    }

    public function test_other_states_do_not_save_a_description(): void
    {
        $user = User::factory()->create();
        $habitacionId = DB::table('habitaciones')->insertGetId([
            'numero' => '96',
            'tipo' => 'Habitación',
            'estado' => 'Disponible',
            'plazas' => 2,
            'matri' => 1,
            'simple' => 0,
            'venta' => true,
        ]);

        foreach (['Disponible', 'Reservada', 'Ocupada'] as $estado) {
            $this->actingAs($user)->post(route('calendarios.store'), [
                'habitacion_id' => $habitacionId,
                'estado' => $estado,
                'fecha_inicio' => '2026-11-01',
                'fecha_fin' => '2026-11-01',
                'descripcion' => 'No debe guardarse',
            ])->assertSessionHasNoErrors();

            $this->assertDatabaseHas('calendarios', [
                'habitacion_id' => $habitacionId,
                'estado' => $estado,
                'description' => '',
            ]);
            $this->assertDatabaseCount('calendarios', 1);
        }
    }

    public function test_sobrescribe_dias_existentes_y_crea_solo_los_faltantes(): void
    {
        $usuario = User::factory()->create();
        $habitacion = DB::table('habitaciones')->insertGetId([
            'numero' => '03', 'tipo' => 'Habitación', 'estado' => 'Disponible',
            'plazas' => 2, 'matri' => 1, 'simple' => 0, 'venta' => true,
        ]);
        foreach (['2026-11-01', '2026-11-02', '2026-11-02', '2026-11-04'] as $fecha) {
            DB::table('calendarios')->insert([
                'habitacion_id' => $habitacion, 'title' => 'Habitación', 'description' => '',
                'start' => $fecha.' 00:00:00', 'end' => $fecha.' 23:59:59',
                'estado' => 'Disponible', 'color' => '#0CB371',
            ]);
        }
        $otraHabitacion = DB::table('habitaciones')->insertGetId([
            'numero' => '04', 'tipo' => 'Habitación', 'estado' => 'Disponible',
            'plazas' => 2, 'matri' => 1, 'simple' => 0, 'venta' => true,
        ]);
        $otroEvento = DB::table('calendarios')->insertGetId([
            'habitacion_id' => $otraHabitacion, 'title' => 'Otra habitación', 'description' => '',
            'start' => '2026-11-02 00:00:00', 'end' => '2026-11-02 23:59:59',
            'estado' => 'Disponible', 'color' => '#0CB371',
        ]);
        $datos = [
            'habitacion_id' => $habitacion, 'fecha_inicio' => '2026-11-02', 'fecha_fin' => '2026-11-03',
            'estado' => 'No Disponible', 'descripcion' => 'Mantenimiento',
        ];
        $this->actingAs($usuario)->post(route('calendarios.store'), $datos)->assertSessionHasNoErrors();
        $this->post(route('calendarios.store'), $datos)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('calendarios', 6);
        $this->assertSame(2, DB::table('calendarios')->where('habitacion_id', $habitacion)->whereDate('start', '2026-11-02')
            ->where('estado', 'No Disponible')->where('description', 'Mantenimiento')->where('color', '#E687DA')->count());
        $this->assertDatabaseHas('calendarios', ['id' => $otroEvento, 'estado' => 'Disponible', 'color' => '#0CB371']);
        $this->assertDatabaseHas('calendarios', [
            'habitacion_id' => $habitacion, 'start' => '2026-11-03 00:00:00',
            'estado' => 'No Disponible', 'description' => 'Mantenimiento',
        ]);
        foreach (['2026-11-01', '2026-11-04'] as $fecha) {
            $this->assertDatabaseHas('calendarios', ['start' => $fecha.' 00:00:00', 'estado' => 'Disponible']);
        }
        $datos['estado'] = 'Disponible';
        $this->post(route('calendarios.store'), $datos)->assertSessionHasNoErrors();
        $this->assertSame(3, DB::table('calendarios')->where('habitacion_id', $habitacion)
            ->whereBetween('start', ['2026-11-02', '2026-11-03 23:59:59'])
            ->where('estado', 'Disponible')->where('description', '')->where('color', '#0CB371')->count());
    }

    public function test_cancela_solo_reservas_completas_y_sin_comandas_abiertas(): void
    {
        $usuario = User::factory()->create();
        $habitacion = DB::table('habitaciones')->insertGetId([
            'numero' => '03', 'tipo' => 'Habitación', 'estado' => 'Disponible',
            'plazas' => 2, 'matri' => 1, 'simple' => 0, 'venta' => true,
        ]);
        $localidad = DB::table('localidades')->insertGetId([
            'id_prov' => '06', 'provincia' => 'Buenos Aires',
            'id_local' => '06001', 'localidad' => 'La Plata', 'cod_postal' => '1900',
        ]);
        $pasajero = DB::table('pasajeros')->insertGetId([
            'tipoDocumento' => 'DNI', 'documento' => '12345678', 'apelyNombre' => 'Prueba',
            'telefono' => '123', 'direccion' => 'Calle 1', 'cod_postal_id' => $localidad,
            'fecha_creacion' => now(), 'fecha_actualizacion' => now(),
        ]);
        $reserva = DB::table('reservas')->insertGetId([
            'habitacion_id' => $habitacion, 'pasajero_id' => $pasajero, 'estado' => 'Ocupada',
            'fecha_inicio' => '2026-11-01', 'fecha_fin' => '2026-11-03', 'detalle' => 'Reserva',
        ]);
        DB::table('asignadas')->insert([
            'habitacion_id' => $habitacion, 'pasajero_id' => $pasajero, 'reserva_id' => $reserva,
            'estado' => 'Ocupada', 'checkin' => '2026-11-01', 'checkout' => '2026-11-03',
        ]);
        foreach (['2026-11-01', '2026-11-02', '2026-11-03'] as $fecha) {
            DB::table('calendarios')->insert([
                'habitacion_id' => $habitacion, 'pasajero_id' => $pasajero, 'title' => 'Habitación',
                'description' => 'Reserva', 'start' => $fecha.' 00:00:00', 'end' => $fecha.' 23:59:59',
                'estado' => 'Ocupada', 'color' => '#B82E27',
            ]);
        }
        $datos = [
            'habitacion_id' => $habitacion, 'fecha_inicio' => '2026-11-02', 'fecha_fin' => '2026-11-04',
            'estado' => 'No Disponible', 'descripcion' => 'Mantenimiento',
        ];
        $this->actingAs($usuario)->post(route('calendarios.store'), array_merge($datos, [
            'estado' => 'Ocupada', 'fecha_fin' => '2026-11-03',
        ]))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('reservas', ['id' => $reserva, 'estado' => 'Ocupada']);
        $this->assertDatabaseHas('asignadas', ['reserva_id' => $reserva]);
        $this->assertDatabaseHas('calendarios', [
            'habitacion_id' => $habitacion, 'start' => '2026-11-02 00:00:00',
            'estado' => 'Ocupada', 'pasajero_id' => $pasajero, 'description' => 'Reserva',
        ]);
        $this->actingAs($usuario)->from(route('calendarios.disponibilidad'))
            ->post(route('calendarios.store'), $datos)->assertSessionHasErrors('fecha_inicio');
        $this->assertDatabaseHas('reservas', ['id' => $reserva, 'estado' => 'Ocupada']);
        $this->assertDatabaseHas('asignadas', ['reserva_id' => $reserva]);
        $this->assertDatabaseCount('calendarios', 3);

        $sinPermiso = User::factory()->create();
        DB::table('user_menu_access')->insert(['user_id' => $sinPermiso->id, 'menu_key' => 'calendarios.disponibilidad']);
        $datos['fecha_inicio'] = '2026-11-01';
        $this->be($sinPermiso)->post(route('calendarios.store'), $datos)
            ->assertSessionHasErrors(['fecha_inicio' => 'Necesita permiso para administrar reservas antes de cancelar una reserva de este período.']);
        $this->assertDatabaseHas('reservas', ['id' => $reserva]);
        $this->assertDatabaseHas('asignadas', ['reserva_id' => $reserva]);
        $this->actingAs($usuario);

        $rubro = DB::table('rubros')->insertGetId([
            'nombre' => 'Rubro', 'tipo' => 'Gasto', 'fecha_creacion' => now(), 'fecha_actualizacion' => now(),
        ]);
        $subrubro = DB::table('subrubros')->insertGetId([
            'rubro_id' => $rubro, 'nombre' => 'Subrubro', 'fecha_creacion' => now(), 'fecha_actualizacion' => now(),
        ]);
        $articulo = DB::table('articulos')->insertGetId([
            'subrubro_id' => $subrubro, 'nombre' => 'Agua', 'fecha_creacion' => now(), 'fecha_actualizacion' => now(),
        ]);
        $comanda = DB::table('comandas')->insertGetId([
            'articulo_id' => $articulo, 'pasajero_id' => $pasajero, 'user_id' => $usuario->id,
            'fecha' => now(), 'habitacion' => '03', 'puntoVenta' => 'Bar',
            'cantidad' => 1, 'precio' => 10, 'total' => 10, 'estado' => 'Abierta',
            'fecha_creacion' => now(), 'fecha_actualizacion' => now(),
        ]);
        $datos['fecha_inicio'] = '2026-11-01';
        $this->post(route('calendarios.store'), $datos)->assertSessionHasErrors('fecha_inicio');
        $this->assertDatabaseHas('reservas', ['id' => $reserva, 'estado' => 'Ocupada']);
        $this->assertDatabaseHas('asignadas', ['reserva_id' => $reserva]);
        $this->assertDatabaseCount('calendarios', 3);

        DB::table('comandas')->where('id', $comanda)->update(['estado' => 'Cerrada']);
        $this->post(route('calendarios.store'), $datos)->assertRedirect(route('calendarios.disponibilidad'))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('reservas', ['id' => $reserva]);
        $this->assertDatabaseMissing('asignadas', ['reserva_id' => $reserva]);
        $this->assertSame(4, DB::table('calendarios')->where('habitacion_id', $habitacion)
            ->where('estado', 'No Disponible')->whereNull('pasajero_id')->where('description', 'Mantenimiento')->count());

        $otraReserva = DB::table('reservas')->insertGetId([
            'habitacion_id' => $habitacion, 'pasajero_id' => $pasajero, 'estado' => 'Ocupada',
            'fecha_inicio' => '2026-11-06', 'fecha_fin' => '2026-11-06', 'detalle' => 'Otra reserva',
        ]);
        DB::table('asignadas')->insert([
            'habitacion_id' => $habitacion, 'pasajero_id' => $pasajero, 'reserva_id' => $otraReserva,
            'estado' => 'Ocupada', 'checkin' => '2026-11-06', 'checkout' => '2026-11-06',
        ]);
        DB::table('calendarios')->insert([
            'habitacion_id' => $habitacion, 'pasajero_id' => $pasajero, 'title' => 'Habitación',
            'description' => 'Otra reserva', 'start' => '2026-11-06 00:00:00',
            'end' => '2026-11-06 23:59:59', 'estado' => 'Ocupada', 'color' => '#B82E27',
        ]);
        $this->post(route('calendarios.store'), array_merge($datos, [
            'fecha_inicio' => '2026-11-06', 'fecha_fin' => '2026-11-06', 'estado' => 'Reservada',
        ]))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('reservas', ['id' => $otraReserva]);
        $this->assertDatabaseMissing('asignadas', ['reserva_id' => $otraReserva]);
        $this->assertDatabaseHas('calendarios', [
            'start' => '2026-11-06 00:00:00', 'estado' => 'Reservada',
            'color' => '#D2E014', 'pasajero_id' => null,
        ]);

        $eventoSinReserva = DB::table('calendarios')->insertGetId([
            'habitacion_id' => $habitacion, 'pasajero_id' => $pasajero, 'title' => 'Habitación',
            'description' => 'Ocupación sin reserva', 'start' => '2026-11-05 00:00:00',
            'end' => '2026-11-05 23:59:59', 'estado' => 'Ocupada', 'color' => '#B82E27',
        ]);
        $this->post(route('calendarios.store'), array_merge($datos, [
            'fecha_inicio' => '2026-11-05', 'fecha_fin' => '2026-11-05',
        ]))->assertSessionHasErrors('fecha_inicio');
        $this->assertDatabaseHas('calendarios', [
            'id' => $eventoSinReserva, 'estado' => 'Ocupada', 'pasajero_id' => $pasajero,
        ]);
    }

    public function test_calendar_opens_occupancy_form_for_rooms_and_saves_selected_dates(): void
    {
        $user = User::factory()->create();
        $habitacionId = DB::table('habitaciones')->insertGetId([
            'numero' => '98',
            'tipo' => 'Habitación',
            'estado' => 'Disponible',
            'plazas' => 2,
            'matri' => 1,
            'simple' => 0,
            'venta' => true,
        ]);

        $this->actingAs($user)
            ->get(route('calendarios.calendario'))
            ->assertOk()
            ->assertViewIs('admin.calendarios.calendario')
            ->assertSee('<option value="Liberada">Liberada</option>', false)
            ->assertSee('background-color: #A69F9F;', false)
            ->assertSee('aria-label="Referencias de estados"', false)
            ->assertSee('background-color: #0CB371;', false)
            ->assertSee('background-color: #E687DA;', false)
            ->assertSee('No Disponible')
            ->assertSee('background-color: #D2E014;', false)
            ->assertSee('background-color: #F29727;', false)
            ->assertSee('background-color: #B82E27;', false)
            ->assertSee('Cargar fechas de ocupación')
            ->assertSee('ocupacion_fecha_inicio')
            ->assertSee("new Option('Seleccione una habitación', '')", false)
            ->assertSee('habitacionesFiltradasActuales.forEach(habitacion => {', false)
            ->assertSee('const idsHabitacionesFiltradas = new Set(eventosFiltrados.map(evento => (', false)
            ->assertSee('idsHabitacionesFiltradas.has(String(habitacion.id))', false)
            ->assertDontSee("document.querySelectorAll('#habitacionesResultadosBody tr')", false)
            ->assertDontSee('events: eventosCalendario', false);

        $this->actingAs($user)
            ->post(route('calendarios.store'), [
                'origen' => 'calendario',
                'habitacion_id' => $habitacionId,
                'estado' => 'Ocupada',
                'fecha_inicio' => '2026-11-05',
                'fecha_fin' => '2026-11-08',
            ])
            ->assertRedirect(route('calendarios.calendario'));

        $this->assertDatabaseCount('calendarios', 4);
        $this->assertDatabaseHas('calendarios', [
            'habitacion_id' => $habitacionId,
            'estado' => 'Ocupada',
            'start' => '2026-11-05 00:00:00',
            'end' => '2026-11-05 23:59:59',
        ]);
        $this->assertDatabaseHas('calendarios', [
            'habitacion_id' => $habitacionId,
            'estado' => 'Ocupada',
            'start' => '2026-11-08 00:00:00',
            'end' => '2026-11-08 23:59:59',
        ]);
    }
}
