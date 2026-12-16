@extends('adminlte::page')

@section('content_header')
    <nav aria-label="breadcrumb" style="font-size: 14pt">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ url('/admin') }}">Inicio</a></li>
            <li class="breadcrumb-item active" aria-current="page">Calendario</li>
            <li class="breadcrumb-item active" aria-current="page">Editar Calendario</li>
        </ol>
    </nav>
@stop

@section('content')
    <div class="row" style="margin-bottom: 15px;">
        <div class="col-md-12">
            @if ($errors->any() && old('formulario') !== 'reserva')
                <div class="alert alert-danger" role="alert">
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif
            <div class="card card-success">
                <div class="card-header">
                    <h3 class="card-title">Calendario de disponibilidad</h3>
                </div>
                <br>
                <div class="row mb-3">
                    <div class="col-md-2 ml-1">
                        <label for="fecha_inicio">CHECK-IN <b style="color: red;">(*)</b></label>
                        <input type="date" name="fecha_inicio" id="fecha_inicio" class="form-control" 
                               value="{{ today()->subDays(2)->toDateString() }}" min="{{ today()->subDays(2)->toDateString() }}" required>
                        @error('fecha_inicio')
                            <small style="color: red">{{ $message }}</small>
                        @enderror
                    </div>
                    <div class="col-md-2 ml-1">
                        <label for="fecha_fin">CHECK-OUT <b style="color: red;">(*)</b></label>
                        <input type="date" name="fecha_fin" id="fecha_fin" class="form-control" 
                               value="{{ date('Y-m-d', strtotime('+30 days')) }}" min="{{ today()->subDays(2)->toDateString() }}" required>
                        @error('fecha_fin')
                            <small style="color: red">{{ $message }}</small>
                        @enderror
                    </div>
                    <div class="col-md-2">
                        <label for="estado">ESTADO <b style="color: red;">(*)</b></label>
                        <select class="form-control" id="estado" name="estado" required>
                            <option value="Todas" selected>Todas</option>
                            <option value="Disponible">Disponible</option>
                            <option value="No Disponible">No Disponible</option>
                            <option value="Reservada">Reservada</option>
                            <option value="Confirmada">Confirmada</option>
                            <option value="Ocupada">Ocupada</option>
                            <option value="Liberada">Liberada</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label for="pasajeros">TOTAL PAX <b style="color: red;">(*)</b></label>
                        <select class="form-control" id="pasajeros" name="pasajeros" required>
                            <option value="0" selected>0</option>
                            <option value="1">1</option>
                            <option value="2">2</option>
                            <option value="3">3</option>
                            <option value="4">4</option>
                            <option value="5">5</option>
                            <option value="6">6</option>
                        </select>
                    </div>
                    
                <div class="row mb-1">
                    <div class="col-md-4 d-flex align-items-center mt-4">
                        <button type="button" class="btn btn-primary ml-3 mr-2" id="buscarTurnoBtn"
                            onclick="filtrarCalendario()">
                            Buscar
                        </button>
                        <button type="button" class="btn btn-danger ml-3 mr-2" id="suspenderTurnoBtn"
                            onclick="limpiarFiltros()">
                            Limpiar
                        </button>
                    </div>
                </div>
                <div class="col-12 d-flex flex-wrap align-items-center mb-3" aria-label="Referencias de estados">
                    <span class="mr-3 ml-3"><span class="badge mr-1" style="background-color: #0CB371;" aria-hidden="true">&nbsp;</span>Disponible</span>
                    <span class="mr-3"><span class="badge mr-1" style="background-color: #D2E014;" aria-hidden="true">&nbsp;</span>Reservada</span>
                    <span class="mr-3"><span class="badge mr-1" style="background-color: #F29727;" aria-hidden="true">&nbsp;</span>Confirmada</span>
                    <span class="mr-3"><span class="badge mr-1" style="background-color: #B82E27;" aria-hidden="true">&nbsp;</span>Ocupada</span>
                    <span class="mr-3"><span class="badge mr-1" style="background-color: #A69F9F;" aria-hidden="true">&nbsp;</span>Liberada</span>
                    <span class="mr-3"><span class="badge mr-1" style="background-color: #E687DA;" aria-hidden="true">&nbsp;</span>No Disponible</span>
                </div>

                <div id="resultadoBusqueda" class="d-none ml-3" role="status"></div>
                <div class="card">
                    <div class="card-body">
                        <div id="calendar"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="ocupacionModal" tabindex="-1" role="dialog" aria-labelledby="ocupacionModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <form action="{{ route('calendarios.reservar') }}" method="POST" onsubmit="return validarReservaModal()">
                    @csrf
                    <input type="hidden" name="formulario" value="reserva">
                    <div class="modal-header">
                        <h5 class="modal-title" id="ocupacionModalLabel">Cargar fechas de ocupación</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        @if ($errors->any())
                            <div class="alert alert-danger ocupacion-error" role="alert">
                                @foreach ($errors->all() as $error)
                                    <div>{{ $error }}</div>
                                @endforeach
                            </div>
                        @endif
                        <div class="row">
                            <div class="form-group col-md-4">
                                <label for="ocupacion_habitacion_id">Habitación <b style="color: red;">(*)</b></label>
                                <select class="form-control" id="ocupacion_habitacion_id" name="habitacion_id" onchange="cambiarHabitacionModal()" required>
                                    <option value="">Seleccione</option>
                                </select>
                                @error('habitacion_id')
                                    <small class="text-danger ocupacion-error">{{ $message }}</small>
                                @enderror
                            </div>
                            <div class="form-group col-md-4">
                                <label for="ocupacion_fecha_inicio">Check-In <b style="color: red;">(*)</b></label>
                                <input type="date" class="form-control" id="ocupacion_fecha_inicio" name="fecha_inicio"
                                    value="{{ old('fecha_inicio') }}" required>
                                @error('fecha_inicio')
                                    <small class="text-danger ocupacion-error">{{ $message }}</small>
                                @enderror
                            </div>
                            <div class="form-group col-md-4">
                                <label for="ocupacion_fecha_fin">Check-Out <b style="color: red;">(*)</b></label>
                                <input type="date" class="form-control" id="ocupacion_fecha_fin" name="fecha_fin"
                                    value="{{ old('fecha_fin') }}" required>
                                @error('fecha_fin')
                                    <small class="text-danger ocupacion-error">{{ $message }}</small>
                                @enderror
                            </div>
                        </div>
                        <div class="form-group">
                            <input type="hidden" id="ocupacion_pasajero_id">
                            <div class="row align-items-center mb-2">
                                <div class="col-lg-3 col-sm-5 mb-2 d-flex align-items-center">
                                    <label for="buscarPasajeros" class="mb-0 mr-2">Buscar:</label>
                                    <input type="search" id="buscarPasajeros" class="form-control form-control-sm" placeholder="Apellido, nombre o documento">
                                </div>
                                <div class="col-lg-3 col-sm-5 mb-2 d-flex align-items-center">
                                    <label for="ocupacion_pension" class="mb-0 mr-2">Pensión:</label>
                                    <select id="ocupacion_pension" name="pension_actual" class="form-control form-control-sm">
                                        <option value="">Seleccione</option>
                                        @foreach (['Completa', 'Media', 'Desayuno'] as $pension)
                                            <option value="{{ $pension }}" @selected(old('pension_actual') === $pension)>{{ $pension }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-auto mb-2 form-check ml-3">
                                    <input type="checkbox" class="form-check-input" id="ocupacion_celiaco" name="celiaco_actual" value="1" @checked(old('celiaco_actual'))>
                                    <label class="form-check-label" for="ocupacion_celiaco">Celíaco</label>
                                </div>
                                <div class="col-auto mb-2 form-check ml-3">
                                    <input type="checkbox" class="form-check-input" id="ocupacion_vegano" name="vegano_actual" value="1" @checked(old('vegano_actual'))>
                                    <label class="form-check-label" for="ocupacion_vegano">Vegano</label>
                                </div>
                                <div class="col-auto mb-2 form-check ml-3">
                                    <input type="hidden" name="cochera" value="0">
                                    <input type="checkbox" class="form-check-input" id="ocupacion_cochera" name="cochera" value="1" @checked(old('cochera'))>
                                    <label class="form-check-label" for="ocupacion_cochera">Cochera</label>
                                </div>
                            </div>
                            <small class="form-text text-muted mb-2">Pensión y alimentación corresponden al pasajero seleccionado; cochera corresponde a la reserva.</small>
                            <div class="table-responsive">
                                <table id="tablaSeleccionPasajeros" class="table table-sm table-bordered table-hover">
                                    <thead>
                                        <tr style="background-color: #007bff; color: white; text-align: center;">
                                            <th>Apellido y nombre</th><th>Documento</th><th>Acción</th>
                                        </tr>
                                    </thead>
                                    <tbody hidden>
                                    @foreach ($pasajeros ?? [] as $pasajero)
                                        @php
                                            $nacimiento = $pasajero->fechaNacimiento
                                                ? \Carbon\Carbon::parse($pasajero->fechaNacimiento)->startOfDay()
                                                : null;
                                            $edadPasajero = $nacimiento && !$nacimiento->isFuture()
                                                ? (int) floor($nacimiento->diffInYears(today()))
                                                : null;
                                        @endphp
                                        <tr>
                                            <td>
                                                <label for="seleccionPasajero{{ $pasajero->id }}" class="mb-0 {{ $edadPasajero !== null && $edadPasajero < 5 ? 'text-danger' : '' }}">
                                                    <input type="radio" id="seleccionPasajero{{ $pasajero->id }}" name="seleccion_pasajero" value="{{ $pasajero->id }}"
                                                        aria-label="Seleccionar {{ $pasajero->apelyNombre }}, documento {{ $pasajero->documento }}"
                                                        data-nombre="{{ $pasajero->apelyNombre }} - {{ $pasajero->documento }} - Edad: {{ $edadPasajero ?? 'N/D' }}"
                                                        data-cuenta-pax="{{ $edadPasajero !== null && $edadPasajero < 5 ? '0' : '1' }}"
                                                        onchange="seleccionarPasajeroModal(this.value)">
                                                    {{ $pasajero->apelyNombre }}
                                                    <small>(Edad: {{ $edadPasajero ?? 'N/D' }})</small>
                                                </label>
                                            </td>
                                            <td>{{ $pasajero->documento }}</td>
                                            <td class="text-center">
                                                @if (auth()->user()->canAccessMenu('pasajeros.index'))
                                                    <a href="{{ route('pasajeros.edit', ['id' => $pasajero->id, 'origen' => 'calendario']) }}" class="btn btn-success btn-sm"
                                                        onclick="return guardarModalParaEditarPasajero()"
                                                        aria-label="Editar {{ $pasajero->apelyNombre }}, documento {{ $pasajero->documento }}">Editar</a>
                                                @else
                                                    -
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <small id="pasajeroSeleccionado" class="form-text text-muted" aria-live="polite">Ningún pasajero seleccionado.</small>
                            <small id="tablaPasajerosMensaje" class="form-text text-warning" role="status"></small>
                        </div>
                        <div class="row">
                            <div class="form-group col-md-3">
                                <label for="ocupacion_comanda">Comanda? <b style="color: red;">(*)</b></label>
                                <select class="form-control" id="ocupacion_comanda" name="comanda_actual">
                                    <option value="">Elija</option>
                                    <option value="SI" {{ old('comanda_actual', old('comanda')) == 'SI' ? 'selected' : '' }}>SI</option>
                                    <option value="NO" {{ old('comanda_actual', old('comanda')) == 'NO' ? 'selected' : '' }}>NO</option>
                                </select>
                                @error('comanda')
                                    <small class="text-danger ocupacion-error">{{ $message }}</small>
                                @enderror
                            </div>
                            <div class="form-group col-md-3 d-flex align-items-end">
                                <button type="button" class="btn btn-success" onclick="agregarPasajeroModal()">Cargar</button>
                            </div>
                        </div>
                        <div id="pasajerosModalMensaje" class="text-danger mb-2" role="alert"></div>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Pasajero</th>
                                        <th>Comanda</th>
                                        <th>Pensión y alimentación</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody id="pasajerosModalBody"></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal" onclick="limpiarFormularioOcupacion()">Cancelar</button>
                        <button type="submit" class="btn btn-primary">Reservar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@stop

@section('css')
@stop

@section('js')
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/@fullcalendar/core@6.1.15/locales-all.global.min.js"></script>

    <script>
        let calendario;
        let habitacionesFiltradasActuales = [];
        let habitacionAnterior = @json(old('habitacion_id', ''));
        let habitacionSeleccionadaModal = '';
        const pasajerosDisponiblesModal = new Map();
        const eventosCalendario = @json($calendario ?? []);
        const habitaciones = @json($habitaciones ?? []);

        const normalizar = valor => String(valor ?? '')
            .trim()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLocaleLowerCase('es')
            .replace(/[ _-]/g, '');

        const obtenerFecha = valor => {
            if (!valor) return '';
            const texto = String(valor).trim();
            return texto.length >= 10 ? texto.slice(0, 10) : texto;
        };

        function seleccionarPasajeroModal(id) {
            const pasajero = document.getElementById('ocupacion_pasajero_id');
            const seleccionado = pasajerosDisponiblesModal.get(String(id));
            for (const radio of pasajerosDisponiblesModal.values()) radio.checked = radio === seleccionado;
            pasajero.value = seleccionado ? seleccionado.value : '';
            pasajero.dataset.nombre = seleccionado ? seleccionado.dataset.nombre : '';
            pasajero.dataset.cuentaPax = seleccionado ? seleccionado.dataset.cuentaPax : '';
            document.getElementById('pasajeroSeleccionado').textContent = seleccionado
                ? `Seleccionado: ${seleccionado.dataset.nombre}`
                : 'Ningún pasajero seleccionado.';
            return Boolean(seleccionado);
        }

        function establecerPreferenciasModal(preferencias) {
            document.getElementById('ocupacion_pension').value = preferencias.pension || '';
            document.getElementById('ocupacion_celiaco').checked = String(preferencias.celiaco) === '1' || preferencias.celiaco === true;
            document.getElementById('ocupacion_vegano').checked = String(preferencias.vegano) === '1' || preferencias.vegano === true;
        }

        function agregarPasajeroModal() {
            const habitacion = document.getElementById('ocupacion_habitacion_id');
            const pasajero = document.getElementById('ocupacion_pasajero_id');
            const comanda = document.getElementById('ocupacion_comanda');
            const cuerpo = document.getElementById('pasajerosModalBody');
            const mensaje = document.getElementById('pasajerosModalMensaje');
            mensaje.textContent = '';

            if (!habitacion.value) {
                mensaje.textContent = 'Seleccione una habitación.';
                habitacion.focus();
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

            const plazas = obtenerPlazasHabitacion(habitacion.value);
            if (plazas === null) {
                mensaje.textContent = 'No se pudo determinar la cantidad de plazas de la habitación.';
                return;
            }
            const cuentaPax = pasajero.dataset.cuentaPax !== '0';
            if (cuentaPax && contarPasajerosModal() >= plazas) {
                mensaje.textContent = `La habitación tiene ${plazas} plaza(s); no se pueden agregar más pasajeros.`;
                return;
            }

            const fila = document.createElement('tr');
            fila.dataset.pasajeroId = pasajero.value;
            fila.dataset.cuentaPax = cuentaPax ? '1' : '0';
            fila.dataset.comanda = comanda.value;
            fila.dataset.pension = document.getElementById('ocupacion_pension').value;
            fila.dataset.celiaco = document.getElementById('ocupacion_celiaco').checked ? '1' : '0';
            fila.dataset.vegano = document.getElementById('ocupacion_vegano').checked ? '1' : '0';
            const nombre = document.createElement('td');
            nombre.textContent = pasajero.dataset.nombre.trim();
            const etiquetaNombre = nombre.textContent;
            if (!cuentaPax) nombre.textContent += ' (menor de 5 años, no cuenta como pasajero)';
            const opcionComanda = document.createElement('td');
            opcionComanda.textContent = comanda.value;
            const pasajeroInput = document.createElement('input');
            pasajeroInput.type = 'hidden';
            pasajeroInput.name = `pasajeros[p${pasajero.value}][id]`;
            pasajeroInput.value = pasajero.value;
            const comandaInput = document.createElement('input');
            comandaInput.type = 'hidden';
            comandaInput.name = `pasajeros[p${pasajero.value}][comanda]`;
            comandaInput.value = comanda.value;
            opcionComanda.appendChild(pasajeroInput);
            opcionComanda.appendChild(comandaInput);
            const preferencias = document.createElement('td');
            preferencias.textContent = [
                fila.dataset.pension || 'Sin pensión indicada',
                ...(fila.dataset.celiaco === '1' ? ['Celíaco'] : []),
                ...(fila.dataset.vegano === '1' ? ['Vegano'] : []),
            ].join(' · ');
            for (const campo of ['pension', 'celiaco', 'vegano']) {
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
            quitar.addEventListener('click', () => {
                fila.remove();
                mensaje.textContent = '';
            });
            acciones.appendChild(quitar);
            fila.appendChild(nombre);
            fila.appendChild(opcionComanda);
            fila.appendChild(preferencias);
            fila.appendChild(acciones);
            cuerpo.appendChild(fila);
            establecerPreferenciasModal({});
        }

        function contarPasajerosModal() {
            return Array.from(document.getElementById('pasajerosModalBody').rows)
                .filter(fila => fila.dataset.cuentaPax !== '0').length;
        }

        function validarReservaModal() {
            const mensaje = document.getElementById('pasajerosModalMensaje');
            if (document.getElementById('pasajerosModalBody').rows.length === 0) {
                mensaje.textContent = 'Asigne al menos un pasajero para reservar.';
                return false;
            }
            mensaje.textContent = '';
            return true;
        }

        function obtenerPlazasHabitacion(id) {
            const habitacion = habitaciones.find(item => String(item.id) === String(id));
            if (!habitacion || habitacion.plazas === null || habitacion.plazas === '') return null;
            const plazas = Number(habitacion.plazas);
            return Number.isInteger(plazas) && plazas >= 0 ? plazas : null;
        }

        function cambiarHabitacionModal() {
            const select = document.getElementById('ocupacion_habitacion_id');
            const cantidad = contarPasajerosModal();
            const mensaje = document.getElementById('pasajerosModalMensaje');
            const plazas = obtenerPlazasHabitacion(select.value);
            mensaje.textContent = '';

            if (cantidad > 0 && (plazas === null || cantidad > plazas)) {
                select.value = habitacionSeleccionadaModal;
                mensaje.textContent = 'No se puede cambiar de habitación: quite pasajeros o elija una habitación con suficientes plazas.';
                return;
            }

            habitacionSeleccionadaModal = select.value;
        }

        function limpiarFormularioOcupacion() {
            document.getElementById('pasajerosModalBody').replaceChildren();
            document.getElementById('pasajerosModalMensaje').textContent = '';
            ['ocupacion_habitacion_id', 'ocupacion_fecha_inicio', 'ocupacion_fecha_fin',
                'ocupacion_pasajero_id', 'ocupacion_comanda'].forEach(id => {
                document.getElementById(id).value = '';
            });
            seleccionarPasajeroModal('');
            establecerPreferenciasModal({});
            document.getElementById('ocupacion_cochera').checked = false;
            document.querySelectorAll('#ocupacionModal .ocupacion-error').forEach(error => error.remove());
            habitacionAnterior = '';
            habitacionSeleccionadaModal = '';
        }

        function guardarModalParaEditarPasajero() {
            const valor = id => document.getElementById(id).value;
            const borrador = {
                habitacion: valor('ocupacion_habitacion_id'),
                fechaInicio: valor('ocupacion_fecha_inicio'),
                fechaFin: valor('ocupacion_fecha_fin'),
                seleccionado: valor('ocupacion_pasajero_id'),
                comanda: valor('ocupacion_comanda'),
                pension: valor('ocupacion_pension'),
                celiaco: document.getElementById('ocupacion_celiaco').checked,
                vegano: document.getElementById('ocupacion_vegano').checked,
                cochera: document.getElementById('ocupacion_cochera').checked,
                asignaciones: Array.from(document.getElementById('pasajerosModalBody').rows)
                    .map(fila => ({
                        id: fila.dataset.pasajeroId, comanda: fila.dataset.comanda,
                        pension: fila.dataset.pension, celiaco: fila.dataset.celiaco, vegano: fila.dataset.vegano,
                    })),
                filtros: Object.fromEntries(['fecha_inicio', 'fecha_fin', 'estado', 'pasajeros']
                    .map(id => [id, valor(id)])),
                habitaciones: habitacionesFiltradasActuales.map(habitacion => String(habitacion.id)),
                filtrado: !document.getElementById('resultadoBusqueda').classList.contains('d-none'),
                fechaCalendario: formatoFechaLocal(calendario.getDate()),
            };
            try {
                sessionStorage.setItem('reservaCalendarioPendiente', JSON.stringify(borrador));
            } catch (error) {
                console.error('No se pudo guardar la reserva temporal:', error);
                document.getElementById('pasajerosModalMensaje').textContent =
                    'No se pudo conservar la reserva. No se abrió la edición del pasajero.';
                return false;
            }
            return true;
        }

        function restaurarModalTrasEditarPasajero() {
            let borrador;
            try {
                borrador = JSON.parse(sessionStorage.getItem('reservaCalendarioPendiente'));
            } catch (error) {
                console.error('No se pudo recuperar la reserva temporal:', error);
            }
            if (!borrador || !Array.isArray(borrador.asignaciones) || !Array.isArray(borrador.habitaciones) || !borrador.filtros) {
                abrirModalOcupacion('', '');
                document.getElementById('pasajerosModalMensaje').textContent =
                    'No se pudo recuperar la reserva temporal. Revise los datos antes de reservar.';
                return;
            }

            for (const id of ['fecha_inicio', 'fecha_fin', 'estado', 'pasajeros']) {
                document.getElementById(id).value = borrador.filtros[id];
            }
            if (borrador.filtrado) filtrarCalendario();
            habitacionesFiltradasActuales = habitaciones.filter(habitacion =>
                borrador.habitaciones.includes(String(habitacion.id))
            );
            habitacionAnterior = borrador.habitacion;
            abrirModalOcupacion(borrador.fechaInicio, borrador.fechaFin);
            document.getElementById('ocupacion_cochera').checked = borrador.cochera === true;
            if (borrador.fechaCalendario) calendario.gotoDate(borrador.fechaCalendario);

            let noRecuperados = false;
            const comanda = document.getElementById('ocupacion_comanda');
            for (const asignacion of borrador.asignaciones) {
                const cantidadAnterior = document.getElementById('pasajerosModalBody').rows.length;
                if (seleccionarPasajeroModal(asignacion.id)) {
                    comanda.value = asignacion.comanda;
                    establecerPreferenciasModal(asignacion);
                    agregarPasajeroModal();
                }
                if (document.getElementById('pasajerosModalBody').rows.length === cantidadAnterior) noRecuperados = true;
            }
            if (borrador.seleccionado && !seleccionarPasajeroModal(borrador.seleccionado)) noRecuperados = true;
            if (!borrador.seleccionado) seleccionarPasajeroModal('');
            comanda.value = borrador.comanda;
            establecerPreferenciasModal(borrador);
            if (borrador.habitacion && document.getElementById('ocupacion_habitacion_id').value !== borrador.habitacion) noRecuperados = true;
            if (noRecuperados) {
                document.getElementById('pasajerosModalMensaje').textContent =
                    'No se pudieron recuperar todos los datos de la reserva. Revise la habitación y los pasajeros antes de reservar.';
                return;
            }
            try {
                sessionStorage.removeItem('reservaCalendarioPendiente');
            } catch (error) {
                console.error('No se pudo eliminar la reserva temporal:', error);
                document.getElementById('pasajerosModalMensaje').textContent =
                    'No se pudo eliminar la copia temporal de la reserva. Revise la configuración del navegador.';
            }
            const url = new URL(window.location.href);
            url.searchParams.delete('volver_modal');
            window.history.replaceState(null, '', url);
        }

        function iniciarBusquedaPasajeros() {
            const buscar = document.getElementById('buscarPasajeros');
            const tabla = document.getElementById('tablaSeleccionPasajeros');
            const cuerpo = tabla.tBodies[0];
            buscar.value = '';
            let actualizar;
            let ajustarColumnas = () => {};
            if (window.jQuery && jQuery.fn.DataTable) {
                jQuery.fn.dataTable.ext.search.push(settings =>
                    settings.nTable !== tabla || buscar.value.trim() !== ''
                );
                const tablaPasajeros = jQuery(tabla).DataTable({
                    pageLength: 5,
                    autoWidth: false,
                    dom: 'rtip',
                    columnDefs: [{ targets: 2, orderable: false, searchable: false }],
                    language: {
                        emptyTable: 'No hay pasajeros registrados',
                        info: 'Mostrando _START_ a _END_ de _TOTAL_ pasajeros',
                        infoEmpty: 'Mostrando 0 pasajeros',
                        infoFiltered: '(filtrado de _MAX_ pasajeros)',
                        search: 'Buscar:',
                        zeroRecords: 'Ingrese una búsqueda o revise los datos ingresados.',
                        paginate: { first: 'Primero', last: 'Último', next: 'Siguiente', previous: 'Anterior' }
                    }
                });
                actualizar = () => tablaPasajeros.search(buscar.value).draw();
                ajustarColumnas = () => tablaPasajeros.columns.adjust();
            } else {
                document.getElementById('tablaPasajerosMensaje').textContent =
                    'No se pudo cargar DataTables; la búsqueda se mostrará sin paginación.';
                actualizar = () => {
                    const terminos = buscar.value.trim().toLocaleLowerCase('es').split(/\s+/).filter(Boolean);
                    Array.from(cuerpo.rows).forEach(fila => {
                        const texto = `${fila.cells[0].textContent} ${fila.cells[1].textContent}`.toLocaleLowerCase('es');
                        fila.hidden = !terminos.length || !terminos.every(termino => texto.includes(termino));
                    });
                };
                actualizar();
            }
            buscar.addEventListener('input', actualizar);
            if (window.jQuery && typeof jQuery.fn.modal === 'function') {
                jQuery('#ocupacionModal').on('shown.bs.modal', function () {
                    buscar.value = '';
                    actualizar();
                    ajustarColumnas();
                });
            }
            cuerpo.hidden = false;
        }

        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('#tablaSeleccionPasajeros input[name="seleccion_pasajero"]').forEach(radio => {
                pasajerosDisponiblesModal.set(radio.value, radio);
            });
            iniciarBusquedaPasajeros();
            const calendarEl = document.getElementById('calendar');
            if (!calendarEl) return;
        
            calendario = new FullCalendar.Calendar(calendarEl, {
                initialView: 'dayGridMonth',
                locale: 'es',
                height: 'auto',
                displayEventTime: false,
                eventDisplay: 'block',
                selectable: true,
                selectMirror: true,
                eventDidMount: function(info) {
                    info.el.title = info.event.title;
                },
                eventContent: function(info) {
                    const title = info.event.title;
                    const match = title.match(/^(Habitación\s+\S+)(.*)$/);
                    const content = document.createElement('span');
                    content.style.display = 'block';
                    content.style.whiteSpace = 'nowrap';
                    content.style.overflow = 'hidden';
                    content.style.textOverflow = 'ellipsis';

                    if (!match) {
                        content.textContent = title;
                        return { domNodes: [content] };
                    }

                    const habitacion = document.createElement('strong');
                    habitacion.textContent = match[1];
                    content.appendChild(habitacion);
                    content.appendChild(document.createTextNode(match[2]));

                    return { domNodes: [content] };
                },
                dateClick: function(info) {
                    abrirModalOcupacion(info.dateStr, info.dateStr);
                },
                select: function(info) {
                    const fechaFin = new Date(info.endStr + 'T00:00:00');
                    fechaFin.setDate(fechaFin.getDate() - 1);
                    abrirModalOcupacion(info.startStr, formatoFechaLocal(fechaFin));
                    calendario.unselect();
                }
            });
        
            calendario.render();

            @if ($errors->any() && old('formulario') === 'reserva')
                habitacionesFiltradasActuales = habitaciones.filter(habitacion =>
                    String(habitacion.id) === String(habitacionAnterior)
                );
                abrirModalOcupacion(
                    @json(old('fecha_inicio', '')),
                    @json(old('fecha_fin', ''))
                );
                let pasajerosNoRecuperados = false;
                const comandaActual = document.getElementById('ocupacion_comanda').value;
                const preferenciasActuales = {
                    pension: document.getElementById('ocupacion_pension').value,
                    celiaco: document.getElementById('ocupacion_celiaco').checked,
                    vegano: document.getElementById('ocupacion_vegano').checked,
                };
                Object.values(@json(old('pasajeros', []))).forEach(asignacion => {
                    const cantidadAnterior = document.getElementById('pasajerosModalBody').rows.length;
                    if (!seleccionarPasajeroModal(asignacion.id)) {
                        pasajerosNoRecuperados = true;
                        return;
                    }
                    document.getElementById('ocupacion_comanda').value = asignacion.comanda;
                    establecerPreferenciasModal(asignacion);
                    agregarPasajeroModal();
                    if (document.getElementById('pasajerosModalBody').rows.length === cantidadAnterior) pasajerosNoRecuperados = true;
                });
                const seleccionadoActual = @json(old('seleccion_pasajero', ''));
                if (seleccionadoActual && !seleccionarPasajeroModal(seleccionadoActual)) pasajerosNoRecuperados = true;
                if (!seleccionadoActual) seleccionarPasajeroModal('');
                establecerPreferenciasModal(preferenciasActuales);
                document.getElementById('ocupacion_comanda').value = comandaActual;
                if (pasajerosNoRecuperados) {
                    document.getElementById('pasajerosModalMensaje').textContent = 'No se pudieron recuperar algunos pasajeros. Revise la lista antes de reservar.';
                }
            @elseif (request()->query('volver_modal') === '1')
                restaurarModalTrasEditarPasajero();
            @endif
        });

        function abrirModalOcupacion(fechaInicio, fechaFin) {
            actualizarSelectHabitaciones();

            const inicioInput = document.getElementById('ocupacion_fecha_inicio');
            const finInput = document.getElementById('ocupacion_fecha_fin');

            inicioInput.value = fechaInicio;
            finInput.value = fechaFin;

            if (window.jQuery && typeof jQuery.fn.modal === 'function') {
                jQuery('#ocupacionModal').modal('show');
            }
        }

        function actualizarSelectHabitaciones() {
            const selectHabitacion = document.getElementById('ocupacion_habitacion_id');
            const seleccionAnterior = selectHabitacion.value || habitacionAnterior;

            selectHabitacion.replaceChildren(new Option('Seleccione una habitación', ''));
            habitacionesFiltradasActuales.forEach(habitacion => {
                const opcion = new Option(
                    `${habitacion.numero ?? ''} - ${habitacion.tipo ?? ''}`,
                    habitacion.id
                );
                opcion.selected = String(habitacion.id) === String(seleccionAnterior);
                selectHabitacion.add(opcion);
            });
            if (!selectHabitacion.value && document.getElementById('pasajerosModalBody').rows.length > 0) {
                document.getElementById('pasajerosModalBody').replaceChildren();
                document.getElementById('pasajerosModalMensaje').textContent =
                    'La habitación seleccionada ya no está en los resultados; se limpió la lista temporal.';
            }
            habitacionSeleccionadaModal = selectHabitacion.value;
        }

        function formatoFechaLocal(fecha) {
            const anio = fecha.getFullYear();
            const mes = String(fecha.getMonth() + 1).padStart(2, '0');
            const dia = String(fecha.getDate()).padStart(2, '0');

            return `${anio}-${mes}-${dia}`;
        }

        function limpiarFiltros() {
            const hoy = new Date();
            const inicio = new Date(hoy);
            inicio.setDate(inicio.getDate() - 2);
            const inicioDefault = formatoFechaLocal(inicio);
            const finDefault = new Date(hoy.getTime() + 30 * 24 * 60 * 60 * 1000)
                .toISOString()
                .slice(0, 10);
        
            document.getElementById('fecha_inicio').value = inicioDefault;
            document.getElementById('fecha_fin').value = finDefault;
        
            ['estado', 'pasajeros', 'doble', 'simple', 'cuna', 'vista', 'aire', 'bano']
                .forEach(id => {
                    const select = document.getElementById(id);
                    if (select) select.selectedIndex = 0;
                });

            habitacionesFiltradasActuales = [];
            actualizarSelectHabitaciones();
            
            if (!calendario) return;
            
            calendario.getEventSources().forEach(fuente => fuente.remove());
            calendario.removeAllEvents();
            calendario.gotoDate(inicioDefault);
        }

        function filtrarCalendario() {
            const fechaInicio = document.getElementById('fecha_inicio').value;
            const fechaFin = document.getElementById('fecha_fin').value;
            const mensaje = document.getElementById('resultadoBusqueda');

            if (!fechaInicio || !fechaFin || fechaInicio > fechaFin) {
                mensaje.textContent = 'Seleccione un rango de fechas válido.';
                mensaje.classList.remove('d-none');
                return;
            }

            const estado = document.getElementById('estado').value;
            const pasajeros = Number(document.getElementById('pasajeros').value);

            const eventosFiltrados = eventosCalendario.filter(evento => {
                const habitacion = evento.habitacion || {};
                const inicioEvento = obtenerFecha(evento.start);
                const finEvento = obtenerFecha(evento.end || evento.start);

                if (!inicioEvento || !finEvento || inicioEvento > fechaFin || finEvento < fechaInicio) {
                    return false;
                }

                if (pasajeros !== 0 && Number(habitacion.plazas || 0) !== pasajeros) return false;

                return true;
            });

            const idsHabitacionesFiltradas = new Set(eventosFiltrados.map(evento => (
                String(evento.habitacion_id || evento.habitacion?.id)
            )));
            habitacionesFiltradasActuales = habitaciones.filter(habitacion => (
                idsHabitacionesFiltradas.has(String(habitacion.id))
            ));

            actualizarSelectHabitaciones();

            calendario.getEventSources().forEach(fuente => fuente.remove());
            calendario.removeAllEvents();
            const eventosParaMostrar = eventosFiltrados.map(evento => {
                if (estado === 'Todas' || normalizar(evento.estado) === normalizar(estado)) {
                    return evento;
                }

                return { ...evento, color: '#FFFFFF', backgroundColor: '#FFFFFF', borderColor: '#FFFFFF', textColor: '#FFFFFF' };
            });
            calendario.addEventSource(eventosParaMostrar);
            calendario.gotoDate(fechaInicio);

            const cuerpoResultados = document.getElementById('habitacionesResultadosBody');
            const tablaResultados = document.getElementById('habitacionesResultados');
            if (cuerpoResultados && tablaResultados) {
                cuerpoResultados.replaceChildren();

                habitacionesFiltradasActuales.forEach(habitacion => {
                    const fila = document.createElement('tr');
                    [
                        habitacion.numero,
                        habitacion.tipo,
                        habitacion.plazas
                    ].forEach(valor => {
                        const celda = document.createElement('td');
                        celda.textContent = valor ?? '-';
                        fila.appendChild(celda);
                    });
                    cuerpoResultados.appendChild(fila);
                });

                tablaResultados.classList.toggle('d-none', habitacionesFiltradasActuales.length === 0);
            }
            mensaje.textContent = habitacionesFiltradasActuales.length
                ? `Se encontraron ${habitacionesFiltradasActuales.length} habitación(es).`
                : 'No se encontraron habitaciones para los filtros seleccionados.';
            mensaje.classList.remove('d-none');
        }
    </script>
@stop
