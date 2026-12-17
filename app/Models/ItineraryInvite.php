<?php

namespace App\Models;

use App\Enums\MemberRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Link de convite para uma rota: quem o abre (com sessão) passa a convidado,
 * com o papel do link. Serve várias pessoas até o dono o apagar.
 *
 * @property int $id
 * @property int $itinerary_id
 * @property string $token
 * @property MemberRole $role
 * @property int|null $created_by_id
 * @property int $uses
 */
#[Fillable(['role', 'created_by_id'])]
class ItineraryInvite extends Model
{
    protected static function booted(): void
    {
        static::creating(function (ItineraryInvite $invite) {
            $invite->token ??= Str::random(40);
        });
    }

    public function getRouteKeyName(): string
    {
        return 'token';
    }

    protected function casts(): array
    {
        return ['role' => MemberRole::class, 'uses' => 'integer'];
    }

    /**
     * @return BelongsTo<Itinerary, $this>
     */
    public function itinerary(): BelongsTo
    {
        return $this->belongsTo(Itinerary::class);
    }
}
