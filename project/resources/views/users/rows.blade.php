@forelse ($users as $user)
    @php
        $canEditUser = $canWrite && auth()->user()->canManageAccount($user);
        $canSelectUser = $canSelect && auth()->user()->canManageAccount($user) && ! $user->isBootstrapAdmin() && ! $user->is(auth()->user());
    @endphp
    <tr
        @if ($canEditUser)
            data-edit-url="{{ route('users.edit', $user) }}"
        @endif
        class="user-row border-b border-gray-100 {{ $canEditUser ? 'cursor-pointer hover:bg-gray-50' : '' }}"
    >
        @if ($canSelect)
            <td class="px-3 py-3" onclick="event.stopPropagation()">
                @if ($canSelectUser)
                    <input
                        form="bulk-form"
                        type="checkbox"
                        name="ids[]"
                        value="{{ $user->id }}"
                        class="row-check rounded border-gray-300"
                    >
                @endif
            </td>
        @endif
        <td class="px-3 py-3">
            <x-user-avatar :user="$user" size="sm" />
        </td>
        <td class="px-3 py-3 font-medium text-gray-800">
            {{ $user->name }}
            @if (! $user->is_active)
                <span class="ml-2 inline-flex rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600">Inactivo</span>
            @endif
        </td>
        <td class="px-3 py-3 text-gray-600">{{ $user->email }}</td>
        <td class="px-3 py-3">
            @if ($user->isAdmin())
                <span class="inline-flex items-center rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-semibold text-blue-700 border border-blue-200">
                    Administrador
                </span>
            @else
                <span class="inline-flex items-center rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-700">
                    Usuario
                </span>
            @endif
        </td>
        <td class="px-3 py-3 text-gray-600">
            {{ $user->participantTypesLabel() }}
        </td>
        <td class="px-3 py-3 text-gray-600">{{ $user->created_at?->format('d/m/Y H:i') }}</td>
    </tr>
@empty
    <tr>
        <td colspan="{{ $canSelect ? 7 : 6 }}" class="px-3 py-8 text-center text-gray-500">{{ $search === '' ? 'No hay usuarios registrados.' : 'No se encontraron usuarios.' }}</td>
    </tr>
@endforelse
