<?php

namespace App\Models;

use Database\Factories\NewsArticleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

#[Fillable(['title', 'body', 'league_id', 'tournament_id', 'team_id', 'published_at', 'cover_path'])]
class NewsArticle extends Model
{
    /** @use HasFactory<NewsArticleFactory> */
    use HasFactory;

    public const MAX_COVER_MB = 25;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('published_at', '<=', now());
    }

    public function league(): BelongsTo
    {
        return $this->belongsTo(League::class);
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function sourceName(): ?string
    {
        return $this->tournament?->name ?? $this->league?->name ?? $this->team?->name;
    }

    public function mainImageUrl(): ?string
    {
        return $this->cover_path ? Storage::disk('public')->url($this->cover_path) : null;
    }

    public function coverUrl(): ?string
    {
        if ($this->cover_path) {
            return $this->mainImageUrl();
        }

        $teamLogo = $this->team?->logo_url;

        if ($teamLogo) {
            return Str::startsWith($teamLogo, ['https://', 'http://'])
                ? $teamLogo
                : Storage::disk('public')->url(Str::replaceStart('/storage/', '', Str::replaceStart('public/', '', $teamLogo)));
        }

        return $this->league?->logoUrl() ?? $this->tournament?->league?->logoUrl();
    }
}
