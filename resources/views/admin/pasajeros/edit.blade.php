@extends('adminlte::page')

@section('content_header')
    <nav aria-label="breadcrumb" style="font-size: 14pt">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ url('/admin') }}">Inicio</a></li>
            <li class="breadcrumb-item active" aria-current="page">Pasajeros</li>
            <li class="breadcrumb-item active" aria-current="page">Editar Pasajero</li>
        </ol>
    </nav>
@stop

@section('content')
    <div class="row">
        <div class="col-md-9">
            <div class="card card-info">
                <div class="card-header">
                    <h2 class="card-title"><b>Completar el formulario</b></h2>
                </div>
                <div class="card-body" style="box-sizing: border-box; display: block;">
                    <form action="{{ url('/admin/pasajeros/' . $pasajero->id) }}" method="POST">
                        @method('PUT')
                        @csrf
                        @if (in_array(old('origen', request()->query('origen')), ['calendario', 'asignadas'], true))
                            <input type="hidden" name="origen" value="{{ old('origen', request()->query('origen')) }}">
                        @endif
                        <div class="row">
                            <div class="col-md-2 mb-3">
                                <label for="tipoDocumento" class="form-label">Tipo de documento <b style="color: red;">(*)</b></label>
                                <select class="form-control" id="tipoDocumento" name="tipoDocumento" required>
                                    <option value="">Seleccione tipo de documento</option>
                                    <option value="DNI" {{ old('tipoDocumento', $pasajero->tipoDocumento) === 'DNI' ? 'selected' : '' }}>DNI</option>
                                    <option value="CI" {{ old('tipoDocumento', $pasajero->tipoDocumento) === 'CI' ? 'selected' : '' }}>CI</option>
                                    <option value="PAS" {{ old('tipoDocumento', $pasajero->tipoDocumento) === 'PAS' ? 'selected' : '' }}>PAS</option>
                                    <option value="LE" {{ old('tipoDocumento', $pasajero->tipoDocumento) === 'LE' ? 'selected' : '' }}>LE</option>
                                </select>
                                @error('tipoDocumento')
                                    <small class="text-danger">{{ $message }}</small>
                                @enderror
                            </div>
                            <div class="col-md-2 mb-3">
                                <label for="documento" class="form-label">Documento <b style="color: red;">(*)</b></label>
                                <input type="text" class="form-control" id="documento" name="documento"
                                    placeholder="Ingrese documento del pasajero" value="{{ old('documento', $pasajero->documento) }}" required>
                                @error('documento')
                                    <small class="text-danger">{{ $message }}</small>
                                @enderror
                            </div>
                            <div class="col-md-5 mb-3">
                                <label for="apelyNombre" class="form-label">Apellido y Nombres <b style="color: red;">(*)</b></label>
                                <input type="text" class="form-control" id="apelyNombre" name="apelyNombre"
                                    placeholder="Ingrese apellido y nombre del pasajero" value="{{ old('apelyNombre', $pasajero->apelyNombre) }}" required>
                                @error('apelyNombre')
                                    <small class="text-danger">{{ $message }}</small>
                                @enderror
                            </div>
                            <div class="col-md-3 mb-3">
                                <label for="telefono" class="form-label">Teléfono</label>
                                <input type="text" class="form-control" id="telefono" name="telefono"
                                    placeholder="Ingrese teléfono del pasajero" value="{{ old('telefono', $pasajero->telefono) }}">
                                @error('telefono')
                                    <small class="text-danger">{{ $message }}</small>
                                @enderror
                            </div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-md-2 col-sm-2">
                                <label for="fechaNacimiento" class="form-label">Fecha Nacim.</label>
                                <input type="date" class="form-control" id="fechaNacimiento" name="fechaNacimiento"
                                    placeholder="Ingrese fecha de nacimiento del pasajero" value="{{ old('fechaNacimiento', $pasajero->fechaNacimiento) }}">
                                @error('fechaNacimiento')
                                    <small class="text-danger">{{ $message }}</small>
                                @enderror
                            </div>
                            <div class="col-md-4 col-sm-4">
                                <label for="email" class="form-label">Email</label>
                                <input type="email" class="form-control" id="email" name="email"
                                    placeholder="Ingrese email del pasajero" value="{{ old('email', $pasajero->email) }}">
                                @error('email')
                                    <small class="text-danger">{{ $message }}</small>
                                @enderror
                            </div>
                            <div class="col-md-2 col-sm-2">
                                <label for="usaComanda" class="form-label">Usa Comanda <b style="color: red;">(*)</b></label>
                                <select class="form-control" id="usaComanda" name="usaComanda" required>
                                    <option value="">Seleccione una opción</option>
                                    <option value="1" {{ (old('usaComanda', $pasajero->usaComanda) ?? 0) == 1 ? 'selected' : '' }}>Sí</option>
                                    <option value="0" {{ (old('usaComanda', $pasajero->usaComanda) ?? 0) == 0 ? 'selected' : '' }}>No</option>
                                </select>
                                @error('usaComanda')
                                    <small class="text-danger">{{ $message }}</small>
                                @enderror
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-4">
                                <label for="direccion" class="form-label">Domicilio</label>
                                <input type="text" class="form-control" id="direccion" name="direccion"
                                    placeholder="Ingrese domicilio del proveedor" value="{{ old('direccion', $pasajero->direccion) }}">
                                @error('direccion')
                                    <small class="text-danger">{{ $message }}</small>
                                @enderror
                            </div>
                            <div class="col-md-2">
                                <div class="form-group">
                                    <label for="provincia">Provincia</label>
                                    <select type="text" class="form-control" value="{{strtoupper($pasajero->localidad->provincia ?? 'N/A')}}" id="provincia" name="provincia"       placeholder="Provincia">
                                        <option value="">Elige provincia...</option>
                                        @if ($pasajero->localidad)
                                            <option value="{{ $pasajero->localidad->id_prov }}" @selected(old('provincia', $pasajero->localidad->id_prov) == $pasajero->localidad->id_prov)>{{ $pasajero->localidad->provincia }}</option>
                                        @endif
                                        <option value="6">BUENOS AIRES</option>
                                        <option value="2">CABA</option>
                                        <option value="10">CATAMARCA</option>
                                        <option value="22">CHACO</option>
                                        <option value="26">CHUBUT</option>
                                        <option value="18">CORRIENTES</option>
                                        <option value="14">CORDOBA</option>
                                        <option value="30">ENTRE RIOS</option>
                                        <option value="34">FORMOSA</option>
                                        <option value="38">JUJUY</option>
                                        <option value="42">LA PAMPA</option>
                                        <option value="46">LA RIOJA</option>
                                        <option value="50">MENDOZA</option>
                                        <option value="54">MISIONES</option>
                                        <option value="58">NEUQUEN</option>
                                        <option value="62">RIO NEGRO</option>
                                        <option value="70">SAN JUAN</option>
                                        <option value="74">SAN LUIS</option>
                                        <option value="66">SALTA</option>
                                        <option value="78">SANTA CRUZ</option>
                                        <option value="82">SANTA FE</option>
                                        <option value="86">SANTIAGO DEL ESTERO</option>
                                        <option value="94">TIERRA DEL FUEGO</option>
                                        <option value="90">TUCUMAN</option>
                                    </select>
                                    @error('provincia')
                                        <small style="color: red">{{$message}}</small>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-md-4 col-sm-4">
                                <div class="form-group">
                                    <label for="localidad">Localidad</label>
                                    <select type="text" class="form-control" value="{{strtoupper($pasajero->localidad->localidad ?? 'N/A')}}" id="localidad" name="localidad"        placeholder="Localidad">
                                        <option value="">Seleccione localidad</option>
                                        @if ($pasajero->localidad && old('localidad', $pasajero->localidad->id_local) == $pasajero->localidad->id_local)
                                            <option value="{{ $pasajero->localidad->id_local }}" selected>{{ $pasajero->localidad->localidad }}</option>
                                        @endif
                                    </select>
                                    @error('localidad')
                                        <small style="color: red">{{$message}}</small>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-md-2 col-sm-2">
                                <div class="form-group">
                                    <label for="cod_postal_id">Cod.Postal</label>
                                    <select type="text" class="form-control" value="{{$pasajero->localidad->cod_postal ?? 'N/A' }}" id="cod_postal_id" name="cod_postal_id" placeholder="Código">
                                        <option value="">Seleccione código postal</option>
                                        @if ($pasajero->localidad && old('cod_postal_id', $pasajero->cod_postal_id) == $pasajero->cod_postal_id)
                                            <option value="{{ $pasajero->cod_postal_id }}" selected>{{ $pasajero->localidad->cod_postal }}</option>
                                        @endif
                                    </select>
                                    @error('cod_postal_id')
                                        <small style="color: red">{{$message}}</small>
                                    @enderror
                                </div>
                            </div>
                        </div>
                        <hr>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <a href="{{ match (old('origen', request()->query('origen'))) { 'calendario' => route('calendarios.calendario', ['volver_modal' => '1']), 'asignadas' => route('calendarios.asignadas', ['volver_modal' => '1']), default => route('pasajeros.index') } }}" class="btn btn-secondary">Cancelar</a>
                                    <button type="submit" class="btn btn-info">Guardar</button>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@stop

@section('css')
@stop

@section('js')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const provinciaSelect = document.getElementById('provincia');
            const localidadSelect = document.getElementById('localidad');
            const codPostalSelect = document.getElementById('cod_postal_id');

            const oldProvincia = @json(old('provincia', optional($pasajero->localidad)->id_prov));
            const oldLocalidad = @json(old('localidad', optional($pasajero->localidad)->id_local));
            const oldCodPostal = @json(old('cod_postal_id', $pasajero->cod_postal_id));

            const setDefaultOption = (select, text) => {
                select.innerHTML = `<option value="">${text}</option>`;
            };

            const cargarLocalidades = async (idProv, localidadSeleccionada = '', restaurar = false) => {
                if (!restaurar) {
                    setDefaultOption(localidadSelect, 'Seleccione localidad');
                    setDefaultOption(codPostalSelect, 'Seleccione codigo postal');
                }

                if (!idProv) {
                    return;
                }

                try {
                    const endpoint = "{{ route('localidades.provincia', ['idProv' => '__ID__']) }}".replace('__ID__', encodeURIComponent(idProv));
                    const response = await fetch(endpoint, {
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });
                    const localidades = await response.json();

                    setDefaultOption(localidadSelect, 'Seleccione localidad');
                    localidades.forEach((item) => {
                        const option = document.createElement('option');
                        option.value = item.id_local;
                        option.textContent = item.localidad;

                        if (localidadSeleccionada && String(localidadSeleccionada) === String(item.id_local)) {
                            option.selected = true;
                        }

                        localidadSelect.appendChild(option);
                    });

                    if (localidadSelect.value) {
                        await cargarCodigosPostales(localidadSelect.value, oldCodPostal, restaurar);
                    }
                } catch (error) {
                    console.error('Error al cargar localidades:', error);
                }
            };

            const cargarCodigosPostales = async (idLocal, codPostalSeleccionado = '', restaurar = false) => {
                if (!restaurar) {
                    setDefaultOption(codPostalSelect, 'Seleccione codigo postal');
                }

                if (!idLocal) {
                    return;
                }

                try {
                    const endpoint = "{{ route('localidades.codigos_postales', ['idLocal' => '__ID__']) }}".replace('__ID__', encodeURIComponent(idLocal));
                    const response = await fetch(endpoint, {
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });
                    const codigos = await response.json();

                    setDefaultOption(codPostalSelect, 'Seleccione codigo postal');
                    codigos.forEach((item) => {
                        const option = document.createElement('option');
                        option.value = item.id;
                        option.textContent = item.cod_postal;

                        if (codPostalSeleccionado && String(codPostalSeleccionado) === String(item.id)) {
                            option.selected = true;
                        }

                        codPostalSelect.appendChild(option);
                    });
                } catch (error) {
                    console.error('Error al cargar codigos postales:', error);
                }
            };

            provinciaSelect.addEventListener('change', function() {
                cargarLocalidades(this.value);
            });

            localidadSelect.addEventListener('change', function() {
                cargarCodigosPostales(this.value);
            });

            if (oldProvincia) {
                provinciaSelect.value = String(oldProvincia);
                cargarLocalidades(String(oldProvincia), oldLocalidad, true);
            } else {
                setDefaultOption(localidadSelect, 'Seleccione localidad');
                setDefaultOption(codPostalSelect, 'Seleccione codigo postal');
            }
        });
    </script>
@stop
