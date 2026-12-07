@extends('errors.layout')

@section('code', '419')
@section('title', 'Sesión Expirada')
@section('message', 'Tu sesión ha caducado por inactividad. Por favor inicia sesión nuevamente para continuar.')
@section('actions')
    <a href="{{ route('login') }}" class="btn btn-success">
        <i class="ti ti-login me-1"></i> Volver al Login
    </a>
@endsection
