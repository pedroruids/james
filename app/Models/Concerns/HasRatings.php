<?php

namespace App\Models\Concerns;

use App\Models\Rating;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Para modelos que se podem avaliar (POIs e rotas).
 */
trait HasRatings
{
    /**
     * @return MorphMany<Rating, $this>
     */
    public function ratings(): MorphMany
    {
        return $this->morphMany(Rating::class, 'rateable')->latest();
    }

    /**
     * Média, número de avaliações, a minha avaliação e as últimas com comentário.
     *
     * @return array{average: float|null, count: int, mine: array{stars: int, comment: string|null}|null, recent: list<array{id: int, stars: int, comment: string|null, user: string, created_at: string|null}>}
     */
    public function ratingSummary(?User $viewer): array
    {
        $count = $this->ratings()->count();
        $average = $count ? round((float) $this->ratings()->avg('stars'), 1) : null;
        $mine = $viewer ? $this->ratings()->where('user_id', $viewer->id)->first() : null;

        $recent = $this->ratings()->with('user:id,name')->limit(20)->get()
            ->map(fn (Rating $r) => [
                'id' => $r->id,
                'stars' => $r->stars,
                'comment' => $r->comment,
                'user' => $r->user->name,
                'created_at' => $r->created_at?->toIso8601String(),
            ])->values()->all();

        return [
            'average' => $average,
            'count' => $count,
            'mine' => $mine ? ['stars' => $mine->stars, 'comment' => $mine->comment] : null,
            'recent' => array_values($recent),
        ];
    }
}
