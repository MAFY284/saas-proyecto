@extends('layouts.crud')

@section('title', 'Editar Torneo de Copa')
@section('subtitle', 'Torneos de Copa')
@section('module', 'Editar Torneo de Copa')

@section('actions')
    <button
        type="submit"
        form="cup-tournament-form"
        class="inline-flex cursor-pointer items-center justify-center rounded-lg border-0 bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-800"
    >
        Guardar
    </button>
    <a
        href="{{ route('tournaments-pro.index') }}"
        class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 no-underline hover:bg-gray-50"
    >
        Cancelar
    </a>
@endsection

@section('content')
    <form id="cup-tournament-form" method="POST" action="{{ route('tournaments-pro.update', $tournament->id) }}" class="h-full w-full">
        @include('tournaments-pro._form', [
            'tournament' => $tournament,
            'leagues' => $leagues,
            'teams' => $teams,
            'selectedTeamIds' => $selectedTeamIds,
        ])
    </form>
@endsection