<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CajaIndexTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\WithFullMenuAccess;

    public function test_lista_todos_los_registros_de_caja_con_fechas_importes_y_usuario(): void
    {
        $usuario = User::factory()->create(['name' => 'Operador de caja']);
        foreach ([
            ['10', '1234.56', '0.10', '10.00', '1244.66'],
            ['20', '0.00', '2000.00', '0.00', '2000.00'],
        ] as [$habitacion, $efectivo, $transferencia, $tarjeta, $total]) {
            DB::table('cajas')->insert([
                'checkin' => '2026-11-19',
                'checkout' => '2026-11-24',
                'habitacion' => $habitacion,
                'efectivo' => $efectivo,
                'transferencia' => $transferencia,
                'tarjeta' => $tarjeta,
                'total' => $total,
                'user_id' => $usuario->id,
                'created_at' => '2026-11-24 18:20:30',
                'updated_at' => '2026-11-24 18:30:45',
            ]);
        }

        $this->actingAs($usuario)->get('/admin/caja')->assertOk()
            ->assertViewIs('admin.caja.index')
            ->assertViewHas('cajas', fn ($cajas) => $cajas->count() === 2)
            ->assertSee('id="tablaCaja"', false)
            ->assertSee("order: [[1, 'asc'], [3, 'asc']]", false)
            ->assertSee('return data.columnVersion === 3;', false)
            ->assertSeeInOrder(['<th>Usuario</th>', '<th>Fecha de registro</th>', '<th>Última actualización</th>'], false)
            ->assertSee('data-order="2026-11-19"', false)
            ->assertSee('19/11/2026')
            ->assertSee('24/11/2026 18:20:30')
            ->assertSee('24/11/2026 18:30:45')
            ->assertSee('1,234.56')
            ->assertSee('1,244.66')
            ->assertSee('2,000.00')
            ->assertSee('Operador de caja');
    }

    public function test_muestra_integrantes_asignados_a_la_habitacion_durante_las_fechas_de_caja(): void
    {
        $usuario = User::factory()->create();
        $habitaciones = [];
        foreach (['10', '20'] as $numero) {
            $habitaciones[$numero] = DB::table('habitaciones')->insertGetId([
                'numero' => $numero, 'tipo' => 'Habitación', 'estado' => 'Ocupada',
                'plazas' => 4, 'matri' => 1, 'simple' => 0, 'venta' => true,
            ]);
        }
        $localidad = DB::table('localidades')->insertGetId([
            'id_prov' => '06', 'provincia' => 'Buenos Aires',
            'id_local' => '123', 'localidad' => 'La Plata', 'cod_postal' => '1900',
        ]);
        $pasajeros = [];
        foreach (['Ana', 'Luis <prueba>', 'Eva', 'Otro'] as $indice => $nombre) {
            $pasajeros[$nombre] = DB::table('pasajeros')->insertGetId([
                'tipoDocumento' => 'DNI', 'documento' => (string) (100 + $indice),
                'apelyNombre' => $nombre, 'telefono' => '123', 'direccion' => 'Calle 1',
                'cod_postal_id' => $localidad, 'fecha_creacion' => now(), 'fecha_actualizacion' => now(),
            ]);
        }
        $reservas = [];
        foreach ($habitaciones as $numero => $habitacion) {
            $reservas[$numero] = DB::table('reservas')->insertGetId([
                'habitacion_id' => $habitacion, 'pasajero_id' => $pasajeros['Ana'], 'estado' => 'Ocupada',
                'fecha_inicio' => '2026-11-01', 'fecha_fin' => '2026-11-30',
                'detalle' => 'Reserva', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        foreach ([
            ['10', 'Ana', '2026-11-10', '2026-11-19'],
            ['10', 'Ana', '2026-11-19', '2026-11-20'],
            ['10', 'Luis <prueba>', '2026-11-24', '2026-11-25'],
            ['10', 'Eva', '2026-11-26', '2026-11-30'],
            ['20', 'Otro', '2026-11-19', '2026-11-24'],
        ] as [$habitacion, $nombre, $checkin, $checkout]) {
            DB::table('asignadas')->insert([
                'habitacion_id' => $habitaciones[$habitacion], 'pasajero_id' => $pasajeros[$nombre],
                'reserva_id' => $reservas[$habitacion], 'estado' => 'Ocupada',
                'checkin' => $checkin, 'checkout' => $checkout,
            ]);
        }
        $ids = [];
        foreach ([
            ['10', '2026-11-19', '2026-11-24'],
            ['10', '2026-11-25', '2026-11-30'],
            ['10', '2026-12-01', '2026-12-02'],
            ['20', '2026-11-19', '2026-11-24'],
        ] as [$habitacion, $checkin, $checkout]) {
            $ids[] = DB::table('cajas')->insertGetId([
                'checkin' => $checkin, 'checkout' => $checkout, 'habitacion' => $habitacion,
                'efectivo' => 10, 'transferencia' => 0, 'tarjeta' => 0, 'total' => 10,
                'user_id' => $usuario->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->actingAs($usuario)->get(route('caja.index'))
            ->assertOk()
            ->assertViewHas('cajas', function ($cajas) use ($ids) {
                $porId = $cajas->keyBy('id');
                return $porId[$ids[0]]->integrantes === ['Ana', 'Luis <prueba>']
                    && $porId[$ids[1]]->integrantes === ['Eva', 'Luis <prueba>']
                    && $porId[$ids[2]]->integrantes === []
                    && $porId[$ids[3]]->integrantes === ['Otro'];
            })
            ->assertSeeText('Integrantes de la habitación')
            ->assertSee('Ana, Luis &lt;prueba&gt;', false)
            ->assertSeeText('Sin asignaciones registradas');
    }

    public function test_listado_vacio_y_acceso_requiere_autenticacion(): void
    {
        $this->get(route('caja.index'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('caja.index'))
            ->assertOk()->assertViewHas('cajas', fn ($cajas) => $cajas->isEmpty());
    }

    public function test_menu_caja_es_un_enlace_y_no_un_formulario_post(): void
    {
        $response = $this->actingAs(User::factory()->create())->get(route('caja.index'))->assertOk();
        $url = preg_quote(route('caja.index'), '/');

        $this->assertMatchesRegularExpression('/<a\b[^>]*href="'.$url.'"[^>]*>/', $response->getContent());
        $response->assertDontSee('<form action="'.route('caja.index').'" method="POST">', false);
        $this->assertSame(1, substr_count($response->getContent(), 'id="sidebar-logout"'));
    }

    public function test_control_se_puede_marcar_y_revertir_de_forma_persistente(): void
    {
        $usuario = $this->usuarioConRol('Contador');
        $datos = [
            'checkin' => '2026-11-19', 'checkout' => '2026-11-24', 'habitacion' => '10',
            'efectivo' => 10, 'transferencia' => 0, 'tarjeta' => 0, 'total' => 10,
            'user_id' => $usuario->id, 'created_at' => now(), 'updated_at' => now(),
        ];
        $id = DB::table('cajas')->insertGetId($datos);
        $otroId = DB::table('cajas')->insertGetId($datos);
        $this->assertDatabaseHas('cajas', ['id' => $id, 'controlado' => false]);

        $this->actingAs($usuario)->get(route('caja.index'))->assertOk()
            ->assertSee('btn btn-danger btn-sm')->assertSee('Sin Controlar');
        $this->patch(route('caja.control', $id), ['controlado' => '1'])
            ->assertRedirect(route('caja.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('cajas', ['id' => $id, 'controlado' => true]);
        $this->assertDatabaseHas('cajas', ['id' => $otroId, 'controlado' => false]);
        $this->get(route('caja.index'))->assertOk()
            ->assertSee('btn btn-success btn-sm')->assertSee('Controlado')
            ->assertSee('<tr class="caja-controlada">', false);
        $this->assertSame(1, substr_count($this->get(route('caja.index'))->getContent(), 'class="caja-controlada"'));
        $this->patch(route('caja.control', $id), ['controlado' => '0'])
            ->assertRedirect(route('caja.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('cajas', ['id' => $id, 'controlado' => false]);
        $this->get(route('caja.index'))->assertSee('btn btn-danger btn-sm')->assertSee('Sin Controlar');
    }

    public function test_control_requiere_autenticacion_y_rechaza_valores_invalidos(): void
    {
        $usuario = $this->usuarioConRol('Auditor');
        $id = DB::table('cajas')->insertGetId([
            'checkin' => '2026-11-19', 'checkout' => '2026-11-24', 'habitacion' => '10',
            'efectivo' => 10, 'transferencia' => 0, 'tarjeta' => 0, 'total' => 10,
            'user_id' => $usuario->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->patch(route('caja.control', $id), ['controlado' => '1'])->assertRedirect(route('login'));
        $this->actingAs($usuario)->patch(route('caja.control', $id), ['controlado' => 'otro'])
            ->assertSessionHasErrors('controlado');
        $this->patch(route('caja.control', 999999), ['controlado' => '1'])->assertNotFound();
        $this->assertDatabaseHas('cajas', ['id' => $id, 'controlado' => false]);
    }

    public function test_control_solo_esta_disponible_para_administrador_auditor_y_contador(): void
    {
        $usuario = $this->usuarioConRol('Recepcionista');
        $id = DB::table('cajas')->insertGetId([
            'checkin' => '2026-11-19', 'checkout' => '2026-11-24', 'habitacion' => '10',
            'efectivo' => 10, 'transferencia' => 0, 'tarjeta' => 0, 'total' => 10,
            'user_id' => $usuario->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($usuario)->get(route('caja.index'))->assertOk()
            ->assertDontSee('Sin Controlar')->assertDontSee('btn btn-danger btn-sm');
        $this->patch(route('caja.control', $id), ['controlado' => '1'])->assertForbidden();
        $this->assertDatabaseHas('cajas', ['id' => $id, 'controlado' => false]);
    }

    private function usuarioConRol(string $rol): User
    {
        Role::findOrCreate($rol, 'web');
        $usuario = User::factory()->create();
        $usuario->assignRole($rol);

        return $usuario;
    }
}
