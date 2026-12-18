@extends('adminlte::page')

@section('content_header')
    <nav aria-label="breadcrumb" style="font-size: 14pt">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ url('/admin') }}">Inicio</a></li>
            <li class="breadcrumb-item active" aria-current="page">Calendario</li>
            <li class="breadcrumb-item active" aria-current="page">Listado de Asignadas</li>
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
                    <h3 class="card-title"><b>Habitaciones asignadas</b></h3>
                    <div class="card-tools">
                        <button type="button" class="btn btn-danger mr-3" id="listarAsignadasPdf"
                            data-toggle="modal" data-target="#listarAsignadasModal">Listar PDF</button>
                        <button type="button" class="btn btn-success mr-3" data-toggle="modal"
                            data-target="#asignarModal">Asignar</button>
                        <a href="{{ url('/admin/pasajeros/index') }}" class="btn btn-primary ml-3"
                            aria-label="Pasajeros">Pasajeros</a>
                    </div>
                </div>
                <div class="card-body" style="box-sizing: border-box; display: block;">
                    <table id="example1" class="table table-sm table-bordered table-hover table-striped">
                        <thead>
                            <tr style="background-color: #007bff; color: white; text-align: center;">
                                <th style="width: 60px;">Check-in</th>
                                <th style="width: 60px;">Check-out</th>
                                <th style="width: 30px;">Nro.</th>
                                <th style="width: 200px;">Pasajero</th>
                                <th style="width: 60px;">Documento</th>
                                <th style="width: 40px;">Comanda</th>
                                <th style="width: 40px;">Pensión</th>
                                <th style="width: 40px;">Celíaco</th>
                                <th style="width: 40px;">Vegetariano</th>
                                <th style="width: 40px;">Diabético</th>
                                <th style="width: 40px;">Estado</th>
                                <th style="width: 40px;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($asignadas as $asignada)
                                @php
                                    $checkin = \Carbon\Carbon::parse($asignada->checkin);
                                    $checkout = \Carbon\Carbon::parse($asignada->checkout);
                                @endphp
                                <tr data-estado="{{ $asignada->estado }}" data-cochera="{{ $asignada->reserva ? ($asignada->reserva->cochera ? 'Sí' : 'No') : 'Sin datos' }}" data-habitacion-id="{{ $asignada->habitacion_id }}" data-reserva-id="{{ $asignada->reserva_id }}">
                                    <td data-order="{{ $checkin->format('Y-m-d') }}"><span class="fecha-checkin">{{ $checkin->format('d-m-Y') }}</span></td>
                                    <td data-order="{{ $checkout->format('Y-m-d') }}"><span class="fecha-checkout">{{ $checkout->format('d-m-Y') }}</span></td>
                                    <td><span class="numero-habitacion" data-habitacion-id="{{ $asignada->habitacion_id }}">{{ $asignada->habitacion->numero ?? 'N/A' }}</span></td>
                                    <td>{{ $asignada->pasajero->apelyNombre ?? 'N/A' }}</td>
                                    <td>{{ $asignada->pasajero->documento ?? 'N/A' }}</td>
                                    <td style="text-align: center;">
                                        <span class="badge {{ $asignada->pasajero->usaComanda ? 'badge-success' : 'badge-danger' }}">{{ $asignada->pasajero->usaComanda ? 'SI' : 'NO' }}</span>
                                    </td>
                                    <td>{{ $asignada->pension ?? 'Sin especificar' }}</td>
                                    <td style="text-align: center;">@if ($asignada->celiaco)<span class="badge badge-success">SI</span>@else No @endif</td>
                                    <td style="text-align: center;">@if ($asignada->vegetariano)<span class="badge badge-success">SI</span>@else No @endif</td>
                                    <td style="text-align: center;">@if ($asignada->diabetico)<span class="badge badge-success">SI</span>@else No @endif</td>
                                    <td style="text-align: left;">
                                        @include('admin.calendarios._estado', ['estado' => $asignada->estado])
                                    </td>
                                    <td style="text-align: center;">
                                        <a href="{{ url('/admin/pasajeros/' . $asignada->pasajero->id) }}" title="Ver pasajero" class="btn btn-success"><i class="bi bi-eye"></i></a>                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="listarAsignadasModal" tabindex="-1" role="dialog" aria-labelledby="listarAsignadasTitulo" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <form id="formListarAsignadas">
                    <div class="modal-header">
                        <h5 class="modal-title" id="listarAsignadasTitulo">Listar habitaciones asignadas</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                    </div>
                    <div class="modal-body">
                        <div id="asignadasPdfMensaje" class="alert alert-warning" role="alert" hidden></div>
                        <div class="form-group">
                            <label for="asignadasPdfCheckin">Check-in</label>
                            <input type="date" id="asignadasPdfCheckin" class="form-control" value="{{ today()->toDateString() }}" required>
                        </div>
                        <div class="form-group">
                            <label for="asignadasPdfCheckout">Check-out</label>
                            <input type="date" id="asignadasPdfCheckout" class="form-control" value="{{ today()->addDays(30)->toDateString() }}" required>
                        </div>
                        <fieldset class="form-group">
                            <legend class="col-form-label pt-0">Estados</legend>
                            @foreach (['Reservada', 'Confirmada', 'Ocupada', 'Liberada'] as $estado)
                                <div class="form-check">
                                    <input type="checkbox" class="form-check-input" id="pdfEstado{{ $estado }}" name="estados_pdf"
                                        value="{{ $estado }}" @checked($estado !== 'Liberada')>
                                    <label class="form-check-label" for="pdfEstado{{ $estado }}">{{ $estado }}</label>
                                </div>
                            @endforeach
                        </fieldset>
                        <small class="form-text text-muted">Incluye estadías que coincidan con el período y con la búsqueda actual del listado.</small>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary" id="generarAsignadasPdf" data-logo-url="{{ asset('assets/img/pinarverde.png') }}">Generar PDF</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="asignarModal" tabindex="-1" role="dialog" aria-labelledby="asignarModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <form action="{{ route('calendarios.asignadas.store') }}" method="POST" onsubmit="return validarAsignacion()">
                    @csrf
                    <input type="hidden" name="formulario" value="asignacion">
                    <div class="modal-header">
                        <h5 class="modal-title" id="asignarModalLabel">Asignar pasajeros a una reserva</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                    </div>
                    <div class="modal-body">
                        @if ($errors->any() && old('formulario') === 'asignacion')
                            <div class="alert alert-danger" role="alert">
                                @foreach ($errors->all() as $error)
                                    <div>{{ $error }}</div>
                                @endforeach
                            </div>
                        @endif
                        <div class="form-group">
                            <label for="asignar_reserva">Reserva <b style="color: red;">(*)</b></label>
                            <select class="form-control" id="asignar_reserva" name="reserva_id" data-anterior="{{ old('reserva_id', '') }}" onchange="cambiarReservaAsignacion()" required>
                                <option value="">Seleccione una reserva</option>
                                @foreach ($reservas as $reserva)
                                    <option value="{{ $reserva->id }}" data-plazas="{{ $reserva->habitacion->plazas }}" data-ocupadas="{{ $plazasOcupadas[$reserva->id] ?? 0 }}" @selected(old('reserva_id') == $reserva->id)>
                                        Habitación {{ $reserva->habitacion->numero }} - {{ \Carbon\Carbon::parse($reserva->fecha_inicio)->format('d-m-Y') }} a {{ \Carbon\Carbon::parse($reserva->fecha_fin)->format('d-m-Y') }} - {{ $reserva->estado }} - {{ $reserva->detalle }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <input type="hidden" id="asignar_pasajero" name="seleccion_actual">
                        <div class="row align-items-center mb-2">
                            <div class="col-12 col-sm-7 mb-2 d-flex align-items-center">
                                <label for="buscarPasajerosAsignacion" class="mb-0 mr-2">Buscar:</label>
                                <input type="search" id="buscarPasajerosAsignacion" class="form-control form-control-sm" placeholder="Apellido, nombre o documento">
                            </div>
                            <div class="col-12 col-sm-5 mb-2 d-flex align-items-center">
                                <label for="asignar_pension" class="mb-0 mr-2 text-nowrap flex-shrink-0">Pensión: <b style="color: red;">(*)</b></label>
                                <select id="asignar_pension" name="pension_actual" class="form-control form-control-sm" style="min-width: 0;" aria-required="true">
                                    <option value="">Seleccione</option>
                                    @foreach (['Completa', 'Media', 'Desayuno', 'Sin pensión'] as $pension)
                                        <option value="{{ $pension }}" @selected(old('pension_actual') === $pension)>{{ $pension }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="row align-items-center mb-2">
                            @foreach (['celiaco' => 'Celíaco', 'vegetariano' => 'Vegetariano', 'diabetico' => 'Diabético'] as $campo => $etiqueta)
                                <div class="col-auto mb-2 form-check ml-3">
                                    <input type="checkbox" class="form-check-input" id="asignar_{{ $campo }}" name="{{ $campo }}_actual" value="1" @checked(old($campo.'_actual'))>
                                    <label class="form-check-label" for="asignar_{{ $campo }}">{{ $etiqueta }}</label>
                                </div>
                            @endforeach
                            <div class="col-auto mb-2 d-flex align-items-center">
                                <label for="asignar_comanda" class="mb-0 mr-2 text-nowrap">Comanda <b style="color: red;">(*)</b></label>
                                <select class="form-control form-control-sm" id="asignar_comanda" name="comanda_actual">
                                    <option value="">Elija</option>
                                    <option value="SI" @selected(old('comanda_actual') === 'SI')>SI</option>
                                    <option value="NO" @selected(old('comanda_actual') === 'NO')>NO</option>
                                </select>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table id="tablaPasajerosAsignacion" class="table table-sm table-bordered table-hover">
                                <thead><tr style="background-color: #007bff; color: white; text-align: center;"><th>Apellido y nombre</th><th>Documento</th><th>Acción</th></tr></thead>
                                <tbody hidden>
                                    @foreach ($pasajeros as $pasajero)
                                        @php
                                            $nacimiento = $pasajero->fechaNacimiento ? \Carbon\Carbon::parse($pasajero->fechaNacimiento)->startOfDay() : null;
                                            $edad = $nacimiento && !$nacimiento->isFuture() ? (int) floor($nacimiento->diffInYears(today())) : null;
                                        @endphp
                                        <tr>
                                            <td>
                                                <label for="asignarSeleccion{{ $pasajero->id }}" class="mb-0 {{ $edad !== null && $edad < 5 ? 'text-danger' : '' }}">
                                                    <input type="radio" id="asignarSeleccion{{ $pasajero->id }}" name="seleccion_pasajero" value="{{ $pasajero->id }}"
                                                        aria-label="Seleccionar {{ $pasajero->apelyNombre }}, documento {{ $pasajero->documento }}"
                                                        data-nombre="{{ $pasajero->apelyNombre }} - {{ $pasajero->documento }} - Edad: {{ $edad ?? 'N/D' }}"
                                                        data-comanda="{{ $pasajero->usaComanda ? 'SI' : 'NO' }}" data-cuenta-pax="{{ $edad !== null && $edad < 5 ? '0' : '1' }}"
                                                        onchange="seleccionarPasajeroAsignacion(this.value)">
                                                    {{ $pasajero->apelyNombre }} <small>(Edad: {{ $edad ?? 'N/D' }})</small>
                                                </label>
                                            </td>
                                            <td>{{ $pasajero->documento }}</td>
                                            <td class="text-center">
                                                @if (auth()->user()->canAccessMenu('pasajeros.index'))
                                                    <a href="{{ route('pasajeros.edit', ['id' => $pasajero->id, 'origen' => 'asignadas']) }}" class="btn btn-success btn-sm"
                                                        onclick="return guardarAsignacionParaEditar()" aria-label="Editar {{ $pasajero->apelyNombre }}, documento {{ $pasajero->documento }}">Editar</a>
                                                @else
                                                    -
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <small id="asignarSeleccionado" class="form-text text-muted" aria-live="polite">Ningún pasajero seleccionado.</small>
                        <small id="tablaPasajerosAsignacionMensaje" class="form-text text-warning" role="status"></small>
                        <div class="form-group mt-2">
                            <button type="button" class="btn btn-primary" onclick="cargarPasajeroAsignacion()">Cargar</button>
                        </div>
                        <div id="asignarMensaje" class="text-danger mb-2" role="alert"></div>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead><tr style="background-color: #007bff; color: white; text-align: center;"><th>Pasajero</th><th>Comanda</th><th>Pensión y alimentación</th><th></th></tr></thead>
                                <tbody id="asignarPasajeros"></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary">Asignar</button>
                    </div>
                </form>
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
        async function generarPdfAsignadas(tabla) {
            const mensaje = document.getElementById('asignadasPdfMensaje');
            const checkin = document.getElementById('asignadasPdfCheckin').value;
            const checkout = document.getElementById('asignadasPdfCheckout').value;
            const estados = new Set(Array.from(document.querySelectorAll('#listarAsignadasModal input[name="estados_pdf"]:checked'), campo => campo.value));
            mensaje.hidden = true;
            mensaje.textContent = '';
            if (!checkin || !checkout || checkin > checkout) {
                mensaje.textContent = 'Seleccione un rango de fechas válido.';
                mensaje.hidden = false;
                return;
            }
            if (!estados.size) {
                mensaje.textContent = 'Seleccione al menos un estado.';
                mensaje.hidden = false;
                return;
            }
            if (typeof pdfMake === 'undefined' || typeof pdfMake.createPdf !== 'function') {
                mensaje.textContent = 'No se pudo cargar la herramienta para generar el PDF.';
                mensaje.hidden = false;
                return;
            }

            const filas = tabla.rows({ search: 'applied', order: 'applied' }).nodes().toArray()
                .filter(fila => estados.has(fila.dataset.estado)
                    && fila.cells[0].dataset.order <= checkout && fila.cells[1].dataset.order >= checkin);
            if (!filas.length) {
                mensaje.textContent = 'No hay asignaciones para incluir en el PDF.';
                mensaje.hidden = false;
                return;
            }

            const encabezados = ['Check-in', 'Check-out', 'Nro.', 'Pasajero', 'Documento', 'Comanda',
                'Pensión', 'Celíaco', 'Vegetariano', 'Diabético', 'Estado', 'Cochera'];
            const columnasCentradas = new Set([2, 5, 7, 8, 9, 11]);
            const grupos = new Map();
            filas.forEach(fila => {
                const datos = Array.from(fila.cells).slice(0, 11).map(celda => celda.textContent.trim());
                for (const columna of [7, 8, 9]) {
                    if (datos[columna] === 'No') datos[columna] = '';
                }
                const clave = JSON.stringify([fila.dataset.habitacionId, fila.dataset.reservaId, datos[0], datos[1]]);
                if (!grupos.has(clave)) grupos.set(clave, []);
                grupos.get(clave).push([...datos, fila.dataset.cochera]);
            });
            const cuerpo = [
                encabezados.map((text, columna) => ({
                    text, bold: true, fillColor: '#eeeeee',
                    ...(columnasCentradas.has(columna) ? { alignment: 'center' } : {}),
                })),
                ...Array.from(grupos.values()).flatMap(grupo => grupo.map((datos, indice) =>
                    indice === 0 ? datos : ['', '', '', ...datos.slice(3, 11), '']
                )).map(fila => fila.map((text, columna) =>
                    columnasCentradas.has(columna) ? { text, alignment: 'center' } : text
                )),
            ];
            const boton = document.getElementById('generarAsignadasPdf');
            boton.disabled = true;
            let logo;
            try {
                const respuesta = await fetch(boton.dataset.logoUrl);
                if (!respuesta.ok) throw new Error(`Error HTTP ${respuesta.status}`);
                const imagen = await respuesta.blob();
                logo = await new Promise((resolve, reject) => {
                    const lector = new FileReader();
                    lector.onload = () => resolve(lector.result);
                    lector.onerror = () => reject(lector.error);
                    lector.readAsDataURL(imagen);
                });
            } catch (error) {
                console.error('No se pudo cargar el logo para el PDF:', error);
                mensaje.textContent = 'No se pudo cargar el logo del hotel para generar el PDF.';
                mensaje.hidden = false;
                return;
            } finally {
                boton.disabled = false;
            }
            pdfMake.createPdf({
                pageSize: 'A4',
                pageOrientation: 'landscape',
                pageMargins: [20, 25, 20, 25],
                content: [
                    {
                        columns: [
                            { image: logo, width: 85 },
                            { text: 'Hotel Pinar del Río', fontSize: 13, bold: true, margin: [10, 12, 0, 0] },
                        ],
                        margin: [0, 0, 0, 10],
                    },
                    { text: 'Habitaciones asignadas', fontSize: 14, bold: true, margin: [0, 0, 0, 10] },
                    { text: `Período: ${checkin.split('-').reverse().join('/')} al ${checkout.split('-').reverse().join('/')} - Estados: ${Array.from(estados).join(', ')}`, margin: [0, 0, 0, 10] },
                    { table: { headerRows: 1, widths: ['auto', 'auto', 'auto', '*', 'auto', 'auto', 'auto', 'auto', 'auto', 'auto', 'auto', 'auto'], body: cuerpo } },
                ],
                defaultStyle: { fontSize: 7 },
            }).download('habitaciones_asignadas.pdf');
        }

        function ocultarValoresRepetidos(filas) {
            let checkinAnterior = null;
            let checkoutAnterior = null;
            let habitacionAnterior = null;

            filas.each(function(fila) {
                const checkin = fila.querySelector('.fecha-checkin');
                const checkout = fila.querySelector('.fecha-checkout');
                const habitacion = fila.querySelector('.numero-habitacion');
                checkin.style.visibility = checkin.textContent === checkinAnterior ? 'hidden' : '';
                checkout.style.visibility = checkout.textContent === checkoutAnterior ? 'hidden' : '';
                const fechasVisibles = checkin.style.visibility !== 'hidden' && checkout.style.visibility !== 'hidden';
                habitacion.style.visibility = habitacion.dataset.habitacionId === habitacionAnterior && !fechasVisibles ? 'hidden' : '';
                checkinAnterior = checkin.textContent;
                checkoutAnterior = checkout.textContent;
                habitacionAnterior = habitacion.dataset.habitacionId;
            });
        }

        $(function() {
            const tablaAsignadas = $("#example1").DataTable({
                "pageLength": 10,
                "drawCallback": function() {
                    ocultarValoresRepetidos(this.api().rows({ page: 'current' }).nodes());
                },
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
            document.getElementById('formListarAsignadas').addEventListener('submit', function(event) {
                event.preventDefault();
                generarPdfAsignadas(tablaAsignadas);
            });
        });
    </script>
    <script>
        const pasajerosDisponiblesAsignacion = new Map();
        @include('admin.calendarios._busqueda_pasajeros')

        function seleccionarPasajeroAsignacion(id) {
            const pasajero = document.getElementById('asignar_pasajero');
            const seleccionado = pasajerosDisponiblesAsignacion.get(String(id));
            for (const radio of pasajerosDisponiblesAsignacion.values()) radio.checked = radio === seleccionado;
            pasajero.value = seleccionado ? seleccionado.value : '';
            pasajero.dataset.nombre = seleccionado ? seleccionado.dataset.nombre : '';
            pasajero.dataset.cuentaPax = seleccionado ? seleccionado.dataset.cuentaPax : '';
            document.getElementById('asignarSeleccionado').textContent = seleccionado
                ? `Seleccionado: ${seleccionado.dataset.nombre}` : 'Ningún pasajero seleccionado.';
            document.getElementById('asignar_comanda').value = seleccionado ? seleccionado.dataset.comanda : '';
            return Boolean(seleccionado);
        }

        function establecerPreferenciasAsignacion(preferencias) {
            document.getElementById('asignar_pension').value = preferencias.pension || '';
            for (const campo of ['celiaco', 'vegetariano', 'diabetico']) {
                document.getElementById(`asignar_${campo}`).checked =
                    String(preferencias[campo]) === '1' || preferencias[campo] === true;
            }
        }

        function datosReservaAsignacion() {
            const reserva = document.getElementById('asignar_reserva');
            if (!reserva.value) return null;
            const datos = reserva.options[reserva.selectedIndex].dataset;
            if (datos.plazas === '' || !Number.isInteger(Number(datos.plazas)) || Number(datos.plazas) < 0) return null;
            return { plazas: Number(datos.plazas), ocupadas: Number(datos.ocupadas) };
        }

        function contarPasajerosAsignacion() {
            return Array.from(document.getElementById('asignarPasajeros').rows)
                .filter(fila => fila.dataset.cuentaPax !== '0').length;
        }

        function cambiarReservaAsignacion() {
            const reserva = document.getElementById('asignar_reserva');
            const mensaje = document.getElementById('asignarMensaje');
            const cantidad = contarPasajerosAsignacion();
            const datos = datosReservaAsignacion();
            mensaje.textContent = '';
            if (cantidad > 0 && (!datos || datos.ocupadas + cantidad > datos.plazas)) {
                reserva.value = reserva.dataset.anterior;
                mensaje.textContent = 'No se puede cambiar de reserva: quite pasajeros o elija una habitación con suficientes plazas.';
                return;
            }
            reserva.dataset.anterior = reserva.value;
        }

        function cargarPasajeroAsignacion(restaurar = false) {
            const reserva = document.getElementById('asignar_reserva');
            const pasajero = document.getElementById('asignar_pasajero');
            const comanda = document.getElementById('asignar_comanda');
            const pension = document.getElementById('asignar_pension');
            const cuerpo = document.getElementById('asignarPasajeros');
            const mensaje = document.getElementById('asignarMensaje');
            mensaje.textContent = '';

            if (!restaurar && !reserva.value) {
                mensaje.textContent = 'Seleccione una reserva.';
                reserva.focus();
                return;
            }
            if (!pasajero.value || !comanda.value) {
                mensaje.textContent = 'Seleccione un pasajero y una opción de comanda.';
                return;
            }
            if (Array.from(cuerpo.rows).some(fila => fila.dataset.pasajeroId === pasajero.value)) {
                mensaje.textContent = 'El pasajero ya está en la lista.';
                return;
            }

            if (!restaurar && !pension.value) {
                mensaje.textContent = 'Seleccione una pensión para el pasajero.';
                pension.focus();
                return;
            }
            const cuentaPax = pasajero.dataset.cuentaPax !== '0';
            const datos = datosReservaAsignacion();
            if (!restaurar && !datos) {
                mensaje.textContent = 'No se pudo determinar la cantidad de plazas de la habitación.';
                return;
            }
            if (!restaurar && cuentaPax && datos.ocupadas + contarPasajerosAsignacion() >= datos.plazas) {
                mensaje.textContent = `La habitación tiene ${datos.plazas} plaza(s); no se pueden agregar más pasajeros.`;
                return;
            }

            const fila = document.createElement('tr');
            fila.dataset.pasajeroId = pasajero.value;
            fila.dataset.cuentaPax = cuentaPax ? '1' : '0';
            fila.dataset.comanda = comanda.value;
            fila.dataset.pension = pension.value;
            for (const campo of ['celiaco', 'vegetariano', 'diabetico']) {
                fila.dataset[campo] = document.getElementById(`asignar_${campo}`).checked ? '1' : '0';
            }
            const nombre = document.createElement('td');
            nombre.textContent = pasajero.dataset.nombre.trim();
            const etiquetaNombre = nombre.textContent;
            if (!cuentaPax) nombre.textContent += ' (menor de 5 años, no cuenta como pasajero)';
            const opcion = document.createElement('td');
            opcion.textContent = comanda.value;
            for (const [campo, valor] of [['id', pasajero.value], ['comanda', comanda.value]]) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = `pasajeros[p${pasajero.value}][${campo}]`;
                input.value = valor;
                opcion.appendChild(input);
            }
            const preferencias = document.createElement('td');
            preferencias.textContent = [
                fila.dataset.pension || 'Sin pensión indicada',
                ...(fila.dataset.celiaco === '1' ? ['Celíaco'] : []),
                ...(fila.dataset.vegetariano === '1' ? ['Vegetariano'] : []),
                ...(fila.dataset.diabetico === '1' ? ['Diabético'] : []),
            ].join(' · ');
            for (const campo of ['pension', 'celiaco', 'vegetariano', 'diabetico']) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = `pasajeros[p${pasajero.value}][${campo}]`;
                input.value = fila.dataset[campo];
                preferencias.appendChild(input);
            }
            const acciones = document.createElement('td');
            const quitar = document.createElement('button');
            quitar.type = 'button';
            quitar.className = 'btn btn-sm btn-outline-danger';
            quitar.textContent = 'Quitar';
            quitar.setAttribute('aria-label', `Quitar a ${etiquetaNombre}`);
            quitar.addEventListener('click', () => { fila.remove(); mensaje.textContent = ''; });
            acciones.appendChild(quitar);
            fila.appendChild(nombre);
            fila.appendChild(opcion);
            fila.appendChild(preferencias);
            fila.appendChild(acciones);
            cuerpo.appendChild(fila);
            establecerPreferenciasAsignacion({});
        }

        function validarAsignacion() {
            const mensaje = document.getElementById('asignarMensaje');
            const reserva = document.getElementById('asignar_reserva');
            if (!reserva.value) {
                mensaje.textContent = 'Seleccione una reserva.';
                return false;
            }
            if (document.getElementById('asignarPasajeros').rows.length === 0) {
                mensaje.textContent = 'Asigne al menos un pasajero.';
                return false;
            }
            if (Array.from(document.getElementById('asignarPasajeros').rows).some(fila => !fila.dataset.pension)) {
                mensaje.textContent = 'Cada pasajero debe tener una pensión. Quite y vuelva a cargar los pasajeros sin pensión.';
                return false;
            }
            const datos = datosReservaAsignacion();
            if (!datos || datos.ocupadas + contarPasajerosAsignacion() > datos.plazas) {
                mensaje.textContent = 'La cantidad de pasajeros supera las plazas de la habitación o su capacidad no está definida.';
                return false;
            }
            mensaje.textContent = '';
            return true;
        }

        function limpiarFormularioAsignacion() {
            document.getElementById('asignarPasajeros').replaceChildren();
            document.getElementById('asignarMensaje').textContent = '';
            ['asignar_reserva', 'asignar_comanda', 'buscarPasajerosAsignacion'].forEach(id => {
                document.getElementById(id).value = '';
            });
            seleccionarPasajeroAsignacion('');
            establecerPreferenciasAsignacion({});
            document.getElementById('asignar_reserva').dataset.anterior = '';
            document.querySelectorAll('#asignarModal .alert-danger').forEach(alerta => alerta.remove());
        }

        function guardarAsignacionParaEditar() {
            const valor = id => document.getElementById(id).value;
            const borrador = {
                reserva: valor('asignar_reserva'),
                seleccionado: valor('asignar_pasajero'),
                comanda: valor('asignar_comanda'),
                pension: valor('asignar_pension'),
                celiaco: document.getElementById('asignar_celiaco').checked,
                vegetariano: document.getElementById('asignar_vegetariano').checked,
                diabetico: document.getElementById('asignar_diabetico').checked,
                asignaciones: Array.from(document.getElementById('asignarPasajeros').rows)
                    .map(fila => ({
                        id: fila.dataset.pasajeroId, comanda: fila.dataset.comanda, pension: fila.dataset.pension,
                        celiaco: fila.dataset.celiaco, vegetariano: fila.dataset.vegetariano, diabetico: fila.dataset.diabetico,
                    })),
            };
            try {
                sessionStorage.setItem('asignacionPendiente', JSON.stringify(borrador));
                return true;
            } catch (error) {
                console.error('No se pudo guardar la asignación temporal:', error);
                document.getElementById('asignarMensaje').textContent =
                    'No se pudo conservar la asignación. No se abrió la edición del pasajero.';
                return false;
            }
        }

        function restaurarAsignacionTrasEditar() {
            let borrador;
            try {
                borrador = JSON.parse(sessionStorage.getItem('asignacionPendiente'));
            } catch (error) {
                console.error('No se pudo recuperar la asignación temporal:', error);
            }
            $('#asignarModal').modal('show');
            if (!borrador || !Array.isArray(borrador.asignaciones)) {
                document.getElementById('asignarMensaje').textContent = 'No se pudo recuperar la asignación temporal.';
                return;
            }
            const reserva = document.getElementById('asignar_reserva');
            reserva.value = borrador.reserva;
            reserva.dataset.anterior = reserva.value;
            let noRecuperados = Boolean(borrador.reserva && reserva.value !== borrador.reserva);
            for (const asignacion of borrador.asignaciones) {
                const cantidadAnterior = document.getElementById('asignarPasajeros').rows.length;
                if (seleccionarPasajeroAsignacion(asignacion.id)) {
                    document.getElementById('asignar_comanda').value = asignacion.comanda;
                    establecerPreferenciasAsignacion(asignacion);
                    cargarPasajeroAsignacion(true);
                }
                if (document.getElementById('asignarPasajeros').rows.length === cantidadAnterior) noRecuperados = true;
            }
            if (borrador.seleccionado && !seleccionarPasajeroAsignacion(borrador.seleccionado)) noRecuperados = true;
            if (!borrador.seleccionado) seleccionarPasajeroAsignacion('');
            document.getElementById('asignar_comanda').value = borrador.comanda;
            establecerPreferenciasAsignacion(borrador);
            if (noRecuperados) {
                document.getElementById('asignarMensaje').textContent =
                    'No se pudieron recuperar todos los datos. Revise la reserva y los pasajeros antes de asignar.';
                return;
            }
            try {
                sessionStorage.removeItem('asignacionPendiente');
            } catch (error) {
                console.error('No se pudo eliminar la asignación temporal:', error);
                document.getElementById('asignarMensaje').textContent = 'No se pudo eliminar la copia temporal de la asignación.';
                return;
            }
            const url = new URL(window.location.href);
            url.searchParams.delete('volver_modal');
            window.history.replaceState(null, '', url);
        }

        $(function() {
            document.querySelectorAll('#tablaPasajerosAsignacion input[name="seleccion_pasajero"]').forEach(radio => {
                pasajerosDisponiblesAsignacion.set(radio.value, radio);
            });
            iniciarBusquedaPasajeros('buscarPasajerosAsignacion', 'tablaPasajerosAsignacion', 'tablaPasajerosAsignacionMensaje', 'asignarModal');
            $('#asignarModal').on('hidden.bs.modal', limpiarFormularioAsignacion);
            @if ($errors->any() && old('formulario') === 'asignacion')
                const comandaActual = document.getElementById('asignar_comanda').value;
                const preferenciasActuales = {
                    pension: document.getElementById('asignar_pension').value,
                    celiaco: document.getElementById('asignar_celiaco').checked,
                    vegetariano: document.getElementById('asignar_vegetariano').checked,
                    diabetico: document.getElementById('asignar_diabetico').checked,
                };
                let noRecuperados = false;
                Object.values(@json(old('pasajeros', []))).forEach(asignacion => {
                    const cantidadAnterior = document.getElementById('asignarPasajeros').rows.length;
                    if (!asignacion || typeof asignacion !== 'object' || !seleccionarPasajeroAsignacion(asignacion.id)) {
                        noRecuperados = true;
                        return;
                    }
                    document.getElementById('asignar_comanda').value = asignacion.comanda;
                    establecerPreferenciasAsignacion(asignacion);
                    cargarPasajeroAsignacion(true);
                    if (document.getElementById('asignarPasajeros').rows.length === cantidadAnterior) noRecuperados = true;
                });
                const seleccionadoActual = @json(old('seleccion_actual', ''));
                if (seleccionadoActual && !seleccionarPasajeroAsignacion(seleccionadoActual)) noRecuperados = true;
                if (!seleccionadoActual) seleccionarPasajeroAsignacion('');
                document.getElementById('asignar_comanda').value = comandaActual;
                establecerPreferenciasAsignacion(preferenciasActuales);
                if (noRecuperados) document.getElementById('asignarMensaje').textContent = 'No se pudieron recuperar todos los pasajeros. Revise la lista antes de asignar.';
                $('#asignarModal').modal('show');
            @elseif (request()->query('volver_modal') === '1')
                restaurarAsignacionTrasEditar();
            @endif
        });
    </script>
@stop
