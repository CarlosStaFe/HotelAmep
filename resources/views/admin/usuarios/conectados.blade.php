@extends('adminlte::page')

@section('content_header')
    <nav aria-label="breadcrumb" style="font-size: 14pt">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ url('/admin') }}">Inicio</a></li>
            <li class="breadcrumb-item">Usuarios</li>
            <li class="breadcrumb-item active" aria-current="page">Usuarios conectados</li>
        </ol>
    </nav>
@stop

@section('content')
    <div class="card card-outline card-primary">
        <div class="card-header">
            <h3 class="card-title"><b>Usuarios conectados</b></h3>
            <div class="card-tools">
                <a href="{{ route('usuarios.conectados') }}" class="btn btn-primary">Actualizar</a>
            </div>
        </div>
        <div class="card-body">
            @if (session('success'))
                <div class="alert alert-success" role="status">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
            @endif
            @if ($error)
                <div class="alert alert-danger" role="alert">{{ $error }}</div>
            @else
                <p>Se muestran las sesiones con actividad en los últimos {{ $duracion }} minutos. Un usuario puede aparecer más de una vez.</p>
                <table id="usuariosConectados" class="table table-sm table-bordered table-hover table-striped">
                    <thead>
                        <tr class="bg-primary text-center">
                            <th style="width: 20%;">Usuario</th>
                            <th style="width: 14%;">Ingresos</th>
                            <th style="width: 15%;">Última conexión</th>
                            <th style="width: 12%;">Hora conexión</th>
                            <th style="width: 15%;">Dirección IP</th>
                            <th style="width: 14%;">Última actividad</th>
                            <th style="width: 10%;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($sesiones as $sesion)
                            @php
                                $ultimaConexion = $sesion->usuario->last_login_at?->timezone(config('app.timezone'));
                            @endphp
                            <tr>
                                <td>{{ $sesion->usuario->name }}</td>
                                <td class="text-right">{{ $sesion->usuario->login_count }}</td>
                                <td data-order="{{ $ultimaConexion?->format('Y-m-d') ?? '' }}">{{ $ultimaConexion?->format('d/m/Y') ?? 'Nunca' }}</td>
                                <td data-order="{{ $ultimaConexion?->format('H:i:s') ?? '' }}">{{ $ultimaConexion?->format('H:i:s') ?? 'Nunca' }}</td>
                                <td>{{ $sesion->ip_address ?? 'No disponible' }}</td>
                                <td data-order="{{ $sesion->last_activity }}">{{ \Carbon\Carbon::createFromTimestamp($sesion->last_activity, config('app.timezone'))->format('d/m/Y H:i:s') }}</td>
                                <td class="text-center">
                                    @if (auth()->user()->hasRole('Administrador'))
                                        <form action="{{ route('usuarios.conectados.cerrar', $sesion->user_id) }}" method="POST" onsubmit="return confirm('¿Cerrar esta sesión? Se invalidará Recuérdame para este usuario en todos sus dispositivos.');">
                                            @csrf
                                            @method('DELETE')
                                            <input type="hidden" name="referencia" value="{{ $sesion->referencia }}">
                                            <button type="submit" class="btn btn-danger btn-sm" aria-label="Cerrar sesión de {{ $sesion->usuario->name }}">Cerrar sesión</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
@stop

@section('js')
    @if (! $error)
        <script>
            $(function() {
                $('#usuariosConectados').DataTable({
                    pageLength: 10,
                    order: [[5, 'desc']],
                    columnDefs: [{ targets: 6, orderable: false, searchable: false }],
                    responsive: true,
                    autoWidth: false,
                    language: {
                        emptyTable: 'No hay usuarios conectados',
                        info: 'Mostrando _START_ a _END_ de _TOTAL_ registros',
                        infoEmpty: 'Mostrando 0 a 0 de 0 registros',
                        infoFiltered: '(filtrado de _MAX_ registros)',
                        lengthMenu: 'Mostrar _MENU_ registros',
                        search: 'Buscador:',
                        zeroRecords: 'Sin resultados encontrados',
                        paginate: {
                            first: 'Primero',
                            last: 'Último',
                            next: 'Siguiente',
                            previous: 'Anterior'
                        }
                    }
                });
            });
        </script>
    @endif
@stop
