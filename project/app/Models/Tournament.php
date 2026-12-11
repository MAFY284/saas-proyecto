<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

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
        'COPA_ORO_OFICIAL' => 'Copa Oro',
        'COPA_PERSONALIZADA' => 'Copa Oro',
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
        'COPA_ORO_OFICIAL' => 'Copa de Oro Oficial',
        'COPA_PERSONALIZADA' => 'Copa de Oro Personalizada',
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

    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'tournament_teams')
            ->withPivot(['group_name', 'points'])
            ->withTimestamps();
    }

    public function fields(): BelongsToMany
    {
        return $this->belongsToMany(Field::class, 'tournament_fields')
            ->withTimestamps();
    }

    public function games(): HasMany
    {
        return $this->hasMany(Game::class);
    }

    public function quadrangularSchedule(): HasOne
    {
        return $this->hasOne(QuadrangularSchedule::class);
    }

    public function quadrangularFinal(): HasOne
    {
        return $this->hasOne(Game::class)
            ->whereIn('matches.matchday_id', function ($query) {
                $query->select('matchdays.id')
                    ->from('matchdays')
                    ->join('eliminations', 'eliminations.id', '=', 'matchdays.elimination_id')
                    ->where('eliminations.name', 'Final')
                    ->where('matchdays.name', 'Jornada de la final')
                    ->whereColumn('eliminations.tournament_id', 'matches.tournament_id');
            });
    }

    public function isQuadrangular(): bool
    {
        return in_array(strtolower((string) $this->format), ['quadrangular', 'cuadrangular'], true);
    }

    public function isGoldCup(): bool
    {
        return in_array(strtoupper((string) $this->format), ['COPA_ORO_OFICIAL', 'COPA_PERSONALIZADA'], true);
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