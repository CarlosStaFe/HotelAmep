@extends('adminlte::auth.auth-page', ['authType' => 'login'])

@section('adminlte_css_pre')
    <link rel="stylesheet" href="{{ asset('vendor/icheck-bootstrap/icheck-bootstrap.min.css') }}">
@stop

@php
    $loginUrl = View::getSection('login_url') ?? config('adminlte.login_url', 'login');
    $registerUrl = View::getSection('register_url') ?? config('adminlte.register_url', 'register');
    $passResetUrl = View::getSection('password_reset_url') ?? config('adminlte.password_reset_url', 'password/reset');

    if (config('adminlte.use_route_url', false)) {
        $loginUrl = $loginUrl ? route($loginUrl) : '';
        $registerUrl = $registerUrl ? route($registerUrl) : '';
        $passResetUrl = $passResetUrl ? route($passResetUrl) : '';
    } else {
        $loginUrl = $loginUrl ? url($loginUrl) : '';
        $registerUrl = $registerUrl ? url($registerUrl) : '';
        $passResetUrl = $passResetUrl ? url($passResetUrl) : '';
    }
@endphp

@section('auth_header', 'Ingrese su email y contraseña')

@section('auth_body')
    <form action="{{ $loginUrl }}" method="post">
        @csrf

        {{-- Email field --}}
        <div class="input-group mb-3">
            <input type="email" name="email" class="form-control @error('email') is-invalid @enderror"
                value="{{ old('email') }}" placeholder="{{ __('adminlte::adminlte.email') }}" autofocus>

            <div class="input-group-append">
                <div class="input-group-text">
                    <span class="fas fa-envelope {{ config('adminlte.classes_auth_icon', '') }}"></span>
                </div>
            </div>

            @error('email')
                <span class="invalid-feedback" role="alert">
                    <strong>{{ $message }}</strong>
                </span>
            @enderror
        </div>

        {{-- Password field --}}
        <div class="input-group mb-3">
            <input type="password" name="password" id="password" class="form-control @error('password') is-invalid @enderror"
                placeholder="{{ __('adminlte::adminlte.password') }}">

            <div class="input-group-append">
                <div class="input-group-text" id="togglePassword" role="button" tabindex="0"
                    title="Mostrar contraseña" aria-label="Mostrar contraseña" aria-pressed="false" style="cursor: pointer;">
                    <span class="fas fa-eye {{ config('adminlte.classes_auth_icon', '') }}"></span>
                </div>
            </div>

            @error('password')
                <span class="invalid-feedback" role="alert">
                    <strong>{{ $message }}</strong>
                </span>
            @enderror
        </div>

        {{-- Login field --}}
        <div class="row">
            <div class="col-5 mr-5">
                <a href="{{ url('/') }}" class="btn btn-block btn-flat btn-secondary">
                    <span class="fas fa-solid fa-door-open"></span>
                     Volver
                </a>
            </div>
            <div class="col-5 mb-3">
                <button type=submit class="btn btn-block {{ config('adminlte.classes_auth_btn', 'btn-flat btn-primary') }}">
                    <span class="fas fa-sign-in-alt"></span>
                     Ingrese
                </button>
            </div>
        </div>

        <div class="row">
            <div class="col-7">
                <div class="icheck-primary" title="{{ __('adminlte::adminlte.remember_me_hint') }}">
                    <input type="checkbox" name="remember" id="remember" {{ old('remember') ? 'checked' : '' }}>
                    <label for="remember">
                        Recuérdame
                    </label>
                </div>
            </div>
        </div>

    </form>

    <script>
        (function () {
            var boton = document.getElementById('togglePassword');
            var campo = document.getElementById('password');
            var alternar = function () {
                var visible = campo.type === 'password';
                campo.type = visible ? 'text' : 'password';
                var texto = visible ? 'Ocultar contraseña' : 'Mostrar contraseña';
                boton.title = texto;
                boton.setAttribute('aria-label', texto);
                boton.setAttribute('aria-pressed', visible ? 'true' : 'false');
                boton.querySelector('span').className = boton.querySelector('span').className
                    .replace(visible ? 'fa-eye' : 'fa-eye-slash', visible ? 'fa-eye-slash' : 'fa-eye');
            };
            boton.addEventListener('click', alternar);
            boton.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    alternar();
                }
            });
        })();
    </script>
@stop

@section('auth_footer')
    {{-- Password reset link --}}
    @if($passResetUrl)
        <p class="my-0">
            <a href="{{ $passResetUrl }}">
                Olvidé mi contraseña
            </a>
        </p>
    @endif

    {{-- Register link --}}
    @if($registerUrl)
        <p class="my-0">
            <a href="{{ $registerUrl }}">
            </a>
        </p>
    @endif
@stop
