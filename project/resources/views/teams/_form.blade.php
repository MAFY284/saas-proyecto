@csrf

@if ($team->exists)
    @method('PUT')
@endif

@php
    $isActive = (int) old('is_active', $team->exists ? $team->is_active : 0) === 1;

    $baseFieldClass = 'w-full rounded-lg border px-[0.7rem] py-[0.55rem] font-sans focus:border-blue-600 focus:outline focus:outline-2 focus:outline-offset-1 focus:outline-blue-600';
    $stateFieldClass = $isActive
        ? 'border-gray-200 bg-gray-100 text-gray-500 cursor-not-allowed pointer-events-none select-none'
        : 'border-gray-300 bg-white text-gray-900';
    $fieldClass = $baseFieldClass . ' ' . $stateFieldClass;

    $hasLogo = $team->exists && !empty($team->logo_url);
    $logoUrl = '';

    if ($hasLogo) {
        $cleanPath = str_replace(['public/', '/storage/'], '', $team->logo_url);
        $logoUrl = asset('storage/' . $cleanPath);
    }
@endphp

<!-- Aviso cuando el equipo está activo -->
<div id="active-lock-notice" class="{{ $isActive ? '' : 'hidden' }} mb-5 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-800">
    Este equipo está <strong>Activo</strong>. Todos los campos están deshabilitados; para modificarlos primero presiona <strong>Desactivar</strong>.
</div>

<div class="grid grid-cols-1 gap-x-8 gap-y-5 md:grid-cols-2 xl:grid-cols-3">
    <!-- Nombre del equipo -->
    <div class="md:col-span-2 xl:col-span-2">
        <label for="name" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Nombre del equipo</label>
        <input
            id="name"
            name="name"
            type="text"
            value="{{ old('name', $team->name) }}"
            required
            placeholder="Ej. Deportivo Apatzingán"
            data-lockable
            {{ $isActive ? 'disabled' : '' }}
            class="{{ $fieldClass }}"
        >
        @error('name')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>

    <!-- Nombre corto / Abreviatura -->
    <div>
        <label for="short_name" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Abreviatura / Código</label>
        <input
            id="short_name"
            name="short_name"
            type="text"
            value="{{ old('short_name', $team->short_name) }}"
            placeholder="Ej. APT"
            data-lockable
            {{ $isActive ? 'disabled' : '' }}
            class="{{ $fieldClass }}"
        >
        @error('short_name')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>

    <!-- Localidad -->
    <div>
        <label for="locality_id" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Localidad</label>
        <select
            id="locality_id"
            name="locality_id"
            required
            data-lockable
            {{ $isActive ? 'disabled' : '' }}
            class="{{ $fieldClass }}"
        >
            <option value="" disabled hidden>Selecciona una localidad</option>
            @foreach ($localities as $locality)
                <option value="{{ $locality->id }}" @selected(old('locality_id', $team->locality_id) == $locality->id)>
                    {{ $locality->name }}
                </option>
            @endforeach
        </select>
        @error('locality_id')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>

    <!-- Liga -->
    <div>
        <label for="league_id" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Liga</label>
        <select
            id="league_id"
            name="league_id"
            data-lockable
            {{ $isActive ? 'disabled' : '' }}
            class="{{ $fieldClass }}"
        >
            <option value="">Sin liga</option>
            @foreach ($leagues as $league)
                <option value="{{ $league->id }}" @selected(old('league_id', $team->league_id) == $league->id)>
                    {{ $league->name }}
                </option>
            @endforeach
        </select>
        @error('league_id')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>

    <!-- Sede / Cancha -->
    <div>
        <label for="field_id" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Sede / Cancha</label>
        <select
            id="field_id"
            name="field_id"
            data-lockable
            {{ $isActive ? 'disabled' : '' }}
            class="{{ $fieldClass }}"
        >
            <option value="">Sin sede / cancha</option>
            @foreach ($fields as $field)
                <option value="{{ $field->id }}" @selected(old('field_id', $team->field_id) == $field->id)>
                    {{ $field->name }}
                </option>
            @endforeach
        </select>
        @error('field_id')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>

    <!-- Correo de contacto -->
    <div>
        <label for="contact_email" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Correo de contacto</label>
        <input
            id="contact_email"
            name="contact_email"
            type="email"
            value="{{ old('contact_email', $team->contact_email) }}"
            placeholder="correo@ejemplo.com"
            data-lockable
            {{ $isActive ? 'disabled' : '' }}
            class="{{ $fieldClass }}"
        >
        @error('contact_email')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>

    <!-- Teléfono de contacto -->
    <div>
        <label for="contact_phone" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Teléfono de contacto</label>
        <input
            id="contact_phone"
            name="contact_phone"
            type="text"
            value="{{ old('contact_phone', $team->contact_phone) }}"
            placeholder="4431234567"
            maxlength="20"
            data-lockable
            {{ $isActive ? 'disabled' : '' }}
            class="{{ $fieldClass }}"
        >
        <p class="mt-1 text-xs text-gray-400">10 dígitos, incluyendo una clave LADA válida (ej. 443 Morelia, 55 CDMX).</p>
        @error('contact_phone')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>

    <!-- Estado (Activo / Inactivo controlado por el botón superior) -->
    <div>
        <label for="status_display" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Estado</label>
        <input type="hidden" id="is_active" name="is_active" value="{{ $isActive ? '1' : '0' }}">
        <input
            id="status_display"
            type="text"
            value="{{ $isActive ? 'Activo' : 'Inactivo' }}"
            readonly
            class="w-full cursor-default rounded-lg border px-[0.7rem] py-[0.55rem] font-sans font-semibold focus:outline-none {{ $isActive ? 'border-emerald-300 bg-emerald-50 text-emerald-800' : 'border-gray-300 bg-gray-100 text-gray-600' }}"
        >
        @error('is_active')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>

    <!-- Zona Interactiva de Carga de Logo -->
    <div class="md:col-span-2 xl:col-span-3">
        <label class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Logo del equipo</label>

        <div
            id="drop-zone"
            class="relative border-2 border-dashed border-gray-300 rounded-lg p-5 flex flex-col items-center justify-center transition bg-gray-50 overflow-hidden {{ $isActive ? 'opacity-65 pointer-events-none select-none cursor-not-allowed' : '' }}"
        >
            <input
                id="logo_url"
                name="logo_url"
                type="file"
                accept="image/*"
                data-lockable
                {{ $isActive ? 'disabled' : '' }}
                class="hidden"
            >

            <div id="upload-prompt" class="text-center py-4 {{ $hasLogo ? 'hidden' : '' }}">
                <svg class="mx-auto h-10 w-10 text-gray-400 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                </svg>
                <p class="text-sm text-gray-600 font-medium mb-1">
                    Arrastra y suelta tu imagen aquí o selecciona una
                </p>
                <button
                    type="button"
                    id="select-file-btn"
                    {{ $isActive ? 'disabled' : '' }}
                    class="inline-flex items-center justify-center rounded-lg bg-white border border-gray-300 px-3 py-1.5 text-xs font-semibold text-gray-700 shadow-sm hover:bg-gray-50 cursor-pointer disabled:cursor-not-allowed"
                >
                    Seleccionar archivo
                </button>
                <p class="text-xs text-gray-400 mt-2">PNG, JPG, GIF hasta 2MB</p>
            </div>

            <div id="preview-container" class="{{ $hasLogo ? 'flex' : 'hidden' }} flex-col items-center">
                <img
                    id="image-preview"
                    src="{{ $hasLogo ? $logoUrl : '#' }}"
                    alt="Vista previa del logo"
                    style="height: 85px; width: 85px; object-fit: contain;"
                    class="rounded-md border border-gray-200 bg-white shadow-sm mb-1.5"
                    onerror="this.src='https://via.placeholder.com/85?text=Error+Img'"
                >
                <p id="file-name" class="text-xs text-gray-500 font-medium truncate max-w-xs mb-1.5">
                    {{ $hasLogo ? 'Logo actual guardado' : '' }}
                </p>

                <div>
                    <button
                        type="button"
                        id="change-image-btn"
                        {{ $isActive ? 'disabled' : '' }}
                        class="{{ $isActive ? 'hidden' : '' }} text-xs text-blue-600 hover:text-blue-800 font-semibold cursor-pointer"
                    >
                        Cambiar imagen
                    </button>
                </div>
            </div>
        </div>

        @error('logo_url')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>
</div>

<!-- Script de control interactivo -->
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const teamForm = document.getElementById('team-form');
        const fileInput = document.getElementById('logo_url');
        const uploadPrompt = document.getElementById('upload-prompt');
        const previewContainer = document.getElementById('preview-container');
        const imagePreview = document.getElementById('image-preview');
        const fileName = document.getElementById('file-name');
        const selectBtn = document.getElementById('select-file-btn');
        const changeBtn = document.getElementById('change-image-btn');
        const dropZone = document.getElementById('drop-zone');

        const toggleStatusBtn = document.getElementById('toggle-status-btn');
        const isActiveInput = document.getElementById('is_active');
        const statusDisplay = document.getElementById('status_display');
        const lockNotice = document.getElementById('active-lock-notice');
        const lockableFields = document.querySelectorAll('[data-lockable]');

        const enabledClasses = ['border-gray-300', 'bg-white', 'text-gray-900'];
        const disabledClasses = ['border-gray-200', 'bg-gray-100', 'text-gray-500', 'cursor-not-allowed', 'pointer-events-none', 'select-none'];

        function applyLockState(locked) {
            lockableFields.forEach(function (field) {
                field.disabled = locked;
                if (locked) {
                    field.setAttribute('disabled', 'disabled');
                    field.classList.remove(...enabledClasses);
                    field.classList.add(...disabledClasses);
                } else {
                    field.removeAttribute('disabled');
                    field.classList.remove(...disabledClasses);
                    field.classList.add(...enabledClasses);
                }
            });

            if (selectBtn) {
                selectBtn.disabled = locked;
            }

            if (changeBtn) {
                changeBtn.disabled = locked;
                changeBtn.classList.toggle('hidden', locked);
            }

            if (dropZone) {
                dropZone.classList.toggle('opacity-65', locked);
                dropZone.classList.toggle('pointer-events-none', locked);
                dropZone.classList.toggle('select-none', locked);
                dropZone.classList.toggle('cursor-not-allowed', locked);
            }

            if (lockNotice) {
                lockNotice.classList.toggle('hidden', !locked);
            }
        }

        // Aseguramos el estado visual inicial desde el primer instante
        if (isActiveInput) {
            applyLockState(isActiveInput.value === '1');
        }

        // Habilitamos todos los campos justo al enviar el formulario para que el navegador
        // incluya sus valores en el POST (los inputs con disabled no se envían en HTML).
        if (teamForm) {
            teamForm.addEventListener('submit', function () {
                lockableFields.forEach(function (field) {
                    field.disabled = false;
                    field.removeAttribute('disabled');
                });
            });
        }

        if (toggleStatusBtn && isActiveInput && statusDisplay) {
            toggleStatusBtn.addEventListener('click', function () {
                const currentlyActive = isActiveInput.value === '1';
                const nextActive = !currentlyActive;

                isActiveInput.value = nextActive ? '1' : '0';
                statusDisplay.value = nextActive ? 'Activo' : 'Inactivo';
                toggleStatusBtn.textContent = nextActive ? 'Desactivar' : 'Activar';

                if (nextActive) {
                    statusDisplay.className = 'w-full cursor-default rounded-lg border px-[0.7rem] py-[0.55rem] font-sans font-semibold focus:outline-none border-emerald-300 bg-emerald-50 text-emerald-800';
                    toggleStatusBtn.className = 'inline-flex cursor-pointer items-center justify-center rounded-lg border px-4 py-2 text-sm font-semibold transition border-amber-300 bg-amber-50 text-amber-800 hover:bg-amber-100';
                } else {
                    statusDisplay.className = 'w-full cursor-default rounded-lg border px-[0.7rem] py-[0.55rem] font-sans font-semibold focus:outline-none border-gray-300 bg-gray-100 text-gray-600';
                    toggleStatusBtn.className = 'inline-flex cursor-pointer items-center justify-center rounded-lg border px-4 py-2 text-sm font-semibold transition border-emerald-300 bg-emerald-50 text-emerald-800 hover:bg-emerald-100';
                }

                applyLockState(nextActive);
            });
        }

        if (selectBtn) {
            selectBtn.addEventListener('click', function () {
                if (fileInput.disabled) return;
                fileInput.click();
            });
        }

        if (changeBtn) {
            changeBtn.addEventListener('click', function (e) {
                e.preventDefault();
                if (fileInput.disabled) return;
                fileInput.click();
            });
        }

        fileInput.addEventListener('change', function (e) {
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function (e) {
                    imagePreview.src = e.target.result;
                    fileName.textContent = file.name;
                    uploadPrompt.classList.add('hidden');
                    previewContainer.classList.remove('hidden');
                    previewContainer.classList.add('flex');
                };
                reader.readAsDataURL(file);
            }
        });

        dropZone.addEventListener('dragover', function (e) {
            e.preventDefault();
            if (fileInput.disabled) return;
            dropZone.classList.add('border-blue-600', 'bg-blue-50/50');
        });

        dropZone.addEventListener('dragleave', function (e) {
            e.preventDefault();
            dropZone.classList.remove('border-blue-600', 'bg-blue-50/50');
        });

        dropZone.addEventListener('drop', function (e) {
            e.preventDefault();
            dropZone.classList.remove('border-blue-600', 'bg-blue-50/50');
            if (fileInput.disabled) return;

            const file = e.dataTransfer.files[0];
            if (file && file.type.startsWith('image/')) {
                const dataTransfer = new DataTransfer();
                dataTransfer.items.add(file);
                fileInput.files = dataTransfer.files;

                const reader = new FileReader();
                reader.onload = function (e) {
                    imagePreview.src = e.target.result;
                    fileName.textContent = file.name;
                    uploadPrompt.classList.add('hidden');
                    previewContainer.classList.remove('hidden');
                    previewContainer.classList.add('flex');
                };
                reader.readAsDataURL(file);
            }
        });
    });
</script>