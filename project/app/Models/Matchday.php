<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'elimination_id',
    'name',
    'date',
    'order',
    'status',
])]
class Matchday extends Model
{
    use HasFactory;

    public const STATUSES = [
        'scheduled' => 'Programada',
        'in_progress' => 'En curso',
        'finished' => 'Finalizada',
        'cancelled' => 'Cancelada',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'order' => 'integer',
        ];
    }

    public function elimination(): BelongsTo
    {
        return $this->belongsTo(Elimination::class);
    }

    public function games(): HasMany
    {
        return $this->hasMany(Game::class, 'matchday_id');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }
}
