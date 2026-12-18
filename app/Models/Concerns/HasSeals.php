<?php

namespace App\Models\Concerns;

use App\Models\Seal;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Para modelos que se podem carimbar (entradas do feed, comentários, rotas e trilhos).
 *
 * Com `withSeals($user)` ficam `seals_count` e `sealed` (se `$user` carimbou);
 * `sealSummary()` dá o formato que vai para as páginas.
 */
trait HasSeals
{
    public static function bootHasSeals(): void
    {
        static::deleted(fn (self $model) => $model->seals()->delete());
    }

    /**
     * @return MorphMany<Seal, $this>
     */
    public function seals(): MorphMany
    {
        return $this->morphMany(Seal::class, 'sealable');
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeWithSeals(Builder $query, ?User $user): void
    {
        $query->withCount('seals');

        if ($user) {
            $query->withExists(['seals as sealed' => fn ($q) => $q->where('user_id', $user->id)]);
        }
    }

    /**
     * Carimba ou tira o carimbo de `$user`. Devolve o carimbo novo, ou null se foi tirado.
     */
    public function toggleSeal(User $user): ?Seal
    {
        $existing = $this->seals()->where('user_id', $user->id)->first();

        if ($existing) {
            $existing->delete();

            return null;
        }

        $seal = new Seal;
        $seal->user_id = $user->id;
        $this->seals()->save($seal);

        return $seal;
    }

    /**
     * Número de carimbos, se `$viewer` carimbou e os nomes dos últimos a carimbar.
     *
     * Usa `seals_count`/`sealed` de `withSeals()` quando já vêm na consulta.
     *
     * @return array{count: int, mine: bool, recent: list<string>}
     */
    public function sealSummary(?User $viewer, bool $withNames = false): array
    {
        $count = $this->getAttribute('seals_count');
        $mine = $this->getAttribute('sealed');

        return [
            'count' => $count !== null ? (int) $count : $this->seals()->count(),
            'mine' => $mine !== null
                ? (bool) $mine
                : ($viewer !== null && $this->seals()->where('user_id', $viewer->id)->exists()),
            'recent' => $withNames
                ? array_values($this->seals()->with('user:id,name')->latest()->latest('id')->limit(5)->get()
                    ->map(fn (Seal $s) => $s->user->name)->all())
                : [],
        ];
    }
}
