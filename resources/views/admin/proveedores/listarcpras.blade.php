@extends('adminlte::page')

@section('content_header')
    <nav aria-label="breadcrumb" style="font-size: 14pt">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ url('/admin') }}">Inicio</a></li>
            <li class="breadcrumb-item active" aria-current="page">Compras</li>
            <li class="breadcrumb-item active" aria-current="page">Listado de Compras</li>
        </ol>
    </nav>
@stop

@section('content')
    @php
        $idConError = old('compra_id');
        $compraConError = is_scalar($idConError) && $errors->has('datos_pago')
            ? $compras->first(fn ($item) => (string) $item->id === (string) $idConError && $item->estado === 'Pendiente')
            : null;
        $datosPagoAnteriores = is_string(old('datos_pago')) ? old('datos_pago') : '';
        $hoy = today();
    @endphp
    <div class="row">
        <div class="col-md-12">
            @if (session('success'))
                <div class="alert alert-success" role="status">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
            @endif
            @if ($errors->has('datos_pago') && ! $compraConError)
                <div class="alert alert-danger" role="alert">{{ $errors->first('datos_pago') }}</div>
            @endif
            <div class="card card-outline card-primary">
                <div class="card-header">
                    <h3 class="card-title"><b>Compras registradas</b></h3>

                    <div class="card-tools">
                        <button type="button" class="btn btn-danger mr-2" data-toggle="modal"
                            data-target="#listarComprasModal">Listar Compras</button>
                        @if (auth()->user()->canAccessMenu('compras.create'))
                        <a href="{{ route('compras.create') }}" class="btn btn-primary"
                            aria-label="Crear Nuevo">Crear Nuevo</a>
                        @endif
                    </div>
                </div>

                <div class="card-body" style="box-sizing: border-box; display: block;">
                    <table id="example1" class="table table-sm table-bordered table-hover table-striped">
                        <thead>
                            <tr style="background-color: #007bff; color: white; text-align: center;">
                                <th style="width: 30px;">Fecha</th>
                                <th style="width: 200px;">Nombre</th>
                                <th style="width: 200px;">Razón Social</th>
                                <th style="width: 50px;">Tipo</th>
                                <th style="width: 40px;">PreFijo</th>
                                <th style="width: 40px;">SubFijo</th>
                                <th style="width: 70px;">Total</th>
                                <th style="width: 40px;">Estado</th>
                                <th style="width: 30px;">Días</th>
                                <th style="width: 30px;">Atraso</th>
                                <th style="width: 100px;">Modificado</th>
                                <th style="width: 150px;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($compras as $compra)
                                @php
                                    $fechaCompra = \Carbon\Carbon::parse($compra->fechaCpra);
                                    $vencimiento = $fechaCompra->copy()->startOfDay()->addDays($compra->dias);
                                    $atraso = $compra->estado === 'Pendiente' && $vencimiento->lt($hoy)
                                        ? (int) $vencimiento->diffInDays($hoy)
                                        : 0;
                                @endphp
                                <tr data-fecha="{{ $fechaCompra->format('Y-m-d') }}" data-estado="{{ $compra->estado }}" @class([
                                    'table-danger' => $atraso > 0,
                                    'table-success' => in_array($compra->estado, ['Pagada', 'Contado'], true),
                                ])>
                                    <td style="text-align: right;" data-order="{{ $fechaCompra->format('Y-m-d') }}">{{ $fechaCompra->format('d/m/Y') }}</td>
                                    <td>{{ $compra->proveedor_nombre ?? 'N/A' }}</td>
                                    <td>{{ $compra->proveedor_razon_social ?? 'N/A' }}</td>
                                    <td>{{ $compra->tipoCpbte }}</td>
                                    <td style="text-align: right;">{{ $compra->prefijo }}</td>
                                    <td style="text-align: right;">{{ $compra->subfijo }}</td>
                                    <td class="text-right" data-order="{{ $compra->total }}">{{ number_format($compra->total, 2, '.', ',') }}</td>
                                    <td>{{ $compra->estado }}</td>
                                    <td style="text-align: right;">{{ $compra->dias }}</td>
                                    <td class="text-right">{{ $atraso }}</td>
                                    <td class="text-right" data-order="{{ $compra->updated_at }}">{{ $compra->updated_at ? \Carbon\Carbon::parse($compra->updated_at)->format('d/m/Y H:i:s') : '-' }}</td>
                                    <td style="text-align: center;">
                                        @if ($compra->estado === 'Pendiente')
                                            <a href="{{ route('compras.edit', $compra->id) }}" class="btn btn-warning"
                                                aria-label="Editar compra {{ $compra->id }}" title="Editar compra">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                        @endif
                                        <a href="{{ route('compras.show', $compra->id) }}" class="btn btn-info"
                                            aria-label="Ver detalle de la compra {{ $compra->id }}" title="Ver detalle">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                        @if ($compra->estado === 'Pendiente')
                                            <button type="button" class="btn btn-success" aria-label="Marcar compra {{ $compra->id }} como pagada"
                                                title="Marcar como pagada" data-toggle="modal" data-target="#pagoModal"
                                                data-url="{{ route('compras.pagar', $compra->id) }}" data-compra="{{ $compra->id }}">
                                                <i class="bi bi-currency-dollar"></i>
                                            </button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="listarComprasModal" tabindex="-1" role="dialog" aria-labelledby="listarComprasTitulo" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <form id="formListarCompras">
                    <div class="modal-header">
                        <h5 class="modal-title" id="listarComprasTitulo">Listar compras en PDF</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                    </div>
                    <div class="modal-body">
                        <div id="comprasPdfMensaje" class="alert alert-warning" role="alert" hidden></div>
                        <div class="form-group">
                            <label for="comprasFechaDesde">Fecha de compra desde</label>
                            <input type="date" id="comprasFechaDesde" class="form-control" value="{{ today()->startOfMonth()->toDateString() }}" required>
                        </div>
                        <div class="form-group">
                            <label for="comprasFechaHasta">Fecha de compra hasta</label>
                            <input type="date" id="comprasFechaHasta" class="form-control" value="{{ today()->toDateString() }}" required>
                        </div>
                        <div class="form-group">
                            <label for="comprasEstadoPdf">Estado</label>
                            <select id="comprasEstadoPdf" class="form-control" required>
                                <option value="Todas">Todas</option>
                                <option value="Pendiente">Pendiente</option>
                                <option value="Contado">Contado</option>
                                <option value="Pagada">Pagada</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary" id="generarComprasPdf" data-logo-url="{{ asset('assets/img/pinarverde.png') }}">Generar PDF</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="pagoModal" tabindex="-1" role="dialog" aria-labelledby="pagoModalTitulo" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <form id="formPago" method="POST" action="{{ $compraConError ? route('compras.pagar', $compraConError->id) : '' }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="compra_id" id="compraPagoId" value="{{ $compraConError ? $compraConError->id : '' }}">
                    <div class="modal-header">
                        <h5 class="modal-title" id="pagoModalTitulo">Marcar compra como pagada</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                    </div>
                    <div class="modal-body">
                        <p>Compra Nro. <span id="numeroCompraPago">{{ $compraConError ? $compraConError->id : '' }}</span></p>
                        <label for="datosPago">Datos del pago</label>
                        <textarea id="datosPago" name="datos_pago" class="form-control @error('datos_pago') is-invalid @enderror"
                            maxlength="255" rows="3" required aria-describedby="datosPagoAyuda">{{ $datosPagoAnteriores }}</textarea>
                        <small id="datosPagoAyuda" class="form-text text-muted">Máximo 255 caracteres. Se agregará a la observación existente.</small>
                        @error('datos_pago')
                            <div class="invalid-feedback" role="alert">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-success">Guardar pago</button>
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
        async function generarPdfCompras(tabla) {
            const mensaje = document.getElementById('comprasPdfMensaje');
            const desde = document.getElementById('comprasFechaDesde').value;
            const hasta = document.getElementById('comprasFechaHasta').value;
            const estado = document.getElementById('comprasEstadoPdf').value;
            mensaje.hidden = true;
            mensaje.textContent = '';

            if (!desde || !hasta || desde > hasta) {
                mensaje.textContent = 'Seleccione un rango de fechas válido.';
                mensaje.hidden = false;
                return;
            }
            if (!['Todas', 'Pendiente', 'Contado', 'Pagada'].includes(estado)) {
                mensaje.textContent = 'Seleccione un estado válido.';
                mensaje.hidden = false;
                return;
            }
            if (typeof pdfMake === 'undefined' || typeof pdfMake.createPdf !== 'function') {
                mensaje.textContent = 'No se pudo cargar la herramienta para generar el PDF.';
                mensaje.hidden = false;
                return;
            }

            const filas = tabla.rows({ search: 'none', order: 'applied' }).nodes().toArray()
                .filter(fila => fila.dataset.fecha >= desde && fila.dataset.fecha <= hasta
                    && (estado === 'Todas' || fila.dataset.estado === estado));
            if (!filas.length) {
                mensaje.textContent = 'No hay compras para los filtros seleccionados.';
                mensaje.hidden = false;
                return;
            }

            const encabezados = ['Fecha', 'Nombre', 'Razón Social', 'Tipo', 'Prefijo', 'Subfijo',
                'Total', 'Estado', 'Días', 'Atraso', 'Modificado'];
            const columnasDerecha = new Set([4, 5, 6]);
            const cuerpo = [
                encabezados.map((text, columna) => ({
                    text, bold: true, fillColor: '#eeeeee',
                    ...(columnasDerecha.has(columna) ? { alignment: 'right' } : {}),
                    ...([8, 9].includes(columna) ? { alignment: 'center' } : {}),
                })),
                ...filas.map(fila => Array.from(fila.cells).slice(0, 11).map((celda, columna) => {
                    const text = celda.textContent.trim();
                    if (columna === 8) return { text, alignment: 'center' };
                    if (columna === 9) return { text: Number(text) > 0 ? text : '', alignment: 'center' };
                    return columnasDerecha.has(columna) ? { text, alignment: 'right' } : text;
                })),
            ];
            const boton = document.getElementById('generarComprasPdf');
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
            const fechaVisible = fecha => fecha.split('-').reverse().join('/');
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
                    { text: 'Listado de compras', fontSize: 14, bold: true, margin: [0, 0, 0, 5] },
                    { text: `Desde ${fechaVisible(desde)} hasta ${fechaVisible(hasta)} - Estado: ${estado}`, margin: [0, 0, 0, 10] },
                    { table: { headerRows: 1, widths: ['auto', '*', '*', 'auto', 'auto', 'auto', 'auto', 'auto', 'auto', 'auto', 'auto'], body: cuerpo } },
                ],
                defaultStyle: { fontSize: 7 },
            }).download(`compras_${desde}_${hasta}.pdf`);
        }

        $(function() {
            $('#pagoModal').on('show.bs.modal', function(event) {
                if (!event.relatedTarget) return;

                const boton = event.relatedTarget;
                const compraId = String(boton.dataset.compra);
                const campoId = document.getElementById('compraPagoId');
                if (campoId.value !== compraId) {
                    document.getElementById('datosPago').value = '';
                    document.getElementById('datosPago').classList.remove('is-invalid');
                }
                campoId.value = compraId;
                document.getElementById('numeroCompraPago').textContent = compraId;
                document.getElementById('formPago').action = boton.dataset.url;
            });
            $('#pagoModal').on('shown.bs.modal', function() {
                document.getElementById('datosPago').focus();
            });
            @if ($compraConError)
                $('#pagoModal').modal('show');
            @endif
            const tablaCompras = $("#example1").DataTable({
                "pageLength": 10,
                "order": [[1, "desc"], [0, "desc"]],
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
            document.getElementById('formListarCompras').addEventListener('submit', function(event) {
                event.preventDefault();
                generarPdfCompras(tablaCompras);
            });
        });
    </script>
@stop
