@php
    $fieldClass = 'w-full rounded-lg border border-gray-300 bg-white px-[0.7rem] py-[0.55rem] font-sans focus:border-blue-600 focus:outline focus:outline-2 focus:outline-offset-1 focus:outline-blue-600';

    $editing = isset($player);
    $person = $editing ? $player->person : null;
    $currentTeam = $editing ? ($selectedTeam ?? $player->teams->first()) : null;
    $currentPositionId = $editing ? ($selectedPositionId ?? null) : null;
    $birthDate = $person?->birth_date
        ? \Illuminate\Support\Carbon::parse($person->birth_date)->format('Y-m-d')
        : '';
    $currentJerseyNumber = $currentTeam?->pivot?->jersey_number;
    $currentCaptain = $currentTeam?->pivot?->captain ?? '0';
    $currentPhotoUrl = $editing && $player->photo_url
        ? \Illuminate\Support\Facades\Storage::disk('public')->url($player->photo_url)
        : null;
@endphp

<div class="grid grid-cols-1 gap-x-8 gap-y-5 md:grid-cols-2 xl:grid-cols-3">
    <div>
        <label for="first_name" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Nombre</label>
        <input id="first_name" name="first_name" type="text"
            value="{{ old('first_name', $person?->first_name ?? '') }}" required class="{{ $fieldClass }}">
        @error('first_name') <span class="text-xs text-red-700">{{ $message }}</span> @enderror
    </div>

    <div>
        <label for="last_name" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Apellidos</label>
        <input id="last_name" name="last_name" type="text"
            value="{{ old('last_name', $person?->last_name ?? '') }}" required class="{{ $fieldClass }}">
        @error('last_name') <span class="text-xs text-red-700">{{ $message }}</span> @enderror
    </div>

    <div>
        <label for="birth_date" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Fecha de nacimiento</label>
        <input id="birth_date" name="birth_date" type="date"
            value="{{ old('birth_date', $birthDate) }}" class="{{ $fieldClass }}">
        @error('birth_date') <span class="text-xs text-red-700">{{ $message }}</span> @enderror
    </div>

    <div>
        <label for="status" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Estado</label>
        <select id="status" name="status" class="{{ $fieldClass }}">
            <option value="active" @selected(old('status', $person?->status ?? 'active') === 'active')>Activo</option>
            <option value="inactive" @selected(old('status', $person?->status ?? 'active') === 'inactive')>Inactivo</option>
        </select>
        @error('status') <span class="text-xs text-red-700">{{ $message }}</span> @enderror
    </div>

    <div>
        <label for="team_id" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Equipo</label>
        <select id="team_id" name="team_id" class="{{ $fieldClass }}">
            <option value="">Sin equipo</option>
            @foreach ($teams as $team)
                <option value="{{ $team->id }}" @selected(old('team_id', $currentTeam?->id ?? '') == $team->id)>{{ $team->name }}</option>
            @endforeach
        </select>
        @error('team_id') <span class="text-xs text-red-700">{{ $message }}</span> @enderror
    </div>

    <div>
        <label for="position_id" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Posición</label>
        <div class="flex items-center gap-2">
            <select id="position_id" name="position_id" class="{{ $fieldClass }}">
                <option value="">Sin posición</option>
                @foreach ($positions as $position)
                    <option value="{{ $position->id }}" @selected(old('position_id', $currentPositionId ?? '') == $position->id)>{{ $position->name }}</option>
                @endforeach
            </select>
            <button type="button" id="open-position-modal"
                class="shrink-0 cursor-pointer rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                {{ auth()->user()->canAccessAction('players', 'create') ? '+ Nueva' : 'Administrar' }}
            </button>
        </div>
        @error('position_id') <span class="text-xs text-red-700">{{ $message }}</span> @enderror
    </div>

    <div>
        <label for="jersey_number" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Número de camiseta</label>
        <input id="jersey_number" name="jersey_number" type="number" min="1" max="999"
            value="{{ old('jersey_number', $currentJerseyNumber ?? '') }}" class="{{ $fieldClass }}">
        @error('jersey_number') <span class="text-xs text-red-700">{{ $message }}</span> @enderror
    </div>

    <x-photo-upload
        name="photo"
        label="Fotografía del jugador"
        :max-mb="5"
        :url="$currentPhotoUrl"
        :remove-name="$editing ? 'remove_photo' : null"
    />

    <div>
        <label for="captain" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Capitán</label>
        <select id="captain" name="captain" class="{{ $fieldClass }}">
            <option value="0" @selected(old('captain', $currentCaptain) == '0')>No</option>
            <option value="1" @selected(old('captain', $currentCaptain) == '1')>Sí</option>
        </select>
        @error('captain') <span class="text-xs text-red-700">{{ $message }}</span> @enderror
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    // Solo letras Unicode (incluye ñ y acentos) y espacios en nombre y apellidos.
    ['first_name', 'last_name'].forEach(function (id) {
        const input = document.getElementById(id);
        if (!input) return;

        input.addEventListener('input', function () {
            input.value = input.value.replace(/[^\p{L} ]/gu, '');
        });
    });
});
</script>
@endpush
