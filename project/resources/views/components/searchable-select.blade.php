@props([
    'name',
    'id' => null,
    'value' => '',
    'options' => [],
    'placeholder' => 'Buscar...',
    'class' => '',
])

@php
    $id = $id ?: $name;
    $options = collect($options)->map(fn ($option) => [
        'value' => (string) ($option['value'] ?? ''),
        'label' => (string) ($option['label'] ?? ''),
        'data' => $option['data'] ?? [],
    ]);
    $selectedValue = (string) old($name, $value);
    $selected = $options->first(fn ($option) => $option['value'] === $selectedValue);
    $selectedLabel = $selected['label'] ?? '';
    $inputClass = 'w-full rounded-lg border border-gray-300 bg-white py-2 pr-16 pl-3 text-sm text-gray-800 placeholder:text-gray-400 focus:border-blue-600 focus:outline focus:outline-2 focus:outline-offset-1 focus:outline-blue-600';
@endphp

<div
    class="relative {{ $class }}"
    data-searchable-select
    data-searchable-name="{{ $name }}"
>
    <input type="hidden" name="{{ $name }}" value="{{ $selectedValue }}" data-searchable-value>

    <input
        id="{{ $id }}"
        type="text"
        value="{{ $selectedLabel }}"
        autocomplete="off"
        placeholder="{{ $placeholder }}"
        class="{{ $inputClass }}"
        data-searchable-text
        role="combobox"
        aria-autocomplete="list"
        aria-expanded="false"
        aria-controls="{{ $id }}-menu"
    >

    <button
        type="button"
        data-searchable-clear
        class="{{ $selectedValue === '' ? 'hidden' : '' }} absolute top-1/2 right-8 inline-flex h-6 w-6 -translate-y-1/2 cursor-pointer items-center justify-center rounded-md border-0 bg-transparent p-0 text-gray-400 hover:bg-gray-100 hover:text-gray-600"
        aria-label="Limpiar selección"
        tabindex="-1"
    >
        <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
        </svg>
    </button>

    <button
        type="button"
        data-searchable-toggle
        class="absolute top-1/2 right-2 inline-flex h-7 w-7 -translate-y-1/2 cursor-pointer items-center justify-center rounded-md border-0 bg-transparent p-0 text-gray-400 hover:bg-gray-100 hover:text-gray-600"
        aria-label="Mostrar opciones"
        tabindex="-1"
    >
        <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.17l3.71-3.94a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd" />
        </svg>
    </button>

    <div
        id="{{ $id }}-menu"
        data-searchable-menu
        class="absolute z-30 mt-1 hidden max-h-60 w-full overflow-auto rounded-lg border border-gray-200 bg-white py-1 shadow-lg"
    >
        <div data-searchable-options>
            @foreach ($options as $option)
                <button
                    type="button"
                    data-searchable-option
                    data-value="{{ $option['value'] }}"
                    @foreach ($option['data'] as $dataKey => $dataValue)
                        data-{{ $dataKey }}="{{ $dataValue }}"
                    @endforeach
                    class="block w-full cursor-pointer border-0 bg-transparent px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-50"
                >
                    {{ $option['label'] }}
                </button>
            @endforeach
        </div>

        <p data-searchable-empty class="hidden px-3 py-2 text-sm text-gray-500">
            Sin resultados.
        </p>
    </div>
</div>

@once
    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const roots = [...document.querySelectorAll('[data-searchable-select]')];

                const closeAll = (except = null) => {
                    roots.forEach((root) => {
                        if (root !== except) {
                            root.searchableSelect?.close();
                        }
                    });
                };

                roots.forEach((root) => {
                    if (root.dataset.searchableReady === '1') {
                        return;
                    }

                    root.dataset.searchableReady = '1';

                    const hidden = root.querySelector('[data-searchable-value]');
                    const text = root.querySelector('[data-searchable-text]');
                    const menu = root.querySelector('[data-searchable-menu]');
                    const clear = root.querySelector('[data-searchable-clear]');
                    const toggle = root.querySelector('[data-searchable-toggle]');
                    const empty = root.querySelector('[data-searchable-empty]');
                    const options = [...root.querySelectorAll('[data-searchable-option]')];
                    const emptyOption = options.find((option) => option.dataset.value === '');
                    let term = '';
                    let activeOption = null;

                    const labelFor = (value) => options.find((option) => option.dataset.value === value)?.textContent.trim() ?? '';
                    const visibleOptions = () => options.filter((option) => !option.classList.contains('hidden'));

                    const refreshClear = () => {
                        clear?.classList.toggle('hidden', hidden.value === '');
                    };

                    const setActiveOption = (option) => {
                        activeOption = option;

                        options.forEach((candidate) => {
                            candidate.classList.toggle('bg-blue-50', candidate === option);
                        });

                        option?.scrollIntoView({ block: 'nearest' });
                    };

                    const filter = () => {
                        const value = term.trim().toLocaleLowerCase();
                        let matches = 0;

                        options.forEach((option) => {
                            const available = option.dataset.available !== '0';
                            const matchesTerm = value === '' || option.textContent.trim().toLocaleLowerCase().includes(value);
                            const show = available && matchesTerm;

                            option.classList.toggle('hidden', !show);

                            if (show) {
                                matches += 1;
                            }
                        });

                        empty?.classList.toggle('hidden', matches > 0);

                        if (!activeOption || activeOption.classList.contains('hidden')) {
                            const selectedOption = options.find(
                                (option) => option.dataset.value === hidden.value && !option.classList.contains('hidden')
                            );

                            setActiveOption(selectedOption ?? visibleOptions()[0] ?? null);
                        }

                        refreshClear();
                    };

                    const open = (resetTerm = true) => {
                        closeAll(root);

                        if (resetTerm) {
                            term = '';
                            text.select();
                        }

                        root.classList.add('is-open');
                        menu.classList.remove('hidden');
                        text.setAttribute('aria-expanded', 'true');
                        filter();
                    };

                    const close = () => {
                        root.classList.remove('is-open');
                        menu.classList.add('hidden');
                        text.setAttribute('aria-expanded', 'false');
                        text.value = labelFor(hidden.value);
                        term = '';
                        setActiveOption(null);
                    };

                    const setValue = (value, label = null, dispatch = false) => {
                        hidden.value = value;
                        text.value = label ?? labelFor(value);
                        refreshClear();

                        if (dispatch) {
                            hidden.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    };

                    root.searchableSelect = {
                        getValue: () => hidden.value,
                        setValue: (value, label = null) => setValue(value, label),
                        reset: () => setValue('', emptyOption?.textContent.trim() ?? ''),
                        refresh: filter,
                        open: () => open(true),
                        close,
                    };

                    options.forEach((option) => {
                        option.addEventListener('click', () => {
                            setValue(option.dataset.value, option.textContent.trim(), true);
                            close();
                        });

                        option.addEventListener('mouseenter', () => setActiveOption(option));
                    });

                    toggle?.addEventListener('click', (event) => {
                        event.preventDefault();

                        if (root.classList.contains('is-open')) {
                            close();
                        } else {
                            open(true);
                        }
                    });

                    clear?.addEventListener('click', (event) => {
                        event.preventDefault();
                        setValue('', emptyOption?.textContent.trim() ?? '', true);
                        open(true);
                    });

                    text?.addEventListener('focus', () => open(true));
                    text?.addEventListener('click', () => open(true));

                    text?.addEventListener('input', () => {
                        term = text.value;
                        root.classList.add('is-open');
                        menu.classList.remove('hidden');
                        text.setAttribute('aria-expanded', 'true');
                        filter();
                    });

                    text?.addEventListener('keydown', (event) => {
                        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                            event.preventDefault();

                            if (!root.classList.contains('is-open')) {
                                open(false);
                            }

                            const items = visibleOptions();
                            const current = items.indexOf(activeOption);

                            if (event.key === 'ArrowDown') {
                                setActiveOption(items[current < 0 || current === items.length - 1 ? 0 : current + 1] ?? null);
                            } else {
                                setActiveOption(items[current <= 0 ? items.length - 1 : current - 1] ?? null);
                            }
                        } else if (event.key === 'Enter') {
                            if (activeOption) {
                                event.preventDefault();
                                setValue(activeOption.dataset.value, activeOption.textContent.trim(), true);
                                close();
                            }
                        } else if (event.key === 'Escape') {
                            close();
                        }
                    });

                    text?.addEventListener('blur', () => {
                        setTimeout(() => {
                            if (!root.contains(document.activeElement)) {
                                close();
                            }
                        }, 0);
                    });

                    document.addEventListener('click', (event) => {
                        if (!root.contains(event.target)) {
                            close();
                        }
                    });

                    refreshClear();
                });
            });
        </script>
    @endpush
@endonce
