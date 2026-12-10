<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Localidad;

#[Fillable([
    'locality_id',
    'league_id',
    'field_id',
    'name',
    'slug',
    'short_name',
    'logo_url',
    'contact_email',
    'contact_phone',
    'is_active',
])]
class Team extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * Relación con la localidad del equipo.
     */
    public function locality(): BelongsTo
    {
        return $this->belongsTo(Locality::class);
    }

    /**
     * Relación con la liga del equipo.
     */
    public function league(): BelongsTo
    {
        return $this->belongsTo(League::class);
    }

    public function scopeAvailableForMatch(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(fn (Builder $query) => $query->whereNull('league_id')->orWhereHas('league', fn (Builder $league) => $league->assignable()));
    }

    /**
     * Relación con la sede / cancha base del equipo.
     */
    public function field(): BelongsTo
    {
        return $this->belongsTo(Field::class);
    }

    public function players(): BelongsToMany
    {
        return $this->belongsToMany(Player::class, 'team_players')
            ->withPivot(['captain', 'jersey_number'])
            ->withTimestamps();
    }

    public function localGames(): HasMany
    {
        return $this->hasMany(Game::class, 'local_team_id');
    }

    public function visitorGames(): HasMany
    {
        return $this->hasMany(Game::class, 'visitor_team_id');
    }
}
