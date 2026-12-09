@csrf
@if ($elimination->exists) @method('PUT') @endif

@php
    $fieldClass = 'w-full rounded-lg border border-gray-300 bg-white px-[0.7rem] py-[0.55rem] font-sans focus:border-blue-600 focus:outline focus:outline-2 focus:outline-offset-1 focus:outline-blue-600';
@endphp

<div class="grid grid-cols-1 gap-x-8 gap-y-5 md:grid-cols-2 xl:grid-cols-3">
    <div>
        <label for="tournament_id" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Torneo</label>
        <select id="tournament_id" name="tournament_id" required class="{{ $fieldClass }}">
            <option value="" disabled hidden @selected(! old('tournament_id', $elimination->tournament_id))>Selecciona un torneo</option>
            @foreach ($tournaments as $tournament)
                <option value="{{ $tournament->id }}" @selected((int) old('tournament_id', $elimination->tournament_id) === $tournament->id)>
                    {{ $tournament->name }}
                </option>
            @endforeach
        </select>
        <span class="mt-1.5 block text-xs text-gray-500">La eliminatoria pertenece a este torneo.</span>
        @error('tournament_id')<span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>@enderror
    </div>

    <div>
        <label for="name" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Nombre de la eliminatoria</label>
        <input id="name" name="name" type="text" value="{{ old('name', $elimination->name) }}" placeholder="Ej. Cuartos de final" required class="{{ $fieldClass }}">
        <span class="mt-1.5 block text-xs text-gray-500">Debe ser único dentro del torneo.</span>
        @error('name')<span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>@enderror
    </div>

    <div>
        <label for="order" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Orden</label>
        <input id="order" name="order" type="number" min="1" max="999" value="{{ old('order', $elimination->order ?? 1) }}" class="{{ $fieldClass }}">
        <span class="mt-1.5 block text-xs text-gray-500">Sirve para ordenar las rondas del torneo.</span>
        @error('order')<span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>@enderror
    </div>

    <div>
        <label for="start_date" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Fecha de inicio</label>
        <input id="start_date" name="start_date" type="date" value="{{ old('start_date', $elimination->start_date?->format('Y-m-d')) }}" class="{{ $fieldClass }}">
        @error('start_date')<span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>@enderror
    </div>

    <div>
        <label for="end_date" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Fecha de fin</label>
        <input id="end_date" name="end_date" type="date" value="{{ old('end_date', $elimination->end_date?->format('Y-m-d')) }}" class="{{ $fieldClass }}">
        @error('end_date')<span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>@enderror
    </div>

    <div>
        <label for="status" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Estado</label>
        <select id="status" name="status" required class="{{ $fieldClass }}">
            @foreach ($statuses as $value => $label)
                <option value="{{ $value }}" @selected(old('status', $elimination->status ?? 'scheduled') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        @error('status')<span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>@enderror
    </div>
</div>
