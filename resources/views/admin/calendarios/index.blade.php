@extends('adminlte::page')

@section('content_header')
    <nav aria-label="breadcrumb" style="font-size: 14pt">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ url('/admin') }}">Inicio</a></li>
            <li class="breadcrumb-item active" aria-current="page">Calendario</li>
            <li class="breadcrumb-item active" aria-current="page">Listado de Reservas</li>
        </ol>
    </nav>
@stop

@section('content')
    <div class="row">
        <div class="col-md-12">
            @if (session('success'))
                <div class="alert alert-success" role="status">{{ session('success') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger" role="alert">
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif
            <div class="card card-outline card-primary">
                <div class="card-header">
                    <h3 class="card-title"><b>Reservas registradas</b></h3>
                    @if (auth()->user()->canAccessMenu('calendarios.calendario'))
                    <div class="card-tools">
                        <a href="{{ route('calendarios.calendario') }}" class="btn btn-primary"
                            aria-label="Calendario">Calendario</a>
                    </div>
                    @endif
                </div>
                <div class="card-body" style="box-sizing: border-box; display: block;">
                    <table id="example1" class="table table-sm table-bordered table-hover table-striped">
                        <thead>
                            <tr style="background-color: #007bff; color: white; text-align: center;">
                                <th style="width: 60px;">Check-in</th>
                                <th style="width: 60px;">Check-out</th>
                                <th style="width: 30px;">Nro.</th>
                                <th style="width: 180px;">Pasajero</th>
                                <th style="width: 250px;">Detalle</th>
                                <th style="width: 50px;">Cochera</th>
                                <th style="width: 60px;">Estado</th>
                                <th style="width: 80px;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($reservas as $reserva)
                                <tr>
                                    <td>{{ \Carbon\Carbon::parse($reserva->fecha_inicio)->format('d-m-Y') }}</td>
                                    <td>{{ \Carbon\Carbon::parse($reserva->fecha_fin)->format('d-m-Y') }}</td>
                                    <td>{{ $reserva->habitacion->numero ?? 'N/A' }}</td>
                                    <td>{{ $reserva->pasajero->apelyNombre ?? 'N/A' }}</td>
                                    <td>{{ $reserva->detalle ?? 'N/A' }}</td>
                                    <td class="text-center">
                                        @if ($reserva->cochera)
                                            <i class="bi bi-car-front text-success" role="img" aria-label="Tiene cochera" title="Tiene cochera"></i>
                                        @else
                                            No
                                        @endif
                                    </td>
                                    <td>
                                        @include('admin.calendarios._estado', ['estado' => $reserva->estado])
                                    </td>
                                    <td style="text-align: center;">
                                        <div class="btn-group" role="group" aria-label="Acciones de la reserva">
                                            <form action="{{ route('reservas.cambiar-estado', $reserva) }}" method="POST">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="estado" value="Confirmada">
                                                <button type="submit" class="btn btn-success" title="Marcar confirmada" aria-label="Marcar reserva como confirmada" @disabled($reserva->estado !== 'Reservada')><i class="bi bi-currency-dollar"></i></button>
                                            </form>
                                            <button type="button" class="btn btn-warning cambiar-habitacion" title="Cambiar habitación" aria-label="Cambiar la habitación de la reserva" data-toggle="modal" data-target="#cambiarHabitacionModal" data-url="{{ route('reservas.cambiar-habitacion', $reserva) }}" data-actual="{{ $reserva->habitacion_id }}" data-disponibles="{{ json_encode($disponibles[$reserva->id]) }}" data-numero="{{ $reserva->habitacion->numero ?? 'N/A' }}" @disabled(!in_array($reserva->estado, ['Reservada', 'Confirmada', 'Ocupada'], true))><i class="bi bi-arrow-left-right"></i></button>
                                            <form action="{{ route('reservas.cambiar-estado', $reserva) }}" method="POST">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="estado" value="Ocupada">
                                                <button type="submit" class="btn btn-info" title="Marcar ocupada" aria-label="Marcar reserva como ocupada" @disabled($reserva->estado !== 'Confirmada')><i class="bi bi-key-fill"></i></button>
                                            </form>
                                            <form action="{{ route('reservas.cambiar-estado', $reserva) }}" method="POST">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="estado" value="Liberada">
                                                <button type="submit" class="btn" style="background-color: #FD7E14; border-color: #FD7E14; color: #fff;" title="Marcar liberada" aria-label="Marcar reserva como liberada" @disabled($reserva->estado !== 'Ocupada')><i class="bi bi-person-walking"></i></button>
                                            </form>
                                            <form action="{{ route('reservas.cambiar-estado', $reserva) }}" method="POST" onsubmit="return confirm('Se liberarán las fechas y se eliminará la reserva. ¿Continuar?');">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="estado" value="Disponible">
                                                <button type="submit" class="btn btn-danger" title="Liberar y eliminar reserva" aria-label="Liberar fechas y eliminar reserva" @disabled(!in_array($reserva->estado, ['Reservada', 'Confirmada', 'Ocupada', 'Liberada'], true))><i class="bi bi-trash"></i></button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="cambiarHabitacionModal" tabindex="-1" role="dialog" aria-labelledby="cambiarHabitacionTitulo" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <form id="cambiarHabitacionForm" method="POST">
                @csrf
                @method('PATCH')
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="cambiarHabitacionTitulo">Cambiar habitación</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                    </div>
                    <div class="modal-body">
                        <p>Habitación actual: <strong id="habitacionActual"></strong></p>
                        <label for="nuevaHabitacion">Nueva habitación <b style="color: red;">(*)</b></label>
                        <select class="form-control" id="nuevaHabitacion" name="habitacion_id" required>
                            <option value="">Seleccione habitación</option>
                            @foreach ($habitaciones as $habitacion)
                                <option value="{{ $habitacion->id }}">{{ $habitacion->numero }}</option>
                            @endforeach
                        </select>
                        <small id="sinHabitaciones" class="text-danger d-none">No hay habitaciones disponibles para las fechas de esta reserva.</small>
                    </div>
                    <div class="modal-footer">
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary">Cambiar</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
@stop

@section('css')
    <style>
        /* Reduce el alto de filas del DataTable */
        #example1 thead th,
        #example1 tbody td {
            padding: 0.35rem 0.5rem;
            line-height: 1.1;
            vertical-align: middle;
        }

        /* Fondo transparente y sin borde en el contenedor */
        #example1_wrapper .dt-buttons {
            background-color: transparent;
            box-shadow: none;
            border: none;
            display: flex;
            justify-content: center;
            /* Centrar los botones */
            gap: 10px;
            /* Espaciado entre botones */
            margin-bottom: 15px;
            /* Separar botones de la tabla */
        }

        /* Estilo personalizado para los botones */
        #example1_wrapper .btn {
            color: #fff;
            /* Color del texto en blanco */
            border-radius: 4px;
            /* Bordes redondeados */
            padding: 5px 15px;
            /* Espaciado interno */
            font-size: 14px;
            /* TamaÃ±o de fuente */
        }

        /* Colores por tipo de botÃ³n */
        .btn-danger {
            background-color: #dc3545;
            border: none;
        }

        .btn-success {
            background-color: #28a745;
            border: none;
        }

        .btn-info {
            background-color: #17a2b8;
            border: none;
        }

        .btn-warning {
            background-color: #ffc107;
            color: #212529;
            border: none;
        }

        .btn-default {
            background-color: #6e7176;
            color: #212529;
            border: none;
        }
    </style>
@stop

@section('js')
    <script>
        $(document).on('click', '.cambiar-habitacion', function() {
            const boton = $(this);
            $('#cambiarHabitacionForm').attr('action', boton.data('url'));
            $('#habitacionActual').text(boton.data('numero'));
            const disponibles = (boton.data('disponibles') || []).map(String);
            $('#nuevaHabitacion').val('').find('option').each(function() {
                const oculta = this.value !== '' && !disponibles.includes(this.value);
                $(this).prop('hidden', oculta).prop('disabled', oculta);
            });
            $('#sinHabitaciones').toggleClass('d-none', disponibles.length > 0);
        });
        $(function() {
            $("#example1").DataTable({
                "pageLength": 10,
                "language": {
                    "emptyTable": "No hay información",
                    "info": "Mostrando _START_ a _END_ de _TOTAL_ Registros",
                    "infoEmpty": "Mostrando 0 a 0 de 0 Registros",
                    "infoFiltered": "(Filtrado de _MAX_ total Registros)",
                    "lengthMenu": "Mostrar _MENU_ Registros",
                    "loadingRecords": "Cargando...",
                    "processing": "Procesando...",
                    "search": "Buscador:",
                    "zeroRecords": "Sin resultados encontrados",
                    "paginate": {
                        "first": "Primero",
                        "last": "Último",
                        "next": "Siguiente",
                        "previous": "Anterior"
                    }
                },
                "responsive": true,
                "lengthChange": true,
                "autoWidth": false
            });
        });
    </script>
@stop
