<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CompraTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\WithFullMenuAccess;

    private function datos(): array
    {
        $now = now();
        $proveedor = DB::table('proveedores')->insertGetId([
            'nombre' => 'Proveedor', 'razonSocial' => 'Proveedor SA', 'cuit' => '20123456789',
            'tipoIva' => 'Exento', 'activo' => true, 'fecha_creacion' => $now, 'fecha_actualizacion' => $now,
        ]);
        $rubro = DB::table('rubros')->insertGetId([
            'nombre' => 'Rubro', 'tipo' => 'Gasto', 'fecha_creacion' => $now, 'fecha_actualizacion' => $now,
        ]);
        $subrubro = DB::table('subrubros')->insertGetId([
            'rubro_id' => $rubro, 'nombre' => 'Subrubro', 'fecha_creacion' => $now, 'fecha_actualizacion' => $now,
        ]);
        $articulos = [];
        foreach (['Agua', 'Jugo'] as $nombre) {
            $articulos[] = DB::table('articulos')->insertGetId([
                'subrubro_id' => $subrubro, 'nombre' => $nombre, 'fecha_creacion' => $now, 'fecha_actualizacion' => $now,
            ]);
        }

        return [$proveedor, $articulos];
    }

    private function encabezado(int $proveedor, array $detalles): array
    {
        return [
            'proveedor_id' => $proveedor, 'fechaCompra' => '2026-11-19', 'tipoCpbte' => 'Factura A',
            'prefijo' => '0001', 'subfijo' => '0000023', 'dias' => '30',
            'estado' => 'Pendiente', 'observacion' => 'Prueba',
            'detalles_json' => json_encode($detalles, JSON_THROW_ON_ERROR),
        ];
    }

    public function test_muestra_compras_en_el_listado_segun_sus_encabezados(): void
    {
        [$proveedor] = $this->datos();
        $compra = DB::table('compras')->insertGetId([
            'proveedor_id' => $proveedor,
            'fechaCpra' => '2026-11-19',
            'tipoCpbte' => 'Factura A',
            'prefijo' => 1,
            'subfijo' => 23,
            'dias' => 30,
            'total' => 1234.56,
            'estado' => 'Pendiente',
            'usuario_id' => 1,
            'created_at' => now(),
            'updated_at' => '2026-11-24 18:20:30',
        ]);
        $compraNoPendiente = DB::table('compras')->insertGetId([
            'proveedor_id' => $proveedor,
            'fechaCpra' => '2026-11-18',
            'tipoCpbte' => 'Factura A',
            'prefijo' => 1,
            'subfijo' => 24,
            'dias' => 0,
            'total' => 100,
            'estado' => 'Contado',
            'usuario_id' => 1,
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('compras.index'))
            ->assertOk()
            ->assertSeeText('Fecha')
            ->assertSee('<td style="text-align: right;" data-order="2026-11-19">19/11/2026</td>', false)
            ->assertSeeText('Nombre')
            ->assertSeeText('Razón Social')
            ->assertSeeText('Factura A')
            ->assertSeeText('PreFijo')
            ->assertSeeText('SubFijo')
            ->assertSeeText('Total')
            ->assertSeeText('Modificado')
            ->assertSee('<td class="text-right" data-order="1234.56">1,234.56</td>', false)
            ->assertSee('<td class="text-right" data-order="2026-11-24 18:20:30">24/11/2026 18:20:30</td>', false)
            ->assertSee('<td style="text-align: right;">1</td>', false)
            ->assertSee('<td style="text-align: right;">23</td>', false)
            ->assertSeeText('Pendiente')
            ->assertSeeText('Proveedor SA')
            ->assertSee('href="'.route('compras.edit', $compra).'"', false)
            ->assertSee('aria-label="Editar compra '.$compra.'"', false)
            ->assertDontSee('href="'.route('compras.edit', $compraNoPendiente).'"', false)
            ->assertSee('href="'.route('compras.show', $compra).'"', false)
            ->assertSee('aria-label="Ver detalle de la compra '.$compra.'"', false);
    }

    public function test_listado_ordena_por_fecha_de_compra_mas_reciente_y_luego_por_numero(): void
    {
        [$proveedor] = $this->datos();
        $base = [
            'proveedor_id' => $proveedor, 'tipoCpbte' => 'Factura A',
            'prefijo' => 1, 'subfijo' => 23, 'dias' => 0, 'total' => 0,
            'estado' => 'Contado', 'usuario_id' => 1,
        ];
        $diciembre = DB::table('compras')->insertGetId($base + ['fechaCpra' => '2026-12-31']);
        $enero = DB::table('compras')->insertGetId($base + ['fechaCpra' => '2027-01-02']);
        $noviembre = DB::table('compras')->insertGetId($base + ['fechaCpra' => '2026-11-15']);
        $mismoDia = DB::table('compras')->insertGetId($base + ['fechaCpra' => '2027-01-02']);

        $this->actingAs(User::factory()->create())->get(route('compras.index'))->assertOk()
            ->assertViewHas('compras', fn ($compras) => $compras->pluck('id')->all() === [$mismoDia, $enero, $diciembre, $noviembre])
            ->assertSee('data-order="2027-01-02">02/01/2027', false)
            ->assertSee('data-order="2026-12-31">31/12/2026', false)
            ->assertSee('"order": [[1, "desc"], [0, "desc"]]', false);
    }

    public function test_listado_permite_filtrar_compras_para_pdf_sin_permiso_de_creacion(): void
    {
        [$proveedor] = $this->datos();
        $usuario = User::factory()->create();
        DB::table('user_menu_access')->insert(['user_id' => $usuario->id, 'menu_key' => 'compras.index']);
        DB::table('compras')->insert([
            'proveedor_id' => $proveedor, 'fechaCpra' => '2026-11-19', 'tipoCpbte' => 'Factura A',
            'prefijo' => 1, 'subfijo' => 23, 'dias' => 30, 'total' => 100,
            'estado' => 'Pendiente', 'usuario_id' => $usuario->id,
        ]);

        $this->be($usuario)->get(route('compras.index'))
            ->assertOk()
            ->assertSee('data-target="#listarComprasModal"', false)
            ->assertSee('id="comprasFechaDesde"', false)
            ->assertSee('id="comprasFechaHasta"', false)
            ->assertSee('data-fecha="2026-11-19" data-estado="Pendiente"', false)
            ->assertSee('<option value="Todas">Todas</option>', false)
            ->assertSee('<option value="Pendiente">Pendiente</option>', false)
            ->assertSee('<option value="Contado">Contado</option>', false)
            ->assertSee('<option value="Pagada">Pagada</option>', false)
            ->assertDontSee('href="'.route('compras.create').'"', false);
    }

    public function test_listado_muestra_un_guion_si_la_compra_no_tiene_fecha_de_modificacion(): void
    {
        [$proveedor] = $this->datos();
        DB::table('compras')->insert([
            'proveedor_id' => $proveedor, 'fechaCpra' => '2026-11-19', 'tipoCpbte' => 'Factura A',
            'prefijo' => 1, 'subfijo' => 23, 'dias' => 0, 'total' => 0,
            'estado' => 'Contado', 'usuario_id' => 1, 'updated_at' => null,
        ]);

        $this->actingAs(User::factory()->create())->get(route('compras.index'))->assertOk()
            ->assertSee('<td class="text-right" data-order="">-</td>', false)
            ->assertSee('>0.00</td>', false);
    }

    public function test_detalle_muestra_solo_las_lineas_de_la_compra_seleccionada(): void
    {
        [$proveedor, $articulos] = $this->datos();
        $base = [
            'proveedor_id' => $proveedor, 'fechaCpra' => '2026-11-19', 'tipoCpbte' => 'Factura A',
            'prefijo' => 1, 'subfijo' => 23, 'dias' => 30, 'total' => '1543.25',
            'estado' => 'Pendiente', 'usuario_id' => 1,
        ];
        $compra = DB::table('compras')->insertGetId($base);
        $otraCompra = DB::table('compras')->insertGetId($base);
        DB::table('detallecpras')->insert([
            ['compra_id' => $compra, 'articulo_id' => $articulos[0], 'cantidad' => '1.250', 'precio' => '1234.60', 'subtotal' => '1543.25', 'vence' => '2027-03-01', 'punto' => 'Deposito'],
            ['compra_id' => $compra, 'articulo_id' => 999999, 'cantidad' => '1.000', 'precio' => '0.00', 'subtotal' => '0.00', 'vence' => null, 'punto' => 'Bar'],
            ['compra_id' => $otraCompra, 'articulo_id' => $articulos[1], 'cantidad' => '2.000', 'precio' => '1.00', 'subtotal' => '2.00', 'vence' => null, 'punto' => 'Deposito'],
        ]);
        $usuario = User::factory()->create();
        DB::table('user_menu_access')->insert(['user_id' => $usuario->id, 'menu_key' => 'compras.index']);

        $this->be($usuario)->get(route('compras.show', $compra))
            ->assertOk()
            ->assertViewIs('admin.proveedores.detallecompra')
            ->assertViewHas('detalles', fn ($detalles) => $detalles->count() === 2)
            ->assertSeeText('Detalle de compra Nro. '.$compra)
            ->assertSeeText('19/11/2026')
            ->assertSeeText('Agua')
            ->assertSeeText('1.250')
            ->assertSeeText('1,234.60')
            ->assertSeeText('1,543.25')
            ->assertSeeText('01/03/2027')
            ->assertSeeText('Sin vencimiento')
            ->assertSeeText('Artículo no disponible (ID: 999999)')
            ->assertDontSeeText('Jugo')
            ->assertSee('href="'.route('compras.index').'"', false);
    }

    public function test_detalle_requiere_permiso_y_maneja_compra_inexistente_o_sin_lineas(): void
    {
        [$proveedor] = $this->datos();
        $compra = DB::table('compras')->insertGetId([
            'proveedor_id' => $proveedor, 'fechaCpra' => '2026-11-19', 'tipoCpbte' => 'Factura A',
            'prefijo' => 1, 'subfijo' => 23, 'dias' => 0, 'total' => 0,
            'estado' => 'Contado', 'usuario_id' => 1,
        ]);
        $this->get(route('compras.show', $compra))->assertRedirect(route('login'));
        $usuario = User::factory()->create();
        DB::table('user_menu_access')->insert(['user_id' => $usuario->id, 'menu_key' => 'compras.create']);
        $this->be($usuario)->get(route('compras.show', $compra))->assertForbidden();

        DB::table('user_menu_access')->insert(['user_id' => $usuario->id, 'menu_key' => 'compras.index']);
        $this->be($usuario->fresh())->get(route('compras.show', $compra))
            ->assertOk()->assertSeeText('Esta compra no tiene detalles.');
        $this->get(route('compras.show', 999999))->assertNotFound();
    }

    public function test_solo_muestra_y_aplica_el_pago_a_la_compra_pendiente_seleccionada(): void
    {
        $this->travelTo(Carbon::parse('2026-11-25 12:00:00'));
        [$proveedor] = $this->datos();
        $base = [
            'proveedor_id' => $proveedor, 'fechaCpra' => '2026-11-01', 'tipoCpbte' => 'Factura A',
            'prefijo' => 1, 'subfijo' => 23, 'dias' => 3, 'total' => '125.50',
            'usuario_id' => 1, 'updated_at' => '2026-11-01 10:00:00', 'observacion' => 'Compra original',
        ];
        $pendiente = DB::table('compras')->insertGetId($base + ['estado' => 'Pendiente']);
        $otraPendiente = DB::table('compras')->insertGetId($base + ['estado' => 'Pendiente']);
        $contado = DB::table('compras')->insertGetId($base + ['estado' => 'Contado']);
        $pagada = DB::table('compras')->insertGetId($base + ['estado' => 'Pagada']);
        $usuario = User::factory()->create();
        DB::table('user_menu_access')->insert(['user_id' => $usuario->id, 'menu_key' => 'compras.index']);

        $listado = $this->be($usuario)->get(route('compras.index'))->assertOk()
            ->assertSee('data-url="'.route('compras.pagar', $pendiente).'"', false)
            ->assertSee('data-url="'.route('compras.pagar', $otraPendiente).'"', false)
            ->assertDontSee('data-url="'.route('compras.pagar', $contado).'"', false)
            ->assertDontSee('data-url="'.route('compras.pagar', $pagada).'"', false)
            ->assertSee('class="btn btn-success" aria-label="Marcar compra '.$pendiente.' como pagada"', false)
            ->assertSee('<i class="bi bi-currency-dollar"></i>', false)
            ->assertSee('name="datos_pago"', false);
        foreach ([$contado, $pagada] as $id) {
            $this->assertMatchesRegularExpression(
                '/<tr class="table-success">\s*<td style="text-align: right;">'.$id.'<\/td>/',
                $listado->getContent()
            );
        }

        $this->patch(route('compras.pagar', $pendiente), ['estado' => 'Contado', 'datos_pago' => 'Transferencia 123'])
            ->assertRedirect(route('compras.index'))->assertSessionHas('success', 'Compra marcada como pagada.');
        $this->assertDatabaseHas('compras', [
            'id' => $pendiente, 'estado' => 'Pagada', 'total' => 125.50, 'dias' => 3,
            'observacion' => "Compra original\nPago: Transferencia 123",
        ]);
        $this->assertDatabaseHas('compras', ['id' => $otraPendiente, 'estado' => 'Pendiente', 'updated_at' => '2026-11-01 10:00:00']);
        $this->assertDatabaseHas('compras', ['id' => $contado, 'estado' => 'Contado', 'updated_at' => '2026-11-01 10:00:00']);

        $respuesta = $this->get(route('compras.index'))->assertOk()
            ->assertSee('Compra marcada como pagada.')
            ->assertSee('<td class="text-right" data-order="2026-11-25 12:00:00">25/11/2026 12:00:00</td>', false)
            ->assertDontSee('data-url="'.route('compras.pagar', $pendiente).'"', false);
        $this->assertMatchesRegularExpression(
            '/<tr class="table-success">\s*<td style="text-align: right;">'.$pendiente.'<\/td>/',
            $respuesta->getContent()
        );
        $this->get(route('compras.show', $pendiente))->assertOk()
            ->assertSeeText('Compra original')->assertSeeText('Pago: Transferencia 123');
    }

    public function test_pago_requiere_permiso_y_rechaza_compras_no_pendientes_o_inexistentes(): void
    {
        [$proveedor] = $this->datos();
        $base = [
            'proveedor_id' => $proveedor, 'fechaCpra' => '2026-11-19', 'tipoCpbte' => 'Factura A',
            'prefijo' => 1, 'subfijo' => 23, 'dias' => 0, 'total' => 10,
            'usuario_id' => 1, 'updated_at' => '2026-11-19 10:00:00',
        ];
        $pendiente = DB::table('compras')->insertGetId($base + ['estado' => 'Pendiente']);
        $contado = DB::table('compras')->insertGetId($base + ['estado' => 'Contado']);
        $pagada = DB::table('compras')->insertGetId($base + ['estado' => 'Pagada']);

        $this->patch(route('compras.pagar', $pendiente), ['datos_pago' => 'Efectivo'])->assertRedirect(route('login'));
        $usuario = User::factory()->create();
        DB::table('user_menu_access')->insert(['user_id' => $usuario->id, 'menu_key' => 'compras.create']);
        $this->be($usuario)->patch(route('compras.pagar', $pendiente), ['datos_pago' => 'Efectivo'])->assertForbidden();
        $this->assertDatabaseHas('compras', ['id' => $pendiente, 'estado' => 'Pendiente']);

        DB::table('user_menu_access')->insert(['user_id' => $usuario->id, 'menu_key' => 'compras.index']);
        $this->be($usuario->fresh());
        foreach ([$contado, $pagada] as $id) {
            $this->patch(route('compras.pagar', $id), ['datos_pago' => 'Efectivo'])->assertRedirect(route('compras.index'))
                ->assertSessionHas('error', 'Solo se pueden pagar compras pendientes.');
        }
        $this->assertDatabaseHas('compras', ['id' => $contado, 'estado' => 'Contado', 'updated_at' => '2026-11-19 10:00:00']);
        $this->assertDatabaseHas('compras', ['id' => $pagada, 'estado' => 'Pagada', 'updated_at' => '2026-11-19 10:00:00']);
        $this->patch(route('compras.pagar', 999999), ['datos_pago' => 'Efectivo'])->assertNotFound();
    }

    public function test_pago_exige_datos_validos_y_recupera_el_formulario(): void
    {
        [$proveedor] = $this->datos();
        $compra = DB::table('compras')->insertGetId([
            'proveedor_id' => $proveedor, 'fechaCpra' => '2026-11-19', 'tipoCpbte' => 'Factura A',
            'prefijo' => 1, 'subfijo' => 23, 'dias' => 30, 'total' => 10,
            'estado' => 'Pendiente', 'usuario_id' => 1, 'observacion' => 'Original',
        ]);
        $this->actingAs(User::factory()->create());

        foreach (['', '   ', ['no es texto'], str_repeat('a', 256)] as $datosPago) {
            $this->from(route('compras.index'))->patch(route('compras.pagar', $compra), ['datos_pago' => $datosPago])
                ->assertRedirect(route('compras.index'))->assertSessionHasErrors('datos_pago');
            $this->assertDatabaseHas('compras', ['id' => $compra, 'estado' => 'Pendiente', 'observacion' => 'Original']);
        }

        $this->get(route('compras.index'))->assertOk()
            ->assertSee('action="'.route('compras.pagar', $compra).'"', false)
            ->assertSee(str_repeat('a', 256))
            ->assertSee('Los datos del pago no pueden superar 255 caracteres.')
            ->assertSee("$('#pagoModal').modal('show');", false);
    }

    public function test_pago_conserva_una_observacion_extensa_y_registra_los_datos(): void
    {
        [$proveedor] = $this->datos();
        $original = str_repeat('á', 255);
        $pago = str_repeat('b', 255);
        $compra = DB::table('compras')->insertGetId([
            'proveedor_id' => $proveedor, 'fechaCpra' => '2026-11-19', 'tipoCpbte' => 'Factura A',
            'prefijo' => 1, 'subfijo' => 23, 'dias' => 30, 'total' => 10,
            'estado' => 'Pendiente', 'usuario_id' => 1, 'observacion' => $original,
        ]);

        $this->actingAs(User::factory()->create())->patch(route('compras.pagar', $compra), ['datos_pago' => $pago])
            ->assertRedirect(route('compras.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('compras', [
            'id' => $compra, 'estado' => 'Pagada', 'observacion' => $original."\nPago: ".$pago,
        ]);

        $migracion = require database_path('migrations/2026_11_26_180000_expand_observacion_compras_table.php');
        try {
            $migracion->down();
            $this->fail('La migración no debe truncar observaciones extensas.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('más de 255 caracteres', $exception->getMessage());
        }
        $this->assertDatabaseHas('compras', ['id' => $compra, 'observacion' => $original."\nPago: ".$pago]);
    }

    public function test_pago_sin_observacion_previa_y_repeticion_no_altera_los_datos(): void
    {
        [$proveedor] = $this->datos();
        $compra = DB::table('compras')->insertGetId([
            'proveedor_id' => $proveedor, 'fechaCpra' => '2026-11-19', 'tipoCpbte' => 'Factura A',
            'prefijo' => 1, 'subfijo' => 23, 'dias' => 30, 'total' => 10,
            'estado' => 'Pendiente', 'usuario_id' => 1, 'observacion' => null,
        ]);
        $this->actingAs(User::factory()->create());
        $this->patch(route('compras.pagar', $compra), ['datos_pago' => 'Efectivo'])
            ->assertRedirect(route('compras.index'))->assertSessionHasNoErrors();
        $this->patch(route('compras.pagar', $compra), ['datos_pago' => 'Otro pago'])
            ->assertRedirect(route('compras.index'))->assertSessionHas('error');
        $this->assertDatabaseHas('compras', ['id' => $compra, 'estado' => 'Pagada', 'observacion' => 'Pago: Efectivo']);
    }

    public function test_resalta_compras_solo_cuando_la_fecha_de_vencimiento_ya_paso(): void
    {
        $this->travelTo(Carbon::parse('2026-11-23 15:00:00'));
        [$proveedor] = $this->datos();
        $base = [
            'proveedor_id' => $proveedor,
            'tipoCpbte' => 'Factura A',
            'prefijo' => 1,
            'dias' => 3,
            'total' => 10,
            'estado' => 'Pendiente',
            'usuario_id' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        $esperadas = [];
        foreach ([
            [['fechaCpra' => '2026-11-19', 'subfijo' => 1], true],
            [['fechaCpra' => '2026-11-20', 'subfijo' => 2], false],
            [['fechaCpra' => '2026-11-21', 'subfijo' => 3], false],
            [['fechaCpra' => '2026-11-22', 'subfijo' => 4, 'dias' => 0, 'estado' => 'Contado'], false],
            [['fechaCpra' => '2026-11-23', 'subfijo' => 5, 'dias' => 0, 'estado' => 'Contado'], false],
        ] as [$datos, $vencida]) {
            $id = DB::table('compras')->insertGetId(array_merge($base, $datos));
            $esperadas[$id] = $vencida;
        }

        $response = $this->actingAs(User::factory()->create())->get(route('compras.index'))->assertOk();
        preg_match_all('/<tr(?: class="([^"]*)")?\s*>\s*<td style="text-align: right;">(\d+)<\/td>/', $response->getContent(), $filas, PREG_SET_ORDER);
        $this->assertCount(5, $filas);
        foreach ($filas as $fila) {
            $this->assertSame($esperadas[(int) $fila[2]], $fila[1] === 'table-danger');
        }
    }

    public function test_listado_muestra_dias_de_atraso_desde_el_vencimiento_solo_para_pendientes(): void
    {
        $this->travelTo(Carbon::parse('2026-11-23 15:00:00'));
        [$proveedor] = $this->datos();
        $base = [
            'proveedor_id' => $proveedor, 'tipoCpbte' => 'Factura A', 'prefijo' => 1,
            'subfijo' => 1, 'dias' => 3, 'total' => 10, 'estado' => 'Pendiente',
            'usuario_id' => 1, 'updated_at' => '2026-11-22 15:00:00',
        ];
        $esperadas = [];
        foreach ([
            [['fechaCpra' => '2026-11-15'], 5],
            [['fechaCpra' => '2026-11-19'], 1],
            [['fechaCpra' => '2026-11-20'], 0],
            [['fechaCpra' => '2026-11-21'], 0],
            [['fechaCpra' => '2026-11-22', 'dias' => 0], 1],
            [['fechaCpra' => '2026-11-15', 'estado' => 'Pagada'], 0],
            [['fechaCpra' => '2026-11-15', 'dias' => 0, 'estado' => 'Contado'], 0],
        ] as [$datos, $atraso]) {
            $esperadas[DB::table('compras')->insertGetId(array_merge($base, $datos))] = $atraso;
        }

        $response = $this->actingAs(User::factory()->create())->get(route('compras.index'))->assertOk();
        $html = new \DOMDocument();
        $html->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $filas = (new \DOMXPath($html))->query('//table[@id="example1"]/tbody/tr');
        $this->assertCount(count($esperadas), $filas);
        foreach ($filas as $fila) {
            $celdas = (new \DOMXPath($html))->query('./td', $fila);
            $this->assertCount(13, $celdas);
            $id = (int) trim($celdas->item(0)->textContent);
            $this->assertSame((string) $esperadas[$id], trim($celdas->item(10)->textContent));
            $this->assertSame('22/11/2026 15:00:00', trim($celdas->item(11)->textContent));
        }
    }

    public function test_guarda_compra_y_detalles_y_actualiza_solo_el_primer_stock_en_deposito(): void
    {
        [$proveedor, $articulos] = $this->datos();
        $primero = DB::table('stocks')->insertGetId([
            'articulo_id' => $articulos[0], 'punto' => 'Deposito', 'cantidad' => 5.125,
            'precioCto' => 1, 'precioVta' => 20, 'vence' => '2027-01-01', 'observacion' => 'Conservar',
        ]);
        $segundo = DB::table('stocks')->insertGetId([
            'articulo_id' => $articulos[0], 'punto' => 'Deposito', 'cantidad' => 7, 'precioVta' => 20,
        ]);
        $bar = DB::table('stocks')->insertGetId([
            'articulo_id' => $articulos[1], 'punto' => 'Bar', 'cantidad' => 8, 'precioVta' => 30,
        ]);
        $detalles = [
            ['articulo_id' => $articulos[0], 'precio' => '2.55', 'cantidad' => '2', 'vence' => '2027-03-01'],
            ['articulo_id' => $articulos[0], 'precio' => '3.10', 'cantidad' => '1', 'vence' => '2027-04-01'],
            ['articulo_id' => $articulos[1], 'precio' => '0.29', 'cantidad' => '4', 'vence' => '2027-05-01'],
        ];
        $usuario = User::factory()->create();

        $this->actingAs($usuario)->post(route('compras.store'), $this->encabezado($proveedor, $detalles) + ['total' => '0.01'])
            ->assertRedirect(route('compras.create'))->assertSessionHasNoErrors();

        $compra = DB::table('compras')->first();
        $this->assertDatabaseHas('compras', [
            'id' => $compra->id, 'proveedor_id' => $proveedor, 'usuario_id' => $usuario->id,
            'fechaCpra' => '2026-11-19', 'prefijo' => 1, 'subfijo' => 23, 'total' => 9.36,
        ]);
        $this->assertSame(3, DB::table('detallecpras')->where('compra_id', $compra->id)->count());
        $this->assertDatabaseHas('detallecpras', [
            'compra_id' => $compra->id, 'articulo_id' => $articulos[0], 'precio' => 2.55,
            'cantidad' => 2, 'subtotal' => 5.10, 'vence' => '2027-03-01', 'punto' => 'Deposito',
        ]);
        $this->assertDatabaseHas('detallecpras', [
            'compra_id' => $compra->id, 'articulo_id' => $articulos[1], 'precio' => 0.29,
            'cantidad' => 4, 'subtotal' => 1.16, 'vence' => '2027-05-01', 'punto' => 'Deposito',
        ]);
        $this->assertDatabaseHas('stocks', [
            'id' => $primero, 'cantidad' => 8.125, 'precioCto' => 3.10, 'precioVta' => 20,
            'vence' => '2027-01-01', 'observacion' => 'Conservar',
        ]);
        $this->assertDatabaseHas('stocks', ['id' => $segundo, 'cantidad' => 7, 'precioVta' => 20]);
        $this->assertDatabaseHas('stocks', ['id' => $bar, 'cantidad' => 8, 'precioVta' => 30]);
        $this->assertDatabaseHas('stocks', [
            'articulo_id' => $articulos[1], 'punto' => 'Deposito',
            'cantidad' => 4, 'precioCto' => 0.29, 'precioVta' => 30, 'vence' => null,
        ]);
        $this->assertSame(3, DB::table('movimientos')->where('tipo', 'Compra')->count());
        foreach ([
            [$articulos[0], 2, 2.55],
            [$articulos[0], 1, 3.10],
            [$articulos[1], 4, 0.29],
        ] as [$articulo, $cantidad, $precio]) {
            $this->assertDatabaseHas('movimientos', [
                'articulo_id' => $articulo, 'user_id' => $usuario->id,
                'tipo' => 'Compra', 'precio' => $precio, 'cantidad' => $cantidad, 'fecha' => now()->toDateString(),
            ]);
        }
    }

    public function test_guarda_notas_de_credito_con_importes_y_movimientos_negativos(): void
    {
        [$proveedor, $articulos] = $this->datos();
        $usuario = User::factory()->create();
        DB::table('stocks')->insert([
            'articulo_id' => $articulos[0], 'punto' => 'Deposito',
            'cantidad' => '5.125', 'precioCto' => 1, 'precioVta' => 10,
        ]);
        $this->actingAs($usuario);

        foreach (['Nota Credito B', 'Nota Credito C'] as $indice => $tipo) {
            $detalles = [
                ['articulo_id' => $articulos[0], 'precio' => '2.50', 'cantidad' => '1.125', 'subtotal' => '2.80'],
                ['articulo_id' => $articulos[1], 'precio' => '0.00', 'cantidad' => '1', 'subtotal' => '0.00'],
            ];
            $datos = array_merge($this->encabezado($proveedor, $detalles), [
                'tipoCpbte' => $tipo, 'subfijo' => (string) (23 + $indice),
            ]);
            $this->post(route('compras.store'), $datos)->assertSessionHasNoErrors();
            $compra = DB::table('compras')->where('tipoCpbte', $tipo)->first();
            $this->assertNotNull($compra);
            $this->assertDatabaseHas('compras', ['id' => $compra->id, 'total' => -2.80]);
            $this->assertDatabaseHas('detallecpras', [
                'compra_id' => $compra->id, 'articulo_id' => $articulos[0],
                'cantidad' => -1.125, 'precio' => 2.50, 'subtotal' => -2.80,
            ]);
            $this->assertDatabaseHas('detallecpras', [
                'compra_id' => $compra->id, 'articulo_id' => $articulos[1],
                'cantidad' => -1, 'precio' => 0, 'subtotal' => 0,
            ]);
        }

        $this->assertDatabaseHas('stocks', ['articulo_id' => $articulos[0], 'punto' => 'Deposito', 'cantidad' => 2.875, 'precioCto' => 2.50]);
        $this->assertDatabaseHas('stocks', ['articulo_id' => $articulos[1], 'punto' => 'Deposito', 'cantidad' => -2, 'precioCto' => 0]);
        $this->assertSame(2, DB::table('movimientos')->where('articulo_id', $articulos[0])->where('cantidad', -1.125)->count());
    }

    public function test_al_editar_se_revierten_los_efectos_segun_el_tipo_de_comprobante(): void
    {
        [$proveedor, $articulos] = $this->datos();
        $usuario = User::factory()->create();
        $detalle = [['articulo_id' => $articulos[0], 'precio' => '2.50', 'cantidad' => '2', 'subtotal' => '5.00']];
        $datos = $this->encabezado($proveedor, $detalle);
        $this->actingAs($usuario)->post(route('compras.store'), $datos)->assertSessionHasNoErrors();
        $compra = DB::table('compras')->first();

        $datos['tipoCpbte'] = 'Nota Credito B';
        $this->put(route('compras.update', $compra->id), $datos)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('compras', ['id' => $compra->id, 'total' => -5]);
        $this->assertDatabaseHas('detallecpras', ['compra_id' => $compra->id, 'cantidad' => -2, 'subtotal' => -5]);
        $this->assertDatabaseHas('stocks', ['articulo_id' => $articulos[0], 'cantidad' => -2]);
        $this->assertDatabaseHas('movimientos', ['articulo_id' => $articulos[0], 'cantidad' => -4, 'observacion' => 'Ajuste por edicion de compra #'.$compra->id]);
        $this->get(route('compras.edit', $compra->id))
            ->assertOk()->assertViewHas('detallesIniciales', fn ($detalles) => (float) $detalles[0]['cantidad'] === 2.0
                && (float) $detalles[0]['subtotal'] === 5.0);
        $this->get(route('compras.show', $compra->id))->assertOk()->assertSeeText('-5.00');

        $datos['tipoCpbte'] = 'Factura C';
        $this->put(route('compras.update', $compra->id), $datos)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('compras', ['id' => $compra->id, 'total' => 5]);
        $this->assertDatabaseHas('detallecpras', ['compra_id' => $compra->id, 'cantidad' => 2, 'subtotal' => 5]);
        $this->assertDatabaseHas('stocks', ['articulo_id' => $articulos[0], 'cantidad' => 2]);
        $this->assertDatabaseHas('movimientos', ['articulo_id' => $articulos[0], 'cantidad' => 4, 'observacion' => 'Ajuste por edicion de compra #'.$compra->id]);
    }

    public function test_edita_compra_y_ajusta_sus_detalles_stock_y_movimientos(): void
    {
        [$proveedor, $articulos] = $this->datos();
        $usuario = User::factory()->create();
        $compra = DB::table('compras')->insertGetId([
            'proveedor_id' => $proveedor,
            'fechaCpra' => '2026-11-19',
            'tipoCpbte' => 'Factura A',
            'prefijo' => 1,
            'subfijo' => 23,
            'dias' => 30,
            'total' => 15,
            'estado' => 'Pendiente',
            'usuario_id' => $usuario->id,
            'observacion' => 'Original',
        ]);
        DB::table('detallecpras')->insert([
            [
                'compra_id' => $compra, 'articulo_id' => $articulos[0], 'cantidad' => 2,
                'precio' => 1.50, 'subtotal' => 3, 'vence' => '2027-01-01', 'punto' => 'Deposito',
            ],
            [
                'compra_id' => $compra, 'articulo_id' => $articulos[1], 'cantidad' => 3,
                'precio' => 4, 'subtotal' => 12, 'vence' => '2027-02-01', 'punto' => 'Deposito',
            ],
        ]);
        DB::table('stocks')->insert([
            [
                'articulo_id' => $articulos[0], 'punto' => 'Deposito',
                'cantidad' => 8, 'precioCto' => 1.50, 'precioVta' => 10,
            ],
            [
                'articulo_id' => $articulos[1], 'punto' => 'Deposito',
                'cantidad' => 5, 'precioCto' => 4, 'precioVta' => 12,
            ],
        ]);
        $nuevoDetalle = [[
            'articulo_id' => $articulos[0], 'precio' => '3.00', 'cantidad' => '4',
            'subtotal' => '12.00', 'vence' => '2027-03-01',
        ]];
        $datos = array_merge($this->encabezado($proveedor, $nuevoDetalle), [
            'tipoCpbte' => 'Factura B',
            'dias' => '45',
            'observacion' => 'Actualizada',
        ]);

        $this->actingAs($usuario)
            ->get(route('compras.edit', $compra))
            ->assertOk()
            ->assertViewHas('detallesIniciales', fn ($detalles) => count($detalles) === 2
                && $detalles[0]['articulo_id'] === (string) $articulos[0]
                && (float) $detalles[0]['cantidad'] === 2.0)
            ->assertSee('name="detalles_json"', false)
            ->assertSee('Actualizar compra');

        $this->put(route('compras.update', $compra), $datos)
            ->assertRedirect(route('compras.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('compras', [
            'id' => $compra, 'fechaCpra' => '2026-11-19', 'tipoCpbte' => 'Factura B',
            'dias' => 45, 'total' => 12, 'observacion' => 'Actualizada',
        ]);
        $this->assertSame(1, DB::table('detallecpras')->where('compra_id', $compra)->count());
        $this->assertDatabaseHas('detallecpras', [
            'compra_id' => $compra, 'articulo_id' => $articulos[0],
            'cantidad' => 4, 'precio' => 3, 'subtotal' => 12,
        ]);
        $this->assertDatabaseHas('stocks', [
            'articulo_id' => $articulos[0], 'cantidad' => 10, 'precioCto' => 3,
        ]);
        $this->assertDatabaseHas('stocks', [
            'articulo_id' => $articulos[1], 'cantidad' => 2, 'precioCto' => 4,
        ]);
        $this->assertDatabaseHas('movimientos', [
            'articulo_id' => $articulos[0], 'user_id' => $usuario->id,
            'tipo' => 'Compra', 'cantidad' => 2, 'precio' => 3,
            'observacion' => 'Ajuste por edicion de compra #'.$compra,
        ]);
        $this->assertDatabaseHas('movimientos', [
            'articulo_id' => $articulos[1], 'user_id' => $usuario->id,
            'tipo' => 'Compra', 'cantidad' => -3, 'precio' => 4,
            'observacion' => 'Ajuste por edicion de compra #'.$compra,
        ]);
    }

    public function test_edicion_rechaza_un_numero_de_comprobante_que_ya_usa_otra_compra(): void
    {
        [$proveedor, $articulos] = $this->datos();
        $usuario = User::factory()->create();
        $base = [
            'proveedor_id' => $proveedor,
            'fechaCpra' => '2026-11-19',
            'tipoCpbte' => 'Factura A',
            'prefijo' => 1,
            'dias' => 30,
            'total' => 0,
            'estado' => 'Pendiente',
            'usuario_id' => $usuario->id,
        ];
        $compra = DB::table('compras')->insertGetId($base + ['subfijo' => 23]);
        DB::table('compras')->insert($base + ['subfijo' => 24]);
        $datos = $this->encabezado($proveedor, [[
            'articulo_id' => $articulos[0], 'precio' => '1.00', 'cantidad' => 1,
        ]]);
        $datos['subfijo'] = '24';

        $this->actingAs($usuario)
            ->put(route('compras.update', $compra), $datos)
            ->assertSessionHasErrors('subfijo');

        $this->assertDatabaseHas('compras', ['id' => $compra, 'subfijo' => 23]);
        $this->assertSame(0, DB::table('stocks')->count());
    }

    public function test_edita_compra_pagada_conservando_una_observacion_extensa(): void
    {
        [$proveedor, $articulos] = $this->datos();
        $usuario = User::factory()->create();
        $observacion = str_repeat('á', 255)."\nPago: ".str_repeat('b', 255);
        $compra = DB::table('compras')->insertGetId([
            'proveedor_id' => $proveedor,
            'fechaCpra' => '2026-11-19',
            'tipoCpbte' => 'Factura A',
            'prefijo' => 1,
            'subfijo' => 23,
            'dias' => 30,
            'total' => 5,
            'estado' => 'Pagada',
            'usuario_id' => $usuario->id,
            'observacion' => $observacion,
        ]);
        DB::table('detallecpras')->insert([
            'compra_id' => $compra,
            'articulo_id' => $articulos[0],
            'cantidad' => 1,
            'precio' => 5,
            'subtotal' => 5,
            'vence' => '2027-01-01',
            'punto' => 'Deposito',
        ]);
        DB::table('stocks')->insert([
            'articulo_id' => $articulos[0], 'punto' => 'Deposito',
            'cantidad' => 1, 'precioCto' => 5, 'precioVta' => 10,
        ]);
        $datos = $this->encabezado($proveedor, [[
            'articulo_id' => $articulos[0], 'precio' => '5.00', 'cantidad' => 1,
        ]]);
        $datos['estado'] = 'Pagada';
        $datos['observacion'] = $observacion;

        $this->actingAs($usuario)
            ->put(route('compras.update', $compra), $datos)
            ->assertRedirect(route('compras.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('compras', ['id' => $compra, 'estado' => 'Pagada', 'observacion' => $observacion]);
    }

    public function test_verifica_comprobante_duplicado_por_proveedor_fecha_prefijo_y_subfijo(): void
    {
        [$proveedor] = $this->datos();
        [$otroProveedor] = $this->datos();
        $compraId = DB::table('compras')->insertGetId([
            'proveedor_id' => $proveedor,
            'fechaCpra' => '2026-11-19',
            'tipoCpbte' => 'Factura A',
            'prefijo' => 1,
            'subfijo' => 23,
            'dias' => 0,
            'total' => 0,
            'estado' => 'Contado',
            'usuario_id' => 1,
        ]);
        $this->actingAs(User::factory()->create());

        $base = [
            'proveedor_id' => $proveedor,
            'fechaCompra' => '2026-11-19',
            'prefijo' => 1,
            'subfijo' => 23,
        ];
        $this->getJson(route('compras.verificar-duplicado', $base))
            ->assertOk()
            ->assertJsonPath('existe', true);
        $this->getJson(route('compras.verificar-duplicado', array_merge($base, ['compra_id' => $compraId])))
            ->assertOk()
            ->assertJsonPath('existe', false);

        foreach ([
            ['proveedor_id' => $otroProveedor],
            ['fechaCompra' => '2026-11-20'],
            ['prefijo' => 2],
            ['subfijo' => 24],
        ] as $cambio) {
            $this->getJson(route('compras.verificar-duplicado', array_merge($base, $cambio)))
                ->assertOk()
                ->assertJsonPath('existe', false);
        }
    }

    public function test_formulario_de_compra_carga_los_dias_configurados_del_proveedor(): void
    {
        [$proveedor] = $this->datos();
        DB::table('proveedores')->where('id', $proveedor)->update(['dias' => '30']);

        $this->actingAs(User::factory()->create())
            ->get(route('compras.create'))
            ->assertOk()
            ->assertSee('value="'.$proveedor.'" data-dias="30"', false);
    }

    public function test_rechaza_compra_duplicada_sin_modificar_stock_ni_guardar_detalles(): void
    {
        [$proveedor, $articulos] = $this->datos();
        DB::table('compras')->insert([
            'proveedor_id' => $proveedor,
            'fechaCpra' => '2026-11-19',
            'tipoCpbte' => 'Factura A',
            'prefijo' => 1,
            'subfijo' => 23,
            'dias' => 0,
            'total' => 0,
            'estado' => 'Contado',
            'usuario_id' => 1,
        ]);
        DB::table('stocks')->insert([
            'articulo_id' => $articulos[0],
            'punto' => 'Deposito',
            'cantidad' => 5,
            'precioCto' => 1,
            'precioVta' => 20,
        ]);
        $detalles = [['articulo_id' => $articulos[0], 'precio' => '2.50', 'cantidad' => 2, 'vence' => null]];

        $this->actingAs(User::factory()->create())
            ->post(route('compras.store'), $this->encabezado($proveedor, $detalles))
            ->assertSessionHasErrors([
                'subfijo' => 'Ya existe una compra con este proveedor, fecha, prefijo y subfijo.',
            ]);

        $this->assertSame(1, DB::table('compras')->count());
        $this->assertSame(0, DB::table('detallecpras')->count());
        $this->assertSame(0, DB::table('movimientos')->count());
        $this->assertDatabaseHas('stocks', ['articulo_id' => $articulos[0], 'cantidad' => 5]);
    }

    public function test_rechaza_datos_invalidos_sin_guardar_ni_modificar_stock(): void
    {
        [$proveedor, $articulos] = $this->datos();
        $datos = $this->encabezado($proveedor, []);
        $this->post(route('compras.store'), $datos)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create());

        $this->post(route('compras.store'), $datos)->assertSessionHasErrors('detalles');
        $this->post(route('compras.store'), array_merge($datos, ['detalles_json' => '{}']))
            ->assertSessionHasErrors('detalles');
        $this->post(route('compras.store'), array_merge($datos, ['detalles_json' => 'no json']))
            ->assertSessionHasErrors('detalles_json');
        $invalido = [['articulo_id' => 99999, 'precio' => '-1', 'cantidad' => 0, 'vence' => '2026-99-99']];
        $this->post(route('compras.store'), $this->encabezado($proveedor, $invalido))
            ->assertSessionHasErrors(['detalles.0.articulo_id', 'detalles.0.precio', 'detalles.0.cantidad', 'detalles.0.vence']);
        $excedido = [['articulo_id' => $articulos[0], 'precio' => '99999999.99', 'cantidad' => 100001, 'vence' => '2027-01-01']];
        $this->post(route('compras.store'), $this->encabezado($proveedor, $excedido))
            ->assertSessionHasErrors('detalles_json');
        DB::table('proveedores')->where('id', $proveedor)->update(['activo' => false]);
        $detalle = [['articulo_id' => $articulos[0], 'precio' => '1', 'cantidad' => 1, 'vence' => '2027-01-01']];
        $this->post(route('compras.store'), $this->encabezado($proveedor, $detalle))
            ->assertSessionHasErrors('proveedor_id');
        $this->assertSame(0, DB::table('compras')->count());
        $this->assertSame(0, DB::table('detallecpras')->count());
        $this->assertSame(0, DB::table('stocks')->count());
        $this->assertSame(0, DB::table('movimientos')->count());
    }

    public function test_guarda_cantidades_decimales_y_actualiza_stock_con_milesimas(): void
    {
        [$proveedor, $articulos] = $this->datos();
        $stock = DB::table('stocks')->insertGetId([
            'articulo_id' => $articulos[0], 'punto' => 'Deposito', 'cantidad' => '5.125',
            'precioCto' => 1, 'precioVta' => 20,
        ]);
        $usuario = User::factory()->create();
        $detalle = [['articulo_id' => $articulos[0], 'precio' => '4.00', 'cantidad' => '1.125']];

        $this->actingAs($usuario)->post(route('compras.store'), $this->encabezado($proveedor, $detalle))
            ->assertRedirect(route('compras.create'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('detallecpras', [
            'articulo_id' => $articulos[0], 'cantidad' => '1.125', 'precio' => '4.00', 'subtotal' => '4.50',
        ]);
        $this->assertDatabaseHas('stocks', ['id' => $stock, 'cantidad' => '6.250', 'precioCto' => '4.00']);
        $this->assertDatabaseHas('movimientos', [
            'articulo_id' => $articulos[0], 'tipo' => 'Compra', 'cantidad' => '1.125',
        ]);

        $detalle[0]['cantidad'] = '1.1234';
        $this->post(route('compras.store'), $this->encabezado($proveedor, $detalle))
            ->assertSessionHasErrors('detalles.0.cantidad');
    }

    public function test_guarda_subtotales_ajustados_y_suma_sin_modificar_precios_ni_cantidades(): void
    {
        [$proveedor, $articulos] = $this->datos();
        $detalles = [
            ['articulo_id' => $articulos[0], 'precio' => '2.50', 'cantidad' => 2, 'subtotal' => '6.00'],
            ['articulo_id' => $articulos[1], 'precio' => '3.00', 'cantidad' => 1, 'subtotal' => '2.00'],
            ['articulo_id' => $articulos[1], 'precio' => '0.50', 'cantidad' => 1, 'subtotal' => '0.00'],
            ['articulo_id' => $articulos[0], 'precio' => '1.25', 'cantidad' => 2],
        ];

        $this->actingAs(User::factory()->create())
            ->post(route('compras.store'), $this->encabezado($proveedor, $detalles) + ['total' => '0.01'])
            ->assertRedirect(route('compras.create'))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('compras', ['proveedor_id' => $proveedor, 'total' => 10.50]);
        foreach ([
            [$articulos[0], 2.50, 2, 6.00],
            [$articulos[1], 3.00, 1, 2.00],
            [$articulos[1], 0.50, 1, 0.00],
            [$articulos[0], 1.25, 2, 2.50],
        ] as [$articulo, $precio, $cantidad, $subtotal]) {
            $this->assertDatabaseHas('detallecpras', compact('precio', 'cantidad', 'subtotal') + ['articulo_id' => $articulo]);
            $this->assertDatabaseHas('movimientos', compact('precio', 'cantidad') + ['articulo_id' => $articulo, 'tipo' => 'Compra']);
        }
        $this->assertDatabaseHas('stocks', ['articulo_id' => $articulos[0], 'punto' => 'Deposito', 'cantidad' => 4, 'precioCto' => 1.25]);
        $this->assertDatabaseHas('stocks', ['articulo_id' => $articulos[1], 'punto' => 'Deposito', 'cantidad' => 2, 'precioCto' => 0.50]);
    }

    public function test_rechaza_subtotales_invalidos_y_ajustes_mayores_a_un_peso(): void
    {
        [$proveedor, $articulos] = $this->datos();
        $this->actingAs(User::factory()->create());
        $detalle = ['articulo_id' => $articulos[0], 'precio' => '5.00', 'cantidad' => 1];

        foreach (['-1', '1.001', '10000000000000.00', '', null, ['5.00']] as $subtotal) {
            $this->post(route('compras.store'), $this->encabezado($proveedor, [$detalle + ['subtotal' => $subtotal]]))
                ->assertSessionHasErrors('detalles.0.subtotal');
        }
        foreach (['3.99', '6.01'] as $subtotal) {
            $this->post(route('compras.store'), $this->encabezado($proveedor, [$detalle + ['subtotal' => $subtotal]]))
                ->assertSessionHasErrors(['detalles_json' => 'El subtotal no puede diferir en más de $1 del precio por la cantidad.']);
        }
        $this->assertSame(0, DB::table('compras')->count());
        $this->assertSame(0, DB::table('detallecpras')->count());
        $this->assertSame(0, DB::table('stocks')->count());
        $this->assertSame(0, DB::table('movimientos')->count());
    }

    public function test_rechaza_total_que_excede_el_maximo_con_subtotales_ajustados(): void
    {
        [$proveedor, $articulos] = $this->datos();
        $detalles = [
            ['articulo_id' => $articulos[0], 'precio' => '99999999.99', 'cantidad' => 100000, 'subtotal' => '9999999999001.00'],
            ['articulo_id' => $articulos[1], 'precio' => '999.00', 'cantidad' => 1, 'subtotal' => '999.00'],
        ];

        $this->actingAs(User::factory()->create())
            ->post(route('compras.store'), $this->encabezado($proveedor, $detalles))
            ->assertSessionHasErrors(['detalles_json' => 'El total de la compra supera el máximo permitido.']);
        $this->assertSame(0, DB::table('compras')->count());
        $this->assertSame(0, DB::table('stocks')->count());
    }

    public function test_crea_stock_si_no_existe_y_acepta_precio_cero(): void
    {
        [$proveedor, $articulos] = $this->datos();
        $detalles = [['articulo_id' => $articulos[0], 'precio' => '0.00', 'cantidad' => 1, 'vence' => '2027-01-01']];

        $this->actingAs(User::factory()->create())
            ->post(route('compras.store'), $this->encabezado($proveedor, $detalles))
            ->assertRedirect(route('compras.create'))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('stocks', [
            'articulo_id' => $articulos[0], 'punto' => 'Deposito', 'cantidad' => 1, 'precioCto' => 0, 'precioVta' => 0,
        ]);
        $this->assertDatabaseHas('compras', ['proveedor_id' => $proveedor, 'total' => 0]);
        $this->assertDatabaseHas('detallecpras', ['articulo_id' => $articulos[0], 'subtotal' => 0]);
    }

    public function test_registra_movimiento_con_la_cantidad_maxima_permitida(): void
    {
        [$proveedor, $articulos] = $this->datos();
        $detalles = [['articulo_id' => $articulos[0], 'precio' => '0.00', 'cantidad' => 999999999]];

        $this->actingAs(User::factory()->create())
            ->post(route('compras.store'), $this->encabezado($proveedor, $detalles))
            ->assertRedirect(route('compras.create'))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('movimientos', [
            'articulo_id' => $articulos[0], 'tipo' => 'Compra', 'cantidad' => 999999999,
        ]);
    }

    public function test_migracion_de_movimientos_puede_revertirse_sin_relacion_de_compra(): void
    {
        $migracion = require database_path('migrations'.DIRECTORY_SEPARATOR.'2026_11_19_000002_add_compra_to_movimientos_table.php');

        $migracion->down();
        $migracion->up();

        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('movimientos', 'compra_id'));
    }

    public function test_precio_de_compra_no_puede_superar_el_limite_de_movimientos(): void
    {
        [$proveedor, $articulos] = $this->datos();
        $detalle = ['articulo_id' => $articulos[0], 'precio' => '100000000.00', 'cantidad' => 1];
        $this->actingAs(User::factory()->create());

        $this->post(route('compras.store'), $this->encabezado($proveedor, [$detalle]))
            ->assertSessionHasErrors('detalles.0.precio');
        $this->assertSame(0, DB::table('compras')->count());
        $this->assertSame(0, DB::table('movimientos')->count());

        $detalle['precio'] = '99999999.99';
        $this->post(route('compras.store'), $this->encabezado($proveedor, [$detalle]))
            ->assertRedirect(route('compras.create'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('movimientos', [
            'articulo_id' => $articulos[0], 'tipo' => 'Compra', 'precio' => 99999999.99, 'cantidad' => 1,
        ]);
    }

    public function test_dias_son_obligatorios_para_pendiente_y_cero_para_contado(): void
    {
        [$proveedor, $articulos] = $this->datos();
        $detalles = [['articulo_id' => $articulos[0], 'precio' => '2.50', 'cantidad' => 1]];
        $datos = $this->encabezado($proveedor, $detalles);
        $this->actingAs(User::factory()->create());

        unset($datos['dias']);
        $this->post(route('compras.store'), $datos)->assertSessionHasErrors('dias');
        $this->assertSame(0, DB::table('compras')->count());

        $datos['estado'] = 'Contado';
        $this->post(route('compras.store'), $datos)
            ->assertRedirect(route('compras.create'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('compras', ['proveedor_id' => $proveedor, 'estado' => 'Contado', 'dias' => 0]);

        $datos['dias'] = '30';
        $datos['subfijo'] = '0000024';
        $this->post(route('compras.store'), $datos)
            ->assertRedirect(route('compras.create'))->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('compras')->where('estado', 'Contado')->where('dias', 0)->count());
    }

    public function test_guarda_articulos_con_y_sin_fecha_de_vencimiento(): void
    {
        [$proveedor, $articulos] = $this->datos();
        $detalles = [
            ['articulo_id' => $articulos[0], 'precio' => '2.50', 'cantidad' => 1, 'vence' => null],
            ['articulo_id' => $articulos[0], 'precio' => '2.50', 'cantidad' => 1, 'vence' => ''],
            ['articulo_id' => $articulos[0], 'precio' => '2.50', 'cantidad' => 1],
            ['articulo_id' => $articulos[1], 'precio' => '3.00', 'cantidad' => 1, 'vence' => '2027-01-01'],
        ];

        $this->actingAs(User::factory()->create())
            ->post(route('compras.store'), $this->encabezado($proveedor, $detalles))
            ->assertRedirect(route('compras.create'))->assertSessionHasNoErrors();

        $this->assertSame(3, DB::table('detallecpras')->where('articulo_id', $articulos[0])->whereNull('vence')->count());
        $this->assertDatabaseHas('detallecpras', ['articulo_id' => $articulos[1], 'vence' => '2027-01-01']);
        $this->assertDatabaseHas('stocks', ['articulo_id' => $articulos[0], 'punto' => 'Deposito', 'cantidad' => 3]);
    }

    public function test_conserva_los_articulos_temporales_si_falla_la_cabecera(): void
    {
        [$proveedor, $articulos] = $this->datos();
        $detalles = [['articulo_id' => $articulos[0], 'precio' => '2.50', 'cantidad' => 2, 'subtotal' => '5.25', 'vence' => '2027-01-01']];
        $datos = $this->encabezado($proveedor, $detalles);
        $datos['fechaCompra'] = '';

        $this->actingAs(User::factory()->create())->from(route('compras.create'))
            ->post(route('compras.store'), $datos)
            ->assertRedirect(route('compras.create'))
            ->assertSessionHasErrors('fechaCompra')
            ->assertSessionHasInput('detalles_json', $datos['detalles_json']);

        $this->get(route('compras.create'))->assertOk()
            ->assertSee('value="'.e($datos['detalles_json']).'"', false);
        $this->assertSame(0, DB::table('compras')->count());
    }

    public function test_reversiona_todo_si_el_stock_supera_el_limite(): void
    {
        [$proveedor, $articulos] = $this->datos();
        $primero = DB::table('stocks')->insertGetId([
            'articulo_id' => $articulos[0], 'punto' => 'Deposito', 'cantidad' => 2, 'precioCto' => 5,
        ]);
        $segundo = DB::table('stocks')->insertGetId([
            'articulo_id' => $articulos[1], 'punto' => 'Deposito', 'cantidad' => 999999999.5, 'precioCto' => 6,
        ]);
        $detalles = [
            ['articulo_id' => $articulos[0], 'precio' => '3', 'cantidad' => 1, 'vence' => '2027-01-01'],
            ['articulo_id' => $articulos[1], 'precio' => '3', 'cantidad' => 1, 'vence' => '2027-01-01'],
        ];

        $this->actingAs(User::factory()->create())
            ->post(route('compras.store'), $this->encabezado($proveedor, $detalles))
            ->assertSessionHasErrors('detalles_json');
        $this->assertSame(0, DB::table('compras')->count());
        $this->assertSame(0, DB::table('detallecpras')->count());
        $this->assertSame(0, DB::table('movimientos')->count());
        $this->assertDatabaseHas('stocks', ['id' => $primero, 'cantidad' => 2, 'precioCto' => 5]);
        $this->assertDatabaseHas('stocks', ['id' => $segundo, 'cantidad' => 999999999.5, 'precioCto' => 6]);
    }
}
