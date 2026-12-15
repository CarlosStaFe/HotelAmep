<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UsuariosConectadosTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\WithFullMenuAccess;

    public function test_muestra_sesiones_no_vencidas_con_su_usuario_y_ip(): void
    {
        config(['session.driver' => 'database', 'session.lifetime' => 120]);
        $this->travelTo(Carbon::parse('2026-11-24 20:00:00'));
        $usuario = User::factory()->create(['name' => 'Operador conectado']);
        $sesiones = [
            ['activa1', $usuario->id, '192.0.2.1', now()->subMinutes(1)->timestamp],
            ['activa2', $usuario->id, '2001:db8::1', now()->subMinutes(120)->timestamp],
            ['vencida', $usuario->id, '192.0.2.2', now()->subMinutes(120)->subSecond()->timestamp],
            ['invitado', null, '192.0.2.3', now()->timestamp],
            ['huerfana', 999999, '192.0.2.4', now()->timestamp],
        ];
        foreach ($sesiones as [$id, $userId, $ip, $actividad]) {
            DB::table('sessions')->insert([
                'id' => $id,
                'user_id' => $userId,
                'ip_address' => $ip,
                'payload' => 'informacion privada',
                'last_activity' => $actividad,
            ]);
        }

        $this->actingAs($usuario)->get(route('usuarios.conectados'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertViewHas('sesiones', fn ($sesiones) => $sesiones->count() === 2
                && $sesiones->first()->usuario->login_count === 0)
            ->assertSee('Operador conectado')
            ->assertSee('Ingresos al sistema')
            ->assertSee('Fecha última conexión')
            ->assertSee('Hora última conexión')
            ->assertSee('Nunca')
            ->assertSee('192.0.2.1')
            ->assertSee('2001:db8::1')
            ->assertSee('24/11/2026 19:59:00')
            ->assertDontSee('192.0.2.2')
            ->assertDontSee('192.0.2.3')
            ->assertDontSee('192.0.2.4')
            ->assertDontSee('informacion privada');
    }

    public function test_requiere_autenticacion(): void
    {
        $this->get(route('usuarios.conectados'))->assertRedirect(route('login'));
    }

    public function test_una_sesion_real_aparece_tras_iniciar_y_desaparece_al_cerrar_sesion(): void
    {
        config(['session.driver' => 'database']);
        $usuario = User::factory()->create(['name' => 'Usuario de prueba', 'activo' => true]);
        DB::table('user_menu_access')->insert(['user_id' => $usuario->id, 'menu_key' => 'usuarios.conectados']);
        $login = $this->post(route('login'), ['email' => $usuario->email, 'password' => 'password'])
            ->assertRedirect('/home');
        $cookie = $login->getCookie(config('session.cookie'), false);
        $this->assertNotNull($cookie);
        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());

        $this->assertDatabaseHas('sessions', ['user_id' => $usuario->id, 'ip_address' => '127.0.0.1']);
        $ultimoIngreso = $usuario->fresh()->last_login_at;
        $this->assertNotNull($ultimoIngreso);
        $ultimoIngreso = $ultimoIngreso->timezone(config('app.timezone'));
        $this->get(route('usuarios.conectados'))->assertOk()
            ->assertSee('Usuario de prueba')->assertSee('Ingresos al sistema')->assertSee('127.0.0.1')
            ->assertSee('<td class="text-right">1</td>', false)
            ->assertSee('<td data-order="'.$ultimoIngreso->format('Y-m-d').'">'.$ultimoIngreso->format('d/m/Y').'</td>', false)
            ->assertSee('<td data-order="'.$ultimoIngreso->format('H:i:s').'">'.$ultimoIngreso->format('H:i:s').'</td>', false);
        $this->assertDatabaseHas('users', ['id' => $usuario->id, 'login_count' => 1]);

        $this->post(route('logout'))->assertRedirect('/');
        $this->assertDatabaseMissing('sessions', ['user_id' => $usuario->id]);
        $this->post(route('login'), ['email' => $usuario->email, 'password' => 'password'])
            ->assertRedirect('/home');
        $this->assertDatabaseHas('users', ['id' => $usuario->id, 'login_count' => 2]);
        $this->assertNotNull($usuario->fresh()->last_login_at);
    }

    public function test_informa_cuando_el_driver_no_es_de_base_de_datos(): void
    {
        config(['session.driver' => 'array']);

        $this->actingAs(User::factory()->create())->get(route('usuarios.conectados'))
            ->assertStatus(503)
            ->assertSee('El listado requiere que las sesiones se almacenen en la base de datos.');
    }

    public function test_administrador_cierra_solo_la_sesion_elegida_sin_exponer_identificadores(): void
    {
        config(['session.driver' => 'database']);
        Role::findOrCreate('Administrador', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('Administrador');
        $usuario = User::factory()->create(['remember_token' => 'token-anterior']);
        foreach (['sesion-privada-1', 'sesion-privada-2'] as $id) {
            DB::table('sessions')->insert([
                'id' => $id, 'user_id' => $usuario->id, 'ip_address' => '192.0.2.1',
                'payload' => 'privado', 'last_activity' => now()->timestamp,
            ]);
        }
        $referencia = hash_hmac('sha256', 'sesion-privada-1', config('app.key'));
        $this->actingAs($admin)->get(route('usuarios.conectados'))->assertOk()
            ->assertSee('Cerrar sesión')->assertSee($referencia)
            ->assertDontSee('sesion-privada-1')->assertDontSee('sesion-privada-2');
        $this->delete(route('usuarios.conectados.cerrar', $usuario), ['referencia' => $referencia])
            ->assertRedirect(route('usuarios.conectados'))->assertSessionHas('success');
        $this->assertDatabaseMissing('sessions', ['id' => 'sesion-privada-1']);
        $this->assertDatabaseHas('sessions', ['id' => 'sesion-privada-2']);
        $this->assertNotSame('token-anterior', $usuario->fresh()->getRememberToken());
        $this->delete(route('usuarios.conectados.cerrar', $usuario), ['referencia' => $referencia])
            ->assertSessionHas('error');
    }

    public function test_usuario_no_administrador_no_puede_cerrar_sesiones(): void
    {
        config(['session.driver' => 'database']);
        $usuario = User::factory()->create();
        $otro = User::factory()->create();
        DB::table('user_menu_access')->insert(['user_id' => $usuario->id, 'menu_key' => 'usuarios.conectados']);
        DB::table('sessions')->insert([
            'id' => 'sesion-privada', 'user_id' => $otro->id, 'ip_address' => '192.0.2.1',
            'payload' => 'privado', 'last_activity' => now()->timestamp,
        ]);
        $this->be($usuario)->get(route('usuarios.conectados'))->assertOk()->assertDontSee('Cerrar sesión');
        $this->delete(route('usuarios.conectados.cerrar', $otro), [
            'referencia' => hash_hmac('sha256', 'sesion-privada', config('app.key')),
        ])->assertForbidden();
        $this->assertDatabaseHas('sessions', ['id' => 'sesion-privada']);
    }

    public function test_cierre_remoto_invalida_sesion_y_cookie_recordar(): void
    {
        config(['session.driver' => 'database']);
        Role::findOrCreate('Administrador', 'web');
        $usuario = User::factory()->create(['activo' => true]);
        $login = $this->post(route('login'), [
            'email' => $usuario->email, 'password' => 'password', 'remember' => '1',
        ])->assertRedirect('/home');
        $cookie = $login->getCookie(config('session.cookie'), false);
        $recaller = $login->getCookie(Auth::guard()->getRecallerName(), false);
        $this->assertNotNull($cookie);
        $this->assertNotNull($recaller);
        $id = DB::table('sessions')->where('user_id', $usuario->id)->value('id');
        $this->assertNotNull($id);

        $admin = User::factory()->create();
        $admin->assignRole('Administrador');
        $this->actingAs($admin)->delete(route('usuarios.conectados.cerrar', $usuario), [
            'referencia' => hash_hmac('sha256', $id, config('app.key')),
        ])->assertRedirect(route('usuarios.conectados'))->assertSessionHas('success');
        $this->assertDatabaseMissing('sessions', ['id' => $id]);

        Auth::forgetGuards();
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
        $this->withUnencryptedCookie($recaller->getName(), $recaller->getValue());
        $this->get(route('admin.index'))->assertRedirect(route('login'));
    }

    public function test_rechaza_referencias_invalidas_y_driver_no_admitido(): void
    {
        Role::findOrCreate('Administrador', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('Administrador');
        $usuario = User::factory()->create();
        $this->actingAs($admin);
        config(['session.driver' => 'database']);
        $this->delete(route('usuarios.conectados.cerrar', $usuario), ['referencia' => 'invalida'])
            ->assertSessionHasErrors('referencia');
        config(['session.driver' => 'array']);
        $this->delete(route('usuarios.conectados.cerrar', $usuario), ['referencia' => str_repeat('a', 64)])
            ->assertStatus(503);
    }

    public function test_no_cierra_otra_sesion_con_referencia_equivocada_o_vencida(): void
    {
        config(['session.driver' => 'database', 'session.lifetime' => 120]);
        Role::findOrCreate('Administrador', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('Administrador');
        $usuario = User::factory()->create(['remember_token' => 'token-original']);
        $otro = User::factory()->create();
        foreach ([['activa', $usuario->id, now()->timestamp], ['vencida', $usuario->id, now()->subMinutes(121)->timestamp]] as [$id, $userId, $actividad]) {
            DB::table('sessions')->insert([
                'id' => $id, 'user_id' => $userId, 'payload' => 'privado', 'last_activity' => $actividad,
            ]);
        }
        $this->actingAs($admin);
        $this->delete(route('usuarios.conectados.cerrar', $otro), [
            'referencia' => hash_hmac('sha256', 'activa', config('app.key')),
        ])->assertSessionHas('error');
        $this->delete(route('usuarios.conectados.cerrar', $usuario), [
            'referencia' => hash_hmac('sha256', 'vencida', config('app.key')),
        ])->assertSessionHas('error');
        $this->assertDatabaseHas('sessions', ['id' => 'activa', 'user_id' => $usuario->id]);
        $this->assertSame('token-original', $usuario->fresh()->getRememberToken());
    }

    public function test_administrador_puede_cerrar_su_propia_sesion(): void
    {
        config(['session.driver' => 'database']);
        Role::findOrCreate('Administrador', 'web');
        $admin = User::factory()->create(['activo' => true]);
        $admin->assignRole('Administrador');
        $login = $this->post(route('login'), [
            'email' => $admin->email, 'password' => 'password', 'remember' => '1',
        ])->assertRedirect('/home');
        $cookie = $login->getCookie(config('session.cookie'), false);
        $recaller = $login->getCookie(Auth::guard()->getRecallerName(), false);
        $id = DB::table('sessions')->where('user_id', $admin->id)->value('id');
        $this->assertNotNull($id);
        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
        $this->delete(route('usuarios.conectados.cerrar', $admin), [
            'referencia' => hash_hmac('sha256', $id, config('app.key')),
        ])->assertRedirect(route('login'))->assertSessionHas('status', 'Su sesión fue cerrada.');
        $this->assertDatabaseMissing('sessions', ['id' => $id]);
        $this->assertGuest();
        Auth::forgetGuards();
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
        $this->withUnencryptedCookie($recaller->getName(), $recaller->getValue());
        $this->get(route('admin.index'))->assertRedirect(route('login'));
    }
}
