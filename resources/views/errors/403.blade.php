@extends('errors.layout')

@section('code', '403')
@section('title', 'Acceso Denegado')
@section('message', 'No tienes los permisos necesarios para acceder a esta sección.')
@section('actions')
    <a href="{{ url('/') }}" class="btn btn-success">
        <i class="ti ti-home me-1"></i> Ir al Inicio
    </a>
    <a href="{{ route('login') }}" class="btn btn-outline-secondary">
        <i class="ti ti-login me-1"></i> Volver al Login
    </a>
@endsection
