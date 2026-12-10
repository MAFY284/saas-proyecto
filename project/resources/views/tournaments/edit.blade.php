@extends('layouts.crud')

@php
    $canWrite = auth()->user()->canAccess('tournaments', true);
    $status = strtolower((string) ($tournament->status ?? ''));
    $isLocked = in_array($status, ['active', 'finished', 'finalizado'], true);
@endphp

@section('actions')
    @if ($canWrite && ! $isLocked)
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
    @if ($tournament->format === 'relampago')
        <a
            href="{{ route('tournaments.show', $tournament) }}"
            class="inline-flex items-center justify-center rounded-lg border border-blue-200 bg-blue-50 px-4 py-2 text-sm font-semibold text-blue-700 no-underline hover:bg-blue-100"
        >
            Ir a eliminatorias
        </a>
    @endif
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