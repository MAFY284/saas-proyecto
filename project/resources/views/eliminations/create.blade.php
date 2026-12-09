@extends('layouts.crud')
@php
    $canCreate = auth()->user()->canAccessAction('eliminations', 'create');
@endphp

@section('title', 'Crear eliminatoria')
@section('subtitle', 'Eliminatorias')
@section('module', 'Nueva eliminatoria')

@section('actions')
    @if ($canCreate)
        <button type="submit" form="elimination-form" class="inline-flex cursor-pointer items-center justify-center rounded-lg border-0 bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-800">Guardar</button>
    @endif
    <a href="{{ route('eliminations.index') }}" class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 no-underline hover:bg-gray-50">Cancelar</a>
@endsection

@if ($canCreate)
@section('content')
    <form id="elimination-form" method="POST" action="{{ route('eliminations.store') }}" class="h-full w-full">
        @include('eliminations._form', ['elimination' => $elimination])
    </form>
@endsection
@else
@section('content')
    <p class="text-sm text-gray-600">No tienes permiso de creación para este módulo.</p>
@endsection
@endif
