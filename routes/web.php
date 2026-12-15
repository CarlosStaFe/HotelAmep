<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;

Route::get('/', function () {
    return view('index');
});

Route::post('/contacto', function (\Illuminate\Http\Request $request) {
    $data = $request->validate([
        'name' => ['required', 'string', 'max:100'],
        'email' => ['required', 'email', 'max:255'],
        'subject' => ['required', 'string', 'max:150'],
        'message' => ['required', 'string', 'max:5000'],
    ]);

    \Illuminate\Support\Facades\Log::info('Mensaje recibido desde el formulario de contacto.', $data);

    return back()->with('success', 'Su mensaje ha sido recibido. Nos pondremos en contacto pronto.');
})->name('contact.send');

Auth::routes();

Route::get('/home', [App\Http\Controllers\AdminController::class, 'index'])
->name('home')
->middleware('auth');

//RUTA PARA EL ADMIN
Route::get('/admin', [App\Http\Controllers\AdminController::class, 'index'])
->name('admin.index')
->middleware('auth');

Route::middleware(['auth', App\Http\Middleware\AuthorizeMenuAccess::class])->group(function () {

Route::get('/admin/permisos', [App\Http\Controllers\MenuAccessController::class, 'index'])
->name('permisos.index');
Route::put('/admin/permisos/{usuario}', [App\Http\Controllers\MenuAccessController::class, 'update'])
->name('permisos.update');

//RUTA PARA USUARIOS
Route::get('/admin/usuarios/index', [App\Http\Controllers\UsuarioController::class, 'index'])
->name('usuarios.index')
->middleware('auth');
Route::get('/admin/usuarios/create', [App\Http\Controllers\UsuarioController::class, 'create'])
->name('usuarios.create')
->middleware('auth');
Route::post('/admin/usuarios/create', [App\Http\Controllers\UsuarioController::class, 'store'])
->name('usuarios.store')
->middleware('auth');
Route::get('/admin/usuarios/conectados', [App\Http\Controllers\UsuarioController::class, 'conectados'])
->name('usuarios.conectados')
->middleware('auth');
Route::delete('/admin/usuarios/conectados/{usuario}/sesion', [App\Http\Controllers\UsuarioController::class, 'cerrarSesionConectada'])
->name('usuarios.conectados.cerrar')
->middleware('auth');
Route::get('/admin/usuarios/{id}', [App\Http\Controllers\UsuarioController::class, 'show'])
->name('usuarios.show')
->middleware('auth');
Route::get('/admin/usuarios/{id}/edit', [App\Http\Controllers\UsuarioController::class, 'edit'])
->name('usuarios.edit')
->middleware('auth');
Route::put('/admin/usuarios/{id}', [App\Http\Controllers\UsuarioController::class, 'update'])
->name('usuarios.update')
->middleware('auth');

//RUTAS PARA RUBROS
Route::get('/admin/rubros/index', [App\Http\Controllers\RubroController::class, 'index'])
->name('rubros.index')
->middleware('auth');
Route::get('/admin/rubros/create', [App\Http\Controllers\RubroController::class, 'create'])
->name('rubros.create')
->middleware('auth');
Route::post('/admin/rubros/create', [App\Http\Controllers\RubroController::class, 'store'])
->name('rubros.store')
->middleware('auth');
Route::get('/admin/rubros/{id}', [App\Http\Controllers\RubroController::class, 'show'])
->name('rubros.show')
->middleware('auth');
Route::get('/admin/rubros/{id}/edit', [App\Http\Controllers\RubroController::class, 'edit'])
->name('rubros.edit')
->middleware('auth');
Route::get('/admin/rubros/{id}/delete', [App\Http\Controllers\RubroController::class, 'delete'])
->name('rubros.delete')
->middleware('auth');
Route::put('/admin/rubros/{id}', [App\Http\Controllers\RubroController::class, 'update'])
->name('rubros.update')
->middleware('auth');
Route::delete('/admin/rubros/{id}', [App\Http\Controllers\RubroController::class, 'destroy'])
->name('rubros.destroy')
->middleware('auth');

//RUTAS PARA SUBRUBROS
Route::get('/admin/subrubros/index', [App\Http\Controllers\SubrubroController::class, 'index'])
->name('subrubros.index')
->middleware('auth');
Route::get('/admin/subrubros/create', [App\Http\Controllers\SubrubroController::class, 'create'])
->name('subrubros.create')
->middleware('auth');
Route::post('/admin/subrubros/create', [App\Http\Controllers\SubrubroController::class, 'store'])
->name('subrubros.store')
->middleware('auth');
Route::get('/admin/subrubros/{id}', [App\Http\Controllers\SubrubroController::class, 'show'])
->name('subrubros.show')
->middleware('auth');
Route::get('/admin/subrubros/{id}/edit', [App\Http\Controllers\SubrubroController::class, 'edit'])
->name('subrubros.edit')
->middleware('auth');
Route::get('/admin/subrubros/{id}/delete', [App\Http\Controllers\SubrubroController::class, 'delete'])
->name('subrubros.delete')
->middleware('auth');
Route::put('/admin/subrubros/{id}', [App\Http\Controllers\SubrubroController::class, 'update'])
->name('subrubros.update')
->middleware('auth');
Route::delete('/admin/subrubros/{id}', [App\Http\Controllers\SubrubroController::class, 'destroy'])
->name('subrubros.destroy')
->middleware('auth');

//RUTA PARA ARTICULOS
Route::get('/admin/articulos/index', [App\Http\Controllers\ArticuloController::class, 'index'])
->name('articulos.index')
->middleware('auth');
Route::get('/admin/articulos/create', [App\Http\Controllers\ArticuloController::class, 'create'])
->name('articulos.create')
->middleware('auth');
Route::get('/admin/articulos/listar-ajustes', [App\Http\Controllers\ArticuloController::class, 'listarAjustes'])
->name('articulos.listar-ajustes')
->middleware('auth');
Route::post('/admin/articulos/create', [App\Http\Controllers\ArticuloController::class, 'store'])
->name('articulos.store')
->middleware('auth');
Route::get('/admin/articulos/{id}', [App\Http\Controllers\ArticuloController::class, 'show'])
->name('articulos.show')
->middleware('auth');
Route::get('/admin/articulos/{id}/edit', [App\Http\Controllers\ArticuloController::class, 'edit'])
->name('articulos.edit')
->middleware('auth');
Route::get('/admin/articulos/{id}/delete', [App\Http\Controllers\ArticuloController::class, 'delete'])
->name('articulos.delete')
->middleware('auth');
Route::put('/admin/articulos/{id}', [App\Http\Controllers\ArticuloController::class, 'update'])
->name('articulos.update')
->middleware('auth');
Route::delete('/admin/articulos/{id}', [App\Http\Controllers\ArticuloController::class, 'destroy'])
->name('articulos.destroy')
->middleware('auth');
Route::get('/admin/articulos/{id}/ajuste', [App\Http\Controllers\ArticuloController::class, 'ajuste'])
->name('articulos.ajuste')
->middleware('auth');
Route::get('/admin/articulos/{id}/mover', [App\Http\Controllers\ArticuloController::class, 'mover'])
->name('articulos.mover')
->middleware('auth');
Route::post('/admin/articulos/{id}/mover', [App\Http\Controllers\ArticuloController::class, 'grabarMovimiento'])
->name('articulos.grabar-movimiento')
->middleware('auth');
Route::post('/admin/articulos/{id}/grabar-ajuste', [App\Http\Controllers\ArticuloController::class, 'grabar'])
->name('articulos.grabar')
->middleware('auth');
Route::get('/admin/articulos/{id}/modificar-precios', [App\Http\Controllers\ArticuloController::class, 'precio'])
->name('articulos.precio')
->middleware('auth');
Route::post('/admin/articulos/{id}/grabar-precio', [App\Http\Controllers\ArticuloController::class, 'grabarPrecio'])
->name('articulos.grabar-precio')
->middleware('auth');

//RUTA PARA PROVEEDORES
Route::get('/admin/proveedores/index', [App\Http\Controllers\ProveedorController::class, 'index'])
->name('proveedores.index')
->middleware('auth');
Route::get('/admin/proveedores/create', [App\Http\Controllers\ProveedorController::class, 'create'])
->name('proveedores.create')
->middleware('auth');
Route::post('/admin/proveedores/create', [App\Http\Controllers\ProveedorController::class, 'store'])
->name('proveedores.store')
->middleware('auth');
Route::get('/admin/proveedores/{id}', [App\Http\Controllers\ProveedorController::class, 'show'])
->name('proveedores.show')
->middleware('auth');
Route::get('/admin/proveedores/{id}/edit', [App\Http\Controllers\ProveedorController::class, 'edit'])
->name('proveedores.edit')
->middleware('auth');
Route::get('/admin/proveedores/{id}/delete', [App\Http\Controllers\ProveedorController::class, 'delete'])
->name('proveedores.delete')
->middleware('auth');
Route::put('/admin/proveedores/{id}', [App\Http\Controllers\ProveedorController::class, 'update'])
->name('proveedores.update')
->middleware('auth');
Route::delete('/admin/proveedores/{id}', [App\Http\Controllers\ProveedorController::class, 'destroy'])
->name('proveedores.destroy')
->middleware('auth');

Route::get('/admin/compras/create', [App\Http\Controllers\ProveedorController::class, 'compras'])
->name('compras.create')
->middleware('auth');
Route::get('/admin/compras/verificar-duplicado', [App\Http\Controllers\CompraController::class, 'verificarDuplicado'])
->name('compras.verificar-duplicado')
->middleware('auth');
Route::get('/admin/compras/{id}/edit', [App\Http\Controllers\CompraController::class, 'edit'])
->whereNumber('id')
->name('compras.edit')
->middleware('auth');
Route::put('/admin/compras/{id}', [App\Http\Controllers\CompraController::class, 'update'])
->whereNumber('id')
->name('compras.update')
->middleware('auth');
Route::get('/admin/compras/index', [App\Http\Controllers\CompraController::class, 'index'])
->name('compras.index')
->middleware('auth');
Route::get('/admin/compras/{id}', [App\Http\Controllers\CompraController::class, 'show'])
->whereNumber('id')
->name('compras.show')
->middleware('auth');
Route::patch('/admin/compras/{id}/pagar', [App\Http\Controllers\CompraController::class, 'marcarPagada'])
->whereNumber('id')
->name('compras.pagar')
->middleware('auth');
Route::post('/admin/compras', [App\Http\Controllers\CompraController::class, 'store'])
->name('compras.store')
->middleware('auth');

//RUTA PARA CALENDARIO
Route::get('/admin/calendarios/calendario', [App\Http\Controllers\CalendarioController::class, 'calendario'])
->name('calendarios.calendario')
->middleware('auth');
Route::get('/admin/calendarios/index', [App\Http\Controllers\CalendarioController::class, 'index'])
->name('calendarios.index')
->middleware('auth');
Route::get('/admin/calendarios/disponibilidad', [App\Http\Controllers\CalendarioController::class, 'disponibilidad'])
->name('calendarios.disponibilidad')
->middleware('auth');
Route::get('/admin/calendarios/asignar', [App\Http\Controllers\CalendarioController::class, 'asignadas'])
->name('calendarios.asignadas')
->middleware('auth');
Route::post('/admin/calendarios/asignadas', [App\Http\Controllers\CalendarioController::class, 'agregarAsignadas'])
->name('calendarios.asignadas.store')
->middleware('auth');
Route::delete('/admin/calendarios/asignadas/{asignada}', [App\Http\Controllers\CalendarioController::class, 'eliminarAsignada'])
->name('calendarios.asignadas.destroy')
->middleware('auth');
Route::post('/admin/calendarios/disponibilidad', [App\Http\Controllers\CalendarioController::class, 'store'])
->name('calendarios.store')
->middleware('auth');
Route::post('/admin/calendarios/reservar', [App\Http\Controllers\CalendarioController::class, 'reservar'])
->name('calendarios.reservar')
->middleware('auth');
Route::patch('/admin/reservas/{reserva}/estado', [App\Http\Controllers\ReservaController::class, 'cambiarEstado'])
->name('reservas.cambiar-estado')
->middleware('auth');
Route::patch('/admin/reservas/{reserva}/habitacion', [App\Http\Controllers\ReservaController::class, 'cambiarHabitacion'])
->name('reservas.cambiar-habitacion')
->middleware('auth');

//RUTAS PARA PASAJEROS
Route::get('/admin/pasajeros/index', [App\Http\Controllers\PasajeroController::class, 'index'])
->name('pasajeros.index')
->middleware('auth');
Route::get('/admin/pasajeros/buscar', [App\Http\Controllers\PasajeroController::class, 'buscar'])
->name('pasajeros.buscar')
->middleware('auth');
Route::get('/admin/pasajeros/create', [App\Http\Controllers\PasajeroController::class, 'create'])
->name('pasajeros.create')
->middleware('auth');
Route::post('/admin/pasajeros/create', [App\Http\Controllers\PasajeroController::class, 'store'])
->name('pasajeros.store')
->middleware('auth');
Route::get('/admin/pasajeros/{id}', [App\Http\Controllers\PasajeroController::class, 'show'])
->name('pasajeros.show')
->middleware('auth');
Route::get('/admin/pasajeros/{id}/edit', [App\Http\Controllers\PasajeroController::class, 'edit'])
->name('pasajeros.edit')
->middleware('auth');
Route::get('/admin/pasajeros/{id}/delete', [App\Http\Controllers\PasajeroController::class, 'delete'])
->name('pasajeros.delete')
->middleware('auth');
Route::put('/admin/pasajeros/{id}', [App\Http\Controllers\PasajeroController::class, 'update'])
->name('pasajeros.update')
->middleware('auth');
Route::delete('/admin/pasajeros/{id}', [App\Http\Controllers\PasajeroController::class, 'destroy'])
->name('pasajeros.destroy')
->middleware('auth');
//RUTAS PARA PASAJEROS (AJAX)
Route::get('/admin/pasajeros/habitacion/{habitacion}', [App\Http\Controllers\PasajeroController::class, 'getByHabitacion'])
->name('pasajeros.habitacion')
->middleware('auth');

//RUTAS PARA COMANDAS
Route::get('/admin/comandas/index', [App\Http\Controllers\ComandaController::class, 'index'])
->name('comandas.index')
->middleware('auth');
Route::get('/admin/comandas/cargar', [App\Http\Controllers\ArticuloController::class, 'cargarArticulos'])
->name('comandas.cargar')
->middleware('auth');
Route::get('/admin/comandas/comanda', [App\Http\Controllers\ArticuloController::class, 'comanda'])
->name('comandas.comanda')
->middleware('auth');
Route::post('/admin/comandas', [App\Http\Controllers\ComandaController::class, 'store'])
->name('comandas.store')
->middleware('auth');
Route::post('/admin/comandas/cerrar', [App\Http\Controllers\ComandaController::class, 'cerrar'])
->name('comandas.cerrar')
->middleware('auth');

// RUTA PARA CAJA
Route::get('/admin/caja', [App\Http\Controllers\CajaController::class, 'index'])
->name('caja.index')
->middleware('auth');
Route::patch('/admin/caja/{caja}/control', [App\Http\Controllers\CajaController::class, 'actualizarControl'])
->name('caja.control')
->middleware('auth');

//RUTAS PARA LOCALIDADES (AJAX)
Route::get('/admin/localidades/provincia/{idProv}', [App\Http\Controllers\LocalidadController::class, 'getLocalidades'])
->name('localidades.provincia')
->middleware('auth');
Route::get('/admin/localidades/codigos-postales/{idLocal}', [App\Http\Controllers\LocalidadController::class, 'getCodigosPostales'])
->name('localidades.codigos_postales')
->middleware('auth');

//RUTAS PARA COPIAS DE SEGURIDAD
Route::get('/admin/copias/index', [App\Http\Controllers\CopiaSeguridadController::class, 'index'])
->name('copias.index')
->middleware('auth');
Route::post('/admin/copias/crear', [App\Http\Controllers\CopiaSeguridadController::class, 'store'])
->name('copias.store')
->middleware('auth');
Route::get('/admin/copias/restaurar', [App\Http\Controllers\CopiaSeguridadController::class, 'restaurarForm'])
->name('copias.restaurar')
->middleware('auth');
Route::post('/admin/copias/restaurar', [App\Http\Controllers\CopiaSeguridadController::class, 'restaurar'])
->name('copias.restaurar.post')
->middleware('auth');
Route::get('/admin/copias/descargar/{nombre}', [App\Http\Controllers\CopiaSeguridadController::class, 'descargar'])
->name('copias.descargar')
->middleware('auth');
Route::delete('/admin/copias/{nombre}', [App\Http\Controllers\CopiaSeguridadController::class, 'destroy'])
->name('copias.destroy')
->middleware('auth');
});