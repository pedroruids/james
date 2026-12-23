<?php

namespace App\Itineraries;

use App\Models\Itinerary;
use App\Models\ItineraryTrack;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * "Fazer este Caminho": cria uma rota do utilizador a partir de um plano
 * oficial, desde a etapa escolhida. As etapas apontam para os mesmos trilhos;
 * só quando o utilizador as une ou divide é que passa a haver trilhos seus.
 */
class PlanCopier
{
    public function copy(User $user, Itinerary $plan, string $name, int $fromDay = 1, ?Carbon $startsOn = null): Itinerary
    {
        return DB::transaction(function () use ($user, $plan, $name, $fromDay, $startsOn) {
            $copy = new Itinerary([
                'name' => $name,
                'description' => "A partir das etapas do {$plan->name}. Traçado © contribuidores do OpenStreetMap (ODbL).",
                'activity_type' => $plan->activity_type,
                'visibility' => 'private',
                'starts_on' => $startsOn,
            ]);
            $copy->forceFill(['user_id' => $user->id, 'source_itinerary_id' => $plan->id])->save();

            $legs = $plan->legs()->get();
            $position = 0;
            /** @var array<int, int> $ids etapa do plano => etapa da cópia */
            $ids = [];

            foreach ($legs->where('kind', ItineraryTrack::KIND_STAGE)->where('day', '>=', $fromDay) as $leg) {
                $ids[$leg->id] = $this->leg($copy, $leg, ++$position, null)->id;
            }

            // Só as variantes das etapas que ficaram.
            foreach ($legs->where('kind', ItineraryTrack::KIND_OPTIONAL) as $leg) {
                if (isset($ids[$leg->alternative_to_id])) {
                    $this->leg($copy, $leg, ++$position, $ids[$leg->alternative_to_id]);
                }
            }

            $copy->renumber();

            return $copy->refresh();
        });
    }

    private function leg(Itinerary $copy, ItineraryTrack $leg, int $position, ?int $alternativeTo): ItineraryTrack
    {
        return $copy->legs()->create([
            'track_id' => $leg->track_id,
            'kind' => $leg->kind,
            'name' => $leg->name,
            'position' => $position,
            'alternative_to_id' => $alternativeTo,
        ]);
    }
}
