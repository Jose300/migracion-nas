@extends('errors.layout')

@section('code', '404')
@section('title', 'Página No Encontrada')
@section('message', 'Lo sentimos, la página o recurso que estás buscando no existe o fue movido.')
@section('actions')
    <a href="{{ url('/') }}" class="btn btn-success">
        <i class="ti ti-home me-1"></i> Volver al Inicio
    </a>
@endsection
