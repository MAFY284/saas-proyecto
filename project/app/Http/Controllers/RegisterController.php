<?php

namespace App\Http\Controllers;

use App\Models\Language;
use App\Models\Role;
use App\Models\User;
use App\Support\EmailValidation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class RegisterController extends Controller
{
    public function create()
    {
        return view('register');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:50'],
            'email' => [
                ...EmailValidation::rules(),
                function (string $attribute, string $value, \Closure $fail): void {
                    if (strcasecmp($value, User::BOOTSTRAP_ADMIN_EMAIL) === 0) {
                        $fail('El email está reservado.');
                    }
                },
            ],
            'password' => ['required', 'confirmed', 'min:8'],
        ], array_merge(EmailValidation::messages(), [
            'name.min' => 'El nombre debe tener al menos 2 caracteres.',
            'name.max' => 'El nombre no puede superar 50 caracteres.',
        ]));

        $parts = preg_split('/\s+/', trim($data['name']), 2) ?: [];
        $data['first_name'] = ($parts[0] ?? '') !== '' ? $parts[0] : $data['name'];
        $data['last_name'] = ($parts[1] ?? '') !== '' ? $parts[1] : $data['first_name'];

        $language = Language::query()->firstOrCreate(
            ['iso_code' => 'es'],
            ['name' => 'Español', 'native_name' => 'Español'],
        );

        $data['language_id'] = $language->id;
        $data['is_active'] = true;

        $user = DB::transaction(function () use ($data): User {
            $user = User::create($data);
            $defaultRoleId = Role::query()->defaultForRegistration()->sharedLock()->value('id');

            if ($defaultRoleId !== null) {
                $user->roles()->attach($defaultRoleId);
            }

            return $user;
        }, 3);

        Auth::login($user);

        return redirect()->route('home');
    }
}
