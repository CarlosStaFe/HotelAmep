@extends('adminlte::page')

@section('content_header')
    <nav aria-label="breadcrumb" style="font-size: 14pt">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ url('/admin') }}">Inicio</a></li>
            <li class="breadcrumb-item active" aria-current="page">Pasajeros</li>
            <li class="breadcrumb-item active" aria-current="page">Listado de Pasajeros</li>
        </ol>
    </nav>
@stop

@section('content')
    <div class="row">
        <div class="col-md-12">
            <div class="card card-outline card-primary">
                <div class="card-header">
                    <h3 class="card-title"><b>Pasajeros registrados</b></h3>

                    @if (auth()->user()->canAccessMenu('pasajeros.create'))
                    <div class="card-tools">
                        <a href="{{ url('/admin/pasajeros/create') }}" class="btn btn-primary"
                            aria-label="Crear Nuevo">Crear Nuevo</a>
                    </div>
                    @endif
                </div>
                <div class="card-body" style="box-sizing: border-box; display: block;">

                    <div id="errorBusquedaPasajeros" class="alert alert-danger" role="alert" hidden></div>
                    <table id="example1" class="table table-sm table-bordered table-hover table-striped">
                        <thead>
                            <tr style="background-color: #007bff; color: white; text-align: center;">
                                <th style="width: 50px;">Nro.</th>
                                <th style="width: 250px;">Apellido y Nombre</th>
                                <th style="width: 50px;">Tipo Doc.</th>
                                <th style="width: 100px;">Documento</th>
                                <th style="width: 100px;">Teléfono</th>
                                <th style="width: 200px;">Email</th>
                                <th style="width: 50px;">Comanda</th>
                                <th style="width: 140px;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>

                </div>
            </div>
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
        $(function() {
            const baseUrl = @json(url('/admin/pasajeros'));
            const tabla = $("#example1").DataTable({
                "pageLength": 10,
                "drawCallback": function() {
                    if ($('#example1_filter input').val().trim() === '') {
                        $('#example1 tbody td.dataTables_empty').text('Ingrese un dato en el buscador');
                    }
                },
                "columns": [
                    { data: 'orden', className: 'text-right' },
                    { data: 'apelyNombre', render: $.fn.dataTable.render.text(), defaultContent: '' },
                    { data: 'tipoDocumento', render: $.fn.dataTable.render.text(), defaultContent: '' },
                    { data: 'documento', render: $.fn.dataTable.render.text(), defaultContent: '' },
                    { data: 'telefono', render: $.fn.dataTable.render.text(), defaultContent: '' },
                    { data: 'email', render: $.fn.dataTable.render.text(), defaultContent: '' },
                    {
                        data: 'usaComanda', className: 'text-center',
                        render: function(valor, tipo) {
                            const texto = valor ? 'Sí' : 'No';
                            return tipo === 'display'
                                ? `<span class="badge badge-${valor ? 'success' : 'danger'}">${texto}</span>`
                                : texto;
                        }
                    },
                    {
                        data: 'id', className: 'text-center', orderable: false, searchable: false,
                        render: function(id, tipo) {
                            if (tipo !== 'display') return '';
                            const url = `${baseUrl}/${encodeURIComponent(id)}`;
                            return `<div class="btn-group" role="group" aria-label="Acciones del pasajero">
                                <a href="${url}" title="Ver pasajero" class="btn btn-success"><i class="bi bi-eye"></i></a>
                                <a href="${url}/edit" title="Editar pasajero" class="btn btn-info"><i class="bi bi-pencil"></i></a>
                            </div>`;
                        }
                    }
                ],
                "language": {
                    "emptyTable": "Sin resultados encontrados",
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
                "autoWidth": false,
                buttons: [{
                        text: '<i class="fas fa-copy"></i> COPIAR',
                        extend: 'copy',
                        className: 'btn btn-default'
                    },
                    {
                        text: '<i class="fas fa-file-pdf"></i> PDF',
                        extend: 'pdf',
                        className: 'btn btn-danger'
                    },
                    {
                        text: '<i class="fas fa-file-csv"></i> CSV',
                        extend: 'csv',
                        className: 'btn btn-info'
                    },
                    {
                        text: '<i class="fas fa-file-excel"></i> EXCEL',
                        extend: 'excel',
                        className: 'btn btn-success'
                    },
                    {
                        text: '<i class="fas fa-print"></i> IMPRIMIR',
                        extend: 'print',
                        className: 'btn btn-warning'
                    }
                ]
            });
            tabla.buttons().container().appendTo('#example1_wrapper .row:eq(0)');

            let espera;
            let solicitud;
            $('#example1_filter input').attr('maxlength', 100).off('.DT').on('input', function() {
                const busqueda = this.value.trim();
                clearTimeout(espera);
                if (solicitud) solicitud.abort();
                $('#errorBusquedaPasajeros').prop('hidden', true).text('');
                tabla.clear().draw();
                if (!busqueda) return;

                $('#example1 tbody td.dataTables_empty').text('Buscando...');
                espera = setTimeout(function() {
                    solicitud = $.ajax({
                        url: @json(route('pasajeros.buscar')),
                        data: { q: busqueda },
                        dataType: 'json'
                    }).done(function(pasajeros) {
                        tabla.clear().rows.add(pasajeros).draw();
                    }).fail(function(xhr, estado) {
                        if (estado === 'abort') return;
                        $('#example1 tbody td.dataTables_empty').text('No se pudo completar la búsqueda');
                        $('#errorBusquedaPasajeros').text('No se pudo buscar pasajeros. Inténtelo nuevamente.').prop('hidden', false);
                    });
                }, 300);
            });
        });
    </script>
@stop
