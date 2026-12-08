<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'league_id',
    'name',
    'season',
    'start_date',
    'end_date',
    'format',
    'teams_count',
    'groups_count',
    'qualifiers_per_group',
    'rounds_count',
    'has_return_leg',
    'status',
])]
class Tournament extends Model
{
    use HasFactory;

    public const STATUSES = [
        'active' => 'Activo',
        'finished' => 'Finalizado',
        'cancelled' => 'Cancelado',
        'draft' => 'Borrador',
    ];

    public const FORMATS = [
        'league' => 'Liga',
        'knockout' => 'Relámpago',
        'cup' => 'Copa',
        'group_stage' => 'Fase de grupos',
        'quadrangular' => 'Cuadrangular',
    ];

    /**
     * Tipos anteriores que solo se usan para mostrar registros históricos.
     *
     * @var array<string, string>
     */
    private const LEGACY_FORMAT_LABELS = [
        'mixed' => 'Fase de grupos',
        'triangular' => 'Triangular',
        'hexagonal' => 'Hexagonal',
        'friendly' => 'Amistoso',
        'other' => 'Otro',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'teams_count' => 'integer',
            'groups_count' => 'integer',
            'qualifiers_per_group' => 'integer',
            'rounds_count' => 'integer',
            'has_return_leg' => 'boolean',
        ];
    }

    public function league(): BelongsTo
    {
        return $this->belongsTo(League::class);
    }

    public function games(): HasMany
    {
        return $this->hasMany(Game::class);
    }

    public function eliminations(): HasMany
    {
        return $this->hasMany(Elimination::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function formatLabel(): string
    {
        return self::FORMATS[$this->format]
            ?? self::LEGACY_FORMAT_LABELS[$this->format]
            ?? ucfirst((string) $this->format);
    }
}
