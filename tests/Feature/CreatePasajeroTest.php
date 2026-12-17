<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CreatePasajeroTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\WithFullMenuAccess;

    public function test_listado_no_consulta_pasajeros_hasta_recibir_una_busqueda(): void
    {
        $usuario = User::factory()->create();
        $consultasPasajeros = [];
        DB::listen(function ($consulta) use (&$consultasPasajeros) {
            if (preg_match('/\bfrom\s+["`]?pasajeros\b/i', $consulta->sql)) {
                $consultasPasajeros[] = $consulta->sql;
            }
        });

        $this->actingAs($usuario)->get(route('pasajeros.index'))->assertOk()
            ->assertDontSee('Perez Juan');
        $this->getJson(route('pasajeros.buscar', ['q' => '   ']))->assertOk()->assertExactJson([]);
        $this->assertSame([], $consultasPasajeros);
    }

    public function test_busqueda_de_pasajeros_filtra_campos_y_requiere_permiso(): void
    {
        $localidad = DB::table('localidades')->insertGetId([
            'id_prov' => '06', 'provincia' => 'Buenos Aires',
            'id_local' => '06001', 'localidad' => 'La Plata', 'cod_postal' => '1900',
        ]);
        foreach ([
            ['Perez Juan', '12345678', 'juan@example.test'],
            ['Lopez Ana', '87654321', 'ana@example.test'],
        ] as [$nombre, $documento, $email]) {
            DB::table('pasajeros')->insert([
                'tipoDocumento' => 'DNI', 'documento' => $documento, 'apelyNombre' => $nombre,
                'telefono' => '123', 'direccion' => 'Calle 1', 'email' => $email,
                'cod_postal_id' => $localidad, 'usaComanda' => true,
                'fecha_creacion' => now(), 'fecha_actualizacion' => now(),
            ]);
        }
        $this->be(User::factory()->create())->getJson(route('pasajeros.buscar', ['q' => 'Perez']))
            ->assertForbidden();
        $this->actingAs(User::factory()->create());
        $this->getJson(route('pasajeros.buscar', ['q' => 'perez 1234']))->assertOk()
            ->assertJsonCount(1)->assertJsonFragment(['apelyNombre' => 'Perez Juan']);
        $this->getJson(route('pasajeros.buscar', ['q' => '87654321']))->assertOk()
            ->assertJsonCount(1)->assertJsonFragment(['apelyNombre' => 'Lopez Ana']);
        $this->getJson(route('pasajeros.buscar', ['q' => 'sin coincidencia']))->assertOk()->assertExactJson([]);
        $this->getJson(route('pasajeros.buscar', ['q' => '%']))->assertOk()->assertExactJson([]);
        $this->getJson(route('pasajeros.buscar', ['q' => str_repeat('a', 101)]))->assertUnprocessable();
    }

    public function test_passenger_edit_form_loads_existing_location(): void
    {
        $user = User::factory()->create();
        $localidadId = DB::table('localidades')->insertGetId([
            'id_prov' => '06',
            'provincia' => 'BUENOS AIRES',
            'id_local' => '06001',
            'localidad' => 'La Plata',
            'cod_postal' => '1900',
        ]);
        $pasajeroId = DB::table('pasajeros')->insertGetId([
            'tipoDocumento' => 'DNI',
            'documento' => '12345678',
            'apelyNombre' => 'Perez Juan',
            'fechaNacimiento' => '1990-02-15',
            'telefono' => '2215551234',
            'direccion' => 'Calle 1 123',
            'cod_postal_id' => $localidadId,
            'email' => 'juan.perez@example.com',
            'usaComanda' => true,
            'fecha_creacion' => now(),
            'fecha_actualizacion' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('pasajeros.edit', $pasajeroId))
            ->assertOk()
            ->assertSee('Perez Juan')
            ->assertSee('value="1990-02-15"', false)
            ->assertSee('id="cod_postal_id" name="cod_postal_id"', false)
            ->assertSee('const oldProvincia = "06";', false)
            ->assertSee('const oldLocalidad = "06001";', false)
            ->assertSee('const oldCodPostal = '.$localidadId.';', false);

        $this->actingAs($user)
            ->put(route('pasajeros.update', $pasajeroId), [
                'tipoDocumento' => 'DNI',
                'documento' => '12345678',
                'apelyNombre' => 'Perez Juan',
                'fechaNacimiento' => '1991-04-12',
                'telefono' => '2215551234',
                'direccion' => 'Calle 1 123',
                'cod_postal_id' => $localidadId,
                'email' => 'juan.perez@example.com',
                'usaComanda' => '1',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('pasajeros.index'));

        $this->assertDatabaseHas('pasajeros', [
            'id' => $pasajeroId,
            'cod_postal_id' => $localidadId,
            'fechaNacimiento' => '1991-04-12',
        ]);

        $this->actingAs($user)
            ->get(route('pasajeros.edit', $pasajeroId))
            ->assertOk()
            ->assertSee('value="1991-04-12"', false);

        $this->actingAs($user)
            ->get(route('pasajeros.show', $pasajeroId))
            ->assertOk()
            ->assertSee('value="1991-04-12"', false);

        $this->put(route('pasajeros.update', $pasajeroId), [
            'tipoDocumento' => 'DNI', 'documento' => '12345678', 'apelyNombre' => 'Perez Juan',
            'usaComanda' => '1', 'fechaNacimiento' => '', 'telefono' => '', 'direccion' => '',
            'cod_postal_id' => '', 'email' => '',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pasajeros', [
            'id' => $pasajeroId, 'fechaNacimiento' => null, 'telefono' => null,
            'direccion' => null, 'cod_postal_id' => null, 'email' => null,
        ]);
        $this->get(route('pasajeros.edit', $pasajeroId))->assertOk();
    }

    public function test_editar_desde_calendario_vuelve_al_modal_al_guardar_o_cancelar(): void
    {
        $usuario = User::factory()->create();
        $pasajero = DB::table('pasajeros')->insertGetId([
            'tipoDocumento' => 'DNI', 'documento' => '12345678', 'apelyNombre' => 'Ana',
            'usaComanda' => true, 'fecha_creacion' => now(), 'fecha_actualizacion' => now(),
        ]);
        $editar = route('pasajeros.edit', ['id' => $pasajero, 'origen' => 'calendario']);
        $volver = route('calendarios.calendario', ['volver_modal' => '1']);
        $this->actingAs($usuario)->get($editar)->assertOk()
            ->assertSee('name="origen" value="calendario"', false)
            ->assertSee('href="'.$volver.'"', false);
        $this->from($editar)->put(route('pasajeros.update', $pasajero), [
            'origen' => 'calendario', 'tipoDocumento' => 'DNI',
            'documento' => '', 'apelyNombre' => 'Ana', 'usaComanda' => '1',
        ])->assertSessionHasErrors('documento')->assertRedirect($editar);
        $this->get($editar)->assertOk()->assertSee('name="origen" value="calendario"', false)
            ->assertSee('href="'.$volver.'"', false);
        $this->put(route('pasajeros.update', $pasajero), [
            'origen' => 'calendario', 'tipoDocumento' => 'DNI',
            'documento' => '12345678', 'apelyNombre' => 'Ana actualizada', 'usaComanda' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect($volver);
        $this->assertDatabaseHas('pasajeros', ['id' => $pasajero, 'apelyNombre' => 'Ana actualizada']);
        $this->get($volver)->assertOk()->assertSee('restaurarModalTrasEditarPasajero();', false)
            ->assertSee('Ana actualizada');
    }

    public function test_editar_desde_asignadas_vuelve_al_modal_al_guardar_o_cancelar(): void
    {
        $pasajero = DB::table('pasajeros')->insertGetId([
            'tipoDocumento' => 'DNI', 'documento' => '12345678', 'apelyNombre' => 'Ana',
            'usaComanda' => true, 'fecha_creacion' => now(), 'fecha_actualizacion' => now(),
        ]);
        $editar = route('pasajeros.edit', ['id' => $pasajero, 'origen' => 'asignadas']);
        $volver = route('calendarios.asignadas', ['volver_modal' => '1']);
        $this->actingAs(User::factory()->create())->get($editar)->assertOk()
            ->assertSee('name="origen" value="asignadas"', false)->assertSee('href="'.$volver.'"', false);
        $this->from($editar)->put(route('pasajeros.update', $pasajero), [
            'origen' => 'asignadas', 'tipoDocumento' => 'DNI', 'documento' => '', 'apelyNombre' => 'Ana', 'usaComanda' => '1',
        ])->assertSessionHasErrors('documento')->assertRedirect($editar);
        $this->get($editar)->assertOk()->assertSee('name="origen" value="asignadas"', false)->assertSee('href="'.$volver.'"', false);
        $this->put(route('pasajeros.update', $pasajero), [
            'origen' => 'asignadas', 'tipoDocumento' => 'DNI', 'documento' => '12345678',
            'apelyNombre' => 'Ana actualizada', 'usaComanda' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect($volver);
        $this->get($volver)->assertOk()->assertSee('restaurarAsignacionTrasEditar();', false)->assertSee('Ana actualizada');
    }

    public function test_passenger_can_be_created_from_form_data(): void
    {
        $user = User::factory()->create();

        $localidadId = DB::table('localidades')->insertGetId([
            'id_prov' => '06',
            'provincia' => 'BUENOS AIRES',
            'id_local' => '06001',
            'localidad' => 'La Plata',
            'cod_postal' => '1900',
        ]);

        $response = $this->actingAs($user)->post('/admin/pasajeros/create', [
            'tipoDocumento' => 'DNI',
            'documento' => '12345678',
            'apelyNombre' => 'Perez Juan',
            'fechaNacimiento' => '1985-06-20',
            'telefono' => '2215551234',
            'direccion' => 'Calle 1 123',
            'cod_postal_id' => $localidadId,
            'email' => 'juan.perez@example.com',
            'usaComanda' => '1',
        ]);

        $response->assertRedirect('/admin/pasajeros/index');
        $this->assertDatabaseHas('pasajeros', [
            'tipoDocumento' => 'DNI',
            'documento' => '12345678',
            'apelyNombre' => 'Perez Juan',
            'fechaNacimiento' => '1985-06-20',
            'telefono' => '2215551234',
            'email' => 'juan.perez@example.com',
            'direccion' => 'Calle 1 123',
            'usaComanda' => true,
            'cod_postal_id' => $localidadId,
        ]);
    }

    public function test_pasajero_puede_crearse_y_actualizarse_solo_con_campos_obligatorios(): void
    {
        $user = User::factory()->create();
        $datos = [
            'tipoDocumento' => 'DNI', 'documento' => '12345678',
            'apelyNombre' => 'Perez Juan', 'usaComanda' => '0',
        ];
        $this->actingAs($user)->post(route('pasajeros.store'), $datos)
            ->assertRedirect(route('pasajeros.index'))->assertSessionHasNoErrors();
        $pasajero = DB::table('pasajeros')->where('documento', '12345678')->first();
        $this->assertNotNull($pasajero);
        foreach (['fechaNacimiento', 'telefono', 'email', 'direccion', 'cod_postal_id'] as $campo) {
            $this->assertNull($pasajero->$campo);
        }
        $this->get(route('pasajeros.edit', $pasajero->id))->assertOk();
        $this->get(route('pasajeros.show', $pasajero->id))->assertOk()->assertSee('N/A');
        $this->put(route('pasajeros.update', $pasajero->id), array_merge($datos, ['apelyNombre' => 'Perez Ana']))
            ->assertRedirect(route('pasajeros.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pasajeros', [
            'id' => $pasajero->id, 'apelyNombre' => 'Perez Ana', 'telefono' => null,
            'direccion' => null, 'cod_postal_id' => null, 'fechaNacimiento' => null, 'email' => null,
        ]);
    }

    public function test_los_formularios_solo_exigen_los_campos_obligatorios(): void
    {
        $usuario = User::factory()->create();
        $pasajero = DB::table('pasajeros')->insertGetId([
            'tipoDocumento' => 'DNI', 'documento' => '12345678', 'apelyNombre' => 'Prueba',
            'usaComanda' => false, 'fecha_creacion' => now(), 'fecha_actualizacion' => now(),
        ]);
        $this->actingAs($usuario);
        foreach ([route('pasajeros.create'), route('pasajeros.edit', $pasajero)] as $ruta) {
            $response = $this->get($ruta)->assertOk();
            $html = new \DOMDocument();
            $html->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($html);
            foreach (['tipoDocumento', 'documento', 'apelyNombre', 'usaComanda'] as $campo) {
                $this->assertTrue($xpath->query('//*[@name="'.$campo.'"]')->item(0)->hasAttribute('required'));
            }
            foreach (['fechaNacimiento', 'telefono', 'email', 'direccion', 'provincia', 'localidad', 'cod_postal_id'] as $campo) {
                $this->assertFalse($xpath->query('//*[@name="'.$campo.'"]')->item(0)->hasAttribute('required'));
            }
        }
    }

    public function test_campos_obligatorios_y_datos_opcionales_invalidos_se_rechazan(): void
    {
        $user = User::factory()->create();
        $localidadId = DB::table('localidades')->insertGetId([
            'id_prov' => '06',
            'provincia' => 'BUENOS AIRES',
            'id_local' => '06001',
            'localidad' => 'La Plata',
            'cod_postal' => '1900',
        ]);
        $datos = [
            'tipoDocumento' => 'DNI',
            'documento' => '12345678',
            'apelyNombre' => 'Perez Juan',
            'telefono' => '2215551234',
            'direccion' => 'Calle 1 123',
            'cod_postal_id' => $localidadId,
            'email' => 'juan.perez@example.com',
            'usaComanda' => '1',
        ];
        $pasajeroId = DB::table('pasajeros')->insertGetId(array_merge($datos, [
            'fechaNacimiento' => '1990-01-01',
            'fecha_creacion' => now(),
            'fecha_actualizacion' => now(),
        ]));

        $this->actingAs($user);
        foreach (['tipoDocumento', 'documento', 'apelyNombre', 'usaComanda'] as $campo) {
            $payload = $datos;
            unset($payload[$campo]);
            $this->post(route('pasajeros.store'), $payload)->assertSessionHasErrors($campo);
            $this->put(route('pasajeros.update', $pasajeroId), $payload)->assertSessionHasErrors($campo);
        }
        foreach (['fechaNacimiento' => '2026-02-30', 'email' => 'invalido', 'cod_postal_id' => 999999] as $campo => $valor) {
            $payload = array_merge($datos, [$campo => $valor]);
            $this->post(route('pasajeros.store'), $payload)->assertSessionHasErrors($campo);
            $this->put(route('pasajeros.update', $pasajeroId), $payload)->assertSessionHasErrors($campo);
        }

        $this->assertDatabaseCount('pasajeros', 1);
        $this->assertDatabaseHas('pasajeros', [
            'id' => $pasajeroId,
            'fechaNacimiento' => '1990-01-01',
        ]);
    }
}
