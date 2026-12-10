# Almacenamiento de imágenes y estado de usuarios

## Almacenamiento de imágenes

Al subir una imagen, Laravel valida el archivo, genera su nombre y lo guarda en `project/storage/app/public/img/`. Cada módulo usa su propia subcarpeta (`ligas`, `equipos`, `jugadores` o `usuarios`).

El método `store()` guarda el archivo en el disco `public` y devuelve la ruta relativa. [ImageUpload.php](../project/app/Support/ImageUpload.php)

```php
public static function store(UploadedFile $file, string $category): string
{
    $directory = 'img/'.$category;
    $path = $file->store($directory, 'public');

    if ($path === false) {
        throw UnableToWriteFile::atLocation($directory.'/'.$file->hashName());
    }

    return $path;
}
```

En Usuarios, el modelo asigna la ruta al campo `avatar`. Al guardar el usuario, la base recibe un valor como `img/usuarios/abc123.png`. El método `avatarUrl()` convierte esa ruta en una URL que el navegador puede cargar desde `/storage/img/usuarios/`. Los logos de liga siguen el mismo flujo con la carpeta `ligas` y el campo `logo_url`. [User.php](../project/app/Models/User.php) · [League.php](../project/app/Models/League.php)

```php
public function updateAvatar(UploadedFile $file): void
{
    $this->avatar = ImageUpload::store($file, 'usuarios');
}

public function avatarUrl(): ?string
{
    if (! $this->avatar) {
        return null;
    }

    return Storage::disk('public')->url($this->avatar);
}
```

Si se reemplaza o elimina un avatar, el controlador borra el archivo anterior después de que se guarda el cambio en la base. [UserController.php](../project/app/Http/Controllers/UserController.php)

```php
if ($avatarChanged && $previousAvatar) {
    Storage::disk('public')->delete($previousAvatar);
}
```

## Activación y desactivación de usuarios

La casilla **Usuario activo** controla el campo `users.is_active`. Para una cuenta editable, el formulario envía `1` cuando está marcada y `0` cuando se desmarca. El controlador valida el valor como booleano antes de guardarlo. [Formulario de usuarios](../project/resources/views/users/_form.blade.php) · [UserController.php](../project/app/Http/Controllers/UserController.php)

```php
// Regla de validación
'is_active' => ['required', 'boolean'],

// Campo asignado al modelo
'is_active' => $data['is_active'],
```

El inicio de sesión exige que la cuenta esté activa, además de comprobar el correo y la contraseña. Al reactivar la cuenta, el usuario puede volver a ingresar con sus credenciales. [LoginController.php](../project/app/Http/Controllers/LoginController.php)

```php
$credentials['is_active'] = true;

if (! Auth::attempt($credentials, $request->boolean('remember'))) {
    return back()
        ->withErrors(['email' => 'Credenciales incorrectas.'])
        ->onlyInput('email');
}
```

Para las sesiones abiertas, `EnsureAccountIsActive` se ejecuta en las rutas web. Si detecta una cuenta inactiva en su siguiente petición, cierra la sesión e invalida sus datos. [EnsureAccountIsActive.php](../project/app/Http/Middleware/EnsureAccountIsActive.php) · [bootstrap/app.php](../project/bootstrap/app.php)

```php
$user = $request->user();

if ($user !== null && ! $user->is_active) {
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    throw new AuthenticationException;
}
```

El rol de administrador solo se puede cambiar mientras la cuenta esté activa. El servidor también protege al administrador principal y conserva su estado activo. [UserController.php](../project/app/Http/Controllers/UserController.php)

```php
if ($isBootstrapAdmin) {
    $data['is_active'] = true;
}

if (! $data['is_active'] && $data['is_admin'] !== $currentAdmin) {
    throw ValidationException::withMessages([
        'is_admin' => 'Activa al usuario para cambiar su rol de administrador.',
    ]);
}
```
