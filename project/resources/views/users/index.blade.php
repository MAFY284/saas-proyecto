@extends('layouts.crud')

@section('title', 'Usuarios')
@section('module', 'Usuarios')

@section('header-search')
    <form method="GET" action="{{ route('users.index') }}" role="search" data-users-search>
        <label for="crud-search" class="sr-only">Buscar usuarios</label>
        <div class="relative">
            <svg
                class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-gray-400"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                aria-hidden="true"
            >
                <circle cx="11" cy="11" r="7" />
                <path stroke-linecap="round" d="M20 20l-3-3" />
            </svg>
            <input
                id="crud-search"
                type="search"
                name="q"
                value="{{ $search }}"
                placeholder="Buscar..."
                maxlength="100"
                class="w-full rounded-lg border border-gray-300 py-2 pr-3 pl-9 text-sm text-gray-800 placeholder:text-gray-400 focus:border-blue-600 focus:outline focus:outline-2 focus:outline-offset-1 focus:outline-blue-600"
            >
        </div>
    </form>
@endsection

@if (auth()->user()->canAccessAction('users', 'create'))
@section('actions')
    <a
        href="{{ route('users.create') }}"
        class="inline-flex items-center justify-center rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white no-underline hover:bg-blue-700"
    >
        Crear Usuario
    </a>
@endsection

@endif

@if ($canSelect)
@section('header-center')
    <div id="bulk-menu" class="relative hidden" hidden>
        <button
            type="button"
            id="bulk-menu-toggle"
            class="inline-flex cursor-pointer items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50"
            aria-expanded="false"
            aria-controls="bulk-menu-panel"
            aria-haspopup="true"
        >
            Acciones
        </button>
        <div
            id="bulk-menu-panel"
            class="absolute left-0 top-full z-30 mt-1 hidden w-48 rounded-lg border border-gray-200 bg-white py-1 shadow-lg"
        >
            @if ($canDelete)
                <button
                    type="submit"
                    form="bulk-form"
                    formaction="{{ route('users.destroy') }}"
                    name="_method"
                    value="DELETE"
                    id="delete-selected"
                    class="block w-full cursor-pointer border-0 bg-transparent px-3 py-2 text-left text-sm text-red-700 hover:bg-red-50"
                    onclick="return confirm('¿Eliminar los usuarios seleccionados?')"
                >
                    Eliminar
                </button>
            @endif
            @if ($canWrite)
                <button
                    type="submit"
                    form="bulk-form"
                    formaction="{{ route('users.process') }}"
                    id="process-selected"
                    class="block w-full cursor-pointer border-0 bg-transparent px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-50"
                    onclick="return confirm('¿Desactivar los usuarios seleccionados?')"
                >
                    Desactivar seleccionados
                </button>
            @endif
        </div>
    </div>
@endsection

@endif

@section('header-right')
    <div data-users-search-pagination>
        @include('pagination.header', ['paginator' => $users])
    </div>
@endsection

@section('content')
    <p class="sr-only" role="status" data-users-search-status></p>
    <p class="mb-4 text-sm text-red-700" role="alert" data-users-search-error hidden>No se pudo actualizar la búsqueda. Pulsa Enter para reintentar.</p>

    @if ($canSelect)
        <form id="bulk-form" method="POST">
            @csrf
        </form>
    @endif

    <div class="overflow-x-auto">
        <table class="min-w-full border-collapse text-left text-sm">
            <thead>
                <tr class="border-b border-gray-200 text-xs uppercase tracking-wide text-gray-500">
                    @if ($canSelect)
                        <th class="w-10 px-3 py-3">
                            <input
                                id="select-all"
                                type="checkbox"
                                class="rounded border-gray-300"
                                aria-label="Seleccionar todos"
                            >
                        </th>
                    @endif
                    <th class="w-12 px-3 py-3"></th>
                    <th class="px-3 py-3">Nombre</th>
                    <th class="px-3 py-3">Email</th>
                    <th class="px-3 py-3">Rol del sistema</th>
                    <th class="px-3 py-3">Tipos de participante</th>
                    <th class="px-3 py-3">Fecha de creación</th>
                </tr>
            </thead>
            <tbody data-users-search-results>
                @include('users.rows')
            </tbody>
        </table>
    </div>
@endsection

@if ($canSelect)
    @include('layouts.partials.crud-bulk-scripts')
@endif
