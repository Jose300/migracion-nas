@extends('errors.layout')

@section('code', '429')
@section('title', 'Demasiadas Solicitudes')
@section('message', 'Has realizado demasiadas peticiones en poco tiempo. Espera unos segundos e intenta de nuevo.')
@section('actions')
    <a href="{{ url('/') }}" class="btn btn-success">
        <i class="ti ti-home me-1"></i> Volver al Inicio
    </a>
@endsection
