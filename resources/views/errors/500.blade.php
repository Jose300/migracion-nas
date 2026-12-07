@extends('errors.layout')

@section('code', '500')
@section('title', 'Error Interno del Servidor')
@section('message', 'Ocurrió un error inesperado en el servidor. Intenta nuevamente o contacta al administrador.')
@section('actions')
    <a href="{{ url('/') }}" class="btn btn-success">
        <i class="ti ti-home me-1"></i> Volver al Inicio
    </a>
@endsection
