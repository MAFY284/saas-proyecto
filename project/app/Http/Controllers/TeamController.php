<?php

namespace App\Http\Controllers;

use App\Models\League;
use App\Models\Team;
use App\Rules\ValidMexicanPhone;
use App\Support\ImageUpload;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class TeamController extends Controller
{
    /**
     * Muestra el listado de equipos con soporte para búsqueda y filtrado de estado.
     */
    public function index(Request $request)
    {
        $search = $request->input('q');
        $status = $request->input('status');

        $query = Team::with(['locality', 'league', 'field'])->latest();

        // Aplicar filtro de búsqueda si existe
        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('short_name', 'like', "%{$search}%")
                  ->orWhereHas('locality', function ($subQuery) use ($search) {
                      $subQuery->where('name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('league', function ($subQuery) use ($search) {
                      $subQuery->where('name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('field', function ($subQuery) use ($search) {
                      $subQuery->where('name', 'like', "%{$search}%");
                  });
            });
        }

        // Aplicar filtro de estado si se seleccionó Activo (1) o Inactivo (0)
        if ($status !== null && $status !== '') {
            $query->where('is_active', $status);
        }

        $teams = $query->paginate(10)->withQueryString();

        return view('teams.index', compact('teams', 'search', 'status'));
    }

    /**
     * Muestra el formulario para crear un nuevo equipo.
     */
    public function create()
    {
        $localities = DB::table('localities')->orderBy('name', 'asc')->get();
        $leagues = League::query()->assignable()->orderBy('name')->get();
        $fields = DB::table('fields')->orderBy('name', 'asc')->get();

        return view('teams.create', compact('localities', 'leagues', 'fields'));
    }

    /**
     * Guarda un equipo recién creado en la base de datos.
     */
    public function store(Request $request)
    {
        $request->validate([
            'name'          => 'required|string|max:255|unique:teams,name',
            'locality_id'   => 'required|exists:localities,id',
            'league_id'     => ['nullable', 'integer', Rule::exists('leagues', 'id')->where('is_active', true)],
            'field_id'      => 'nullable|exists:fields,id',
            'short_name'    => 'nullable|string|max:50',
            'contact_email' => 'nullable|email|max:255',
            'contact_phone' => ['nullable', 'string', 'max:20', new ValidMexicanPhone()],
            'is_active'     => 'required|in:0,1',
            'logo_url'      => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        ], [
            'name.required'         => 'El nombre del equipo es obligatorio.',
            'name.unique'           => 'Ya existe un equipo registrado con este nombre.',
            'locality_id.required'  => 'Debes seleccionar una localidad.',
            'locality_id.exists'    => 'La localidad seleccionada no es válida.',
            'league_id.exists'      => 'La liga seleccionada no es válida o está inactiva.',
            'field_id.exists'       => 'La sede o cancha seleccionada no es válida.',
            'contact_email.email'   => 'El formato del correo electrónico no es válido.',
            'logo_url.image'        => 'El archivo seleccionado debe ser una imagen.',
            'logo_url.mimes'        => 'El logo debe ser un archivo de tipo: jpeg, png, jpg, gif.',
            'logo_url.max'          => 'La imagen no debe pesar más de 2MB.',
        ]);

        $logoPath = null;
        if ($request->hasFile('logo_url')) {
            $logoPath = ImageUpload::store($request->file('logo_url'), 'equipos');
        }

        Team::create([
            'name'          => $request->name,
            'slug'          => Str::slug($request->name),
            'locality_id'   => $request->locality_id,
            'league_id'     => $request->league_id ?: null,
            'field_id'      => $request->field_id ?: null,
            'short_name'    => $request->short_name,
            'contact_email' => $request->contact_email,
            'contact_phone' => $request->contact_phone,
            'logo_url'      => $logoPath,
            'is_active'     => (int) $request->is_active,
        ]);

        return redirect()->route('teams.index')->with('success', 'Equipo creado correctamente.');
    }

    /**
     * Muestra el formulario para editar un equipo existente.
     */
    public function edit(Team $team)
    {
        $localities = DB::table('localities')->orderBy('name', 'asc')->get();
        $leagues = League::query()->assignable($team->league_id)->orderBy('name')->get();
        $fields = DB::table('fields')->orderBy('name', 'asc')->get();

        return view('teams.edit', compact('team', 'localities', 'leagues', 'fields'));
    }

    /**
     * Actualiza el equipo en la base de datos.
     */
    public function update(Request $request, Team $team)
    {
        $request->validate([
            'is_active' => 'required|in:0,1',
        ]);

        // Si el equipo estaba activo, no se permite modificar sus datos
        if ((int) $team->is_active === 1) {
            if ((int) $request->is_active === 1) {
                return redirect()->route('teams.edit', $team)
                    ->with('error', 'No se pueden modificar los datos de un equipo activo. Desactívalo primero.');
            }

            // Si el usuario presionó "Desactivar" y guardó, solo cambiamos el estado a inactivo
            $team->update(['is_active' => 0]);

            return redirect()->route('teams.edit', $team)
                ->with('success', 'Equipo desactivado. Ahora puedes modificar sus datos.');
        }

        $request->validate([
            'name'          => 'required|string|max:255|unique:teams,name,' . $team->id,
            'locality_id'   => 'required|exists:localities,id',
            'league_id'     => [
                'nullable',
                'integer',
                Rule::exists('leagues', 'id')->where(
                    fn ($query) => $query->whereIn('id', League::query()->assignable($team->league_id)->select('id'))
                ),
            ],
            'field_id'      => 'nullable|exists:fields,id',
            'short_name'    => 'nullable|string|max:50',
            'contact_email' => 'nullable|email|max:255',
            'contact_phone' => ['nullable', 'string', 'max:20', new ValidMexicanPhone()],
            'is_active'     => 'required|in:0,1',
            'logo_url'      => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        ], [
            'name.required'         => 'El nombre del equipo es obligatorio.',
            'name.unique'           => 'Ya existe un equipo registrado con este nombre.',
            'locality_id.required'  => 'Debes seleccionar una localidad.',
            'locality_id.exists'    => 'La localidad seleccionada no es válida.',
            'league_id.exists'      => 'La liga seleccionada no es válida o está inactiva.',
            'field_id.exists'       => 'La sede o cancha seleccionada no es válida.',
            'contact_email.email'   => 'El formato del correo electrónico no es válido.',
            'logo_url.image'        => 'El archivo seleccionado debe ser una imagen.',
            'logo_url.mimes'        => 'El logo debe ser un archivo de tipo: jpeg, png, jpg, gif.',
            'logo_url.max'          => 'La imagen no debe pesar más de 2MB.',
        ]);

        $logoPath = $team->logo_url;
        if ($request->hasFile('logo_url')) {
            $logoPath = ImageUpload::store($request->file('logo_url'), 'equipos');
            if ($team->logo_url && Storage::disk('public')->exists($team->logo_url)) {
                Storage::disk('public')->delete($team->logo_url);
            }
        }

        $team->update([
            'name'          => $request->name,
            'slug'          => Str::slug($request->name),
            'locality_id'   => $request->locality_id,
            'league_id'     => $request->league_id ?: null,
            'field_id'      => $request->field_id ?: null,
            'short_name'    => $request->short_name,
            'contact_email' => $request->contact_email,
            'contact_phone' => $request->contact_phone,
            'logo_url'      => $logoPath,
            'is_active'     => (int) $request->is_active,
        ]);

        return redirect()->route('teams.index')->with('success', 'Equipo actualizado correctamente.');
    }

    /**
     * Elimina uno o varios equipos seleccionados.
     */
    public function destroy(Request $request)
    {
        $ids = $request->input('ids', []);

        if (empty($ids)) {
            return redirect()->route('teams.index')
                ->with('error', 'Por favor selecciona al menos un equipo para eliminar.');
        }

        $teams = Team::whereIn('id', $ids)->get();

        foreach ($teams as $team) {
            // Eliminar la imagen asociada si existe
            if ($team->logo_url && Storage::disk('public')->exists($team->logo_url)) {
                Storage::disk('public')->delete($team->logo_url);
            }
            $team->delete();
        }

        return redirect()->route('teams.index')
            ->with('success', 'Equipos eliminados correctamente.');
    }
}
