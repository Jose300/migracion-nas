@extends('errors.layout')

@section('code', '401')
@section('title', 'No Autorizado')
@section('message', 'Debes iniciar sesión para acceder a este recurso.')
@section('actions')
    <a href="{{ route('login') }}" class="btn btn-success">
        <i class="ti ti-login me-1"></i> Volver al Login
    </a>
@endsection
