@extends('errors.layout')

@section('code', '503')
@section('title', 'Servicio en Mantenimiento')
@section('message', 'El sistema se encuentra temporalmente en mantenimiento. Por favor intenta en unos minutos.')
@section('actions')
    <a href="{{ url()->current() }}" class="btn btn-success">
        <i class="ti ti-refresh me-1"></i> Reintentar
    </a>
@endsection
