<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'resource',
    'can_read',
    'can_write',
    'can_create',
    'can_delete',
])]
class Permission extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    public const ACTIONS = [
        'read' => 'Lectura',
        'write' => 'Escritura',
        'create' => 'Creación',
        'delete' => 'Eliminación',
    ];

    public const RESOURCES = [
        'users' => 'Usuarios',
        'leagues' => 'Ligas',
        'teams' => 'Equipos',
        'players' => 'Jugadores',
        'matches' => 'Partidos',
        'referee_cards' => 'Cédulas arbitrales',
        'tournaments' => 'Torneos',
        'eliminations' => 'Eliminatorias',
        'matchdays' => 'Jornadas',
        'fields' => 'Canchas',
        'statistics' => 'Estadísticas',
        'news' => 'Noticias',
        'roles' => 'Roles y Permisos',
    ];

    public const RESOURCE_TABLES = [
        'users' => 'users',
        'leagues' => 'leagues',
        'teams' => 'teams',
        'players' => 'players',
        'matches' => 'matches',
        'referee_cards' => 'referee_cards',
        'tournaments' => 'tournaments',
        'eliminations' => 'eliminations',
        'matchdays' => 'matchdays',
        'fields' => 'fields',
        'statistics' => 'statistics',
        'news' => 'news_articles',
        'roles' => 'roles',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'can_read' => 'boolean',
            'can_write' => 'boolean',
            'can_create' => 'boolean',
            'can_delete' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_permissions', 'permission_id', 'role_id');
    }
}
