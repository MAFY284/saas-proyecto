@props(['name', 'label', 'maxMb', 'url' => null, 'removeName' => null, 'landscape' => false])

@php
    $removing = $removeName && (string) old($removeName, '0') === '1';
    $showPhoto = $url && ! $removing;
@endphp

<div data-photo-upload>
    <label for="{{ $name }}" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">{{ $label }}</label>

    <div @class(['flex gap-4', 'flex-col sm:flex-row sm:items-center' => $landscape, 'items-center' => ! $landscape])>
        <div class="flex shrink-0 items-center justify-center overflow-hidden border-2 border-gray-200 bg-gray-100"
            style="{{ $landscape ? 'width: 144px; height: 81px; border-radius: 8px;' : 'width: 80px; height: 80px; flex: 0 0 80px; border-radius: 50%;' }}">
            <img
                data-photo-preview
                data-original-url="{{ $url }}"
                @if ($showPhoto) src="{{ $url }}" @endif
                alt="{{ $label }}"
                width="80"
                height="80"
                style="display: {{ $showPhoto ? 'block' : 'none' }}; width: 100%; height: 100%; object-fit: cover;"
            >
            <div data-photo-placeholder aria-hidden="true"
                class="h-full w-full items-center justify-center"
                style="display: {{ $showPhoto ? 'none' : 'flex' }};">
                <svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="#9ca3af" stroke-width="1.5">
                    <circle cx="12" cy="8" r="4"></circle>
                    <path stroke-linecap="round" d="M4.5 21a7.5 7.5 0 0 1 15 0"></path>
                </svg>
            </div>
        </div>

        <div class="min-w-0 flex-1">
            <input
                id="{{ $name }}"
                name="{{ $name }}"
                type="file"
                accept=".jpg,.jpeg,.png,.webp,.gif,.bmp"
                class="w-full rounded-lg border border-gray-300 bg-white px-[0.7rem] py-[0.55rem] font-sans text-sm focus:border-blue-600 focus:outline focus:outline-2 focus:outline-offset-1 focus:outline-blue-600"
            >
            <div class="mt-2 flex flex-wrap items-center gap-3">
                <button data-photo-clear type="button" @if (! $url) hidden @endif
                    class="text-sm font-medium text-red-600 hover:text-red-800">
                    {{ $removing ? 'Deshacer eliminación' : 'Eliminar foto actual' }}
                </button>
                <span class="text-xs text-gray-500">Máximo {{ $maxMb }} MB · JPG, PNG, WEBP, GIF o BMP</span>
            </div>
            @if ($removeName)
                <input data-photo-remove type="hidden" name="{{ $removeName }}" value="{{ $removing ? 1 : 0 }}">
                <p class="mt-1 text-xs text-gray-500">Puedes mantener la foto, cambiarla o quitarla.</p>
            @endif
        </div>
    </div>

    @error($name) <span class="mt-1 block text-xs text-red-700">{{ $message }}</span> @enderror
    @if ($removeName)
        @error($removeName) <span class="mt-1 block text-xs text-red-700">{{ $message }}</span> @enderror
    @endif
</div>

@pushOnce('scripts', 'photo-upload')
    <script>
        document.querySelectorAll('[data-photo-upload]').forEach((upload) => {
            const input = upload.querySelector('input[type="file"]');
            const preview = upload.querySelector('[data-photo-preview]');
            const placeholder = upload.querySelector('[data-photo-placeholder]');
            const clear = upload.querySelector('[data-photo-clear]');
            const remove = upload.querySelector('[data-photo-remove]');
            const originalUrl = preview.dataset.originalUrl;
            let objectUrl = null;

            const releasePreview = () => {
                if (objectUrl) {
                    URL.revokeObjectURL(objectUrl);
                    objectUrl = null;
                }
            };

            const refresh = () => {
                releasePreview();
                const file = input.files[0];
                const removing = remove?.value === '1';
                objectUrl = file ? URL.createObjectURL(file) : null;
                const url = objectUrl || (removing ? '' : originalUrl);

                if (url) {
                    preview.src = url;
                } else {
                    preview.removeAttribute('src');
                }

                preview.style.display = url ? 'block' : 'none';
                placeholder.style.display = url ? 'none' : 'flex';
                clear.hidden = !file && !originalUrl;
                clear.textContent = file ? 'Quitar selección' : removing ? 'Deshacer eliminación' : 'Eliminar foto actual';
            };

            input.addEventListener('change', () => {
                if (input.files[0] && remove) {
                    remove.value = '0';
                }
                refresh();
            });

            clear.addEventListener('click', () => {
                if (input.files[0]) {
                    input.value = '';
                } else if (remove) {
                    remove.value = remove.value === '1' ? '0' : '1';
                }
                refresh();
            });

            window.addEventListener('pagehide', releasePreview);
            window.addEventListener('pageshow', refresh);
            refresh();
        });
    </script>
@endPushOnce
