@extends('layouts.crud')

@php
    $canWrite = auth()->user()->canAccess('tournaments', true);
@endphp

@section('title', 'Editar torneo')
@section('subtitle', 'Torneos')
@section('module', 'Editar torneo')

@section('actions')
    @if ($canWrite)
        <button
            type="submit"
            form="tournament-form"
            class="inline-flex cursor-pointer items-center justify-center rounded-lg border-0 bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-800"
        >
            Guardar
        </button>
    @endif
    <a
        href="{{ route('tournaments.index') }}"
        class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 no-underline hover:bg-gray-50"
    >
        Cancelar
    </a>
@endsection

@if ($canWrite)
    @section('content')
        <form id="tournament-form" method="POST" action="{{ route('tournaments.update', $tournament->id) }}" class="h-full w-full">
            @include('tournaments._form', ['tournament' => $tournament])
        </form>
    @endsection
@else
    @section('content')
        <p class="text-sm text-gray-600">No tienes permiso de escritura para este módulo.</p>
    @endsection
@endif
