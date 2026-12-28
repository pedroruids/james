<?php

namespace App\Itineraries;

use App\Models\Itinerary;
use App\Models\ItineraryTrack;
use App\Models\Track;
use App\Models\User;
use App\Tracks\Editor\TrackComposer;
use App\Tracks\Editor\TrackSlicer;
use App\Tracks\TrackParseException;
use Illuminate\Support\Facades\DB;

/**
 * Unir duas etapas seguidas numa só, ou dividir uma etapa em duas.
 * Os trilhos novos são feitos com o TrackComposer a partir dos trilhos das
 * etapas, por isso o crédito a quem os fez fica em `track_segments`.
 * Os trilhos antigos não são apagados (podem estar noutras rotas).
 */
class LegReshaper
{
    public function __construct(
        private readonly TrackSlicer $slicer,
        private readonly TrackComposer $composer,
        private readonly StopPlacer $placer,
    ) {}

    /**
     * A etapa que vem logo a seguir a esta (as variantes no meio não contam).
     */
    public function nextStage(Itinerary $itinerary, ItineraryTrack $leg): ?ItineraryTrack
    {
        return $itinerary->legs()
            ->where('kind', ItineraryTrack::KIND_STAGE)
            ->where('position', '>', $leg->position)
            ->first();
    }

    /**
     * Junta a etapa com a seguinte. Fica a etapa de cima, com o trilho novo;
     * as notas do feed e as variantes da de baixo passam para ela.
     *
     * @throws TrackParseException
     */
    public function merge(User $user, Itinerary $itinerary, ItineraryTrack $leg): ItineraryTrack
    {
        if ($leg->kind !== ItineraryTrack::KIND_STAGE) {
            throw new TrackParseException('Só se juntam etapas.');
        }

        $next = $this->nextStage($itinerary, $leg)
            ?? throw new TrackParseException('Esta é a última etapa: não há nenhuma a seguir para juntar.');

        $first = $this->track($leg);
        $second = $this->track($next);
        $name = self::mergedName($this->legName($leg, $first), $this->legName($next, $second));

        $track = $this->composer->composeSlices($user, [
            $this->slicer->sliceFractions($first, 0.0, 1.0),
            $this->slicer->sliceFractions($second, 0.0, 1.0),
        ], $this->attributes($itinerary, $name));

        return DB::transaction(function () use ($itinerary, $leg, $next, $track, $name) {
            $next->entries()->update(['itinerary_track_id' => $leg->id]);
            $next->stops()->update(['itinerary_track_id' => $leg->id]);
            $next->alternatives()->update(['alternative_to_id' => $leg->id]);
            $next->delete();

            $leg->forceFill(['track_id' => $track->id, 'name' => $name])->save();
            $itinerary->renumber();

            return $leg->refresh();
        });
    }

    /**
     * Divide a etapa no ponto da linha mais perto de [lon, lat]. A primeira
     * parte fica no lugar da etapa (com o feed e as variantes), a segunda
     * entra logo a seguir.
     *
     * @param  array{0: float, 1: float}  $point  [lon, lat]
     * @return array{0: ItineraryTrack, 1: ItineraryTrack}
     *
     * @throws TrackParseException
     */
    public function split(User $user, Itinerary $itinerary, ItineraryTrack $leg, array $point): array
    {
        $source = $this->track($leg);
        $at = $this->slicer->locate($source, $point);

        if ($at < 1e-6 || $at > 1 - 1e-6) {
            throw new TrackParseException('Marca um ponto mais longe das pontas do trilho para o dividir.');
        }

        $before = $this->slicer->sliceFractions($source, 0.0, $at);
        $after = $this->slicer->sliceFractions($source, $at, 1.0);

        if (min($before->distanceM, $after->distanceM) < 50.0) {
            throw new TrackParseException('Marca um ponto mais longe das pontas do trilho para o dividir.');
        }

        [$fromName, $toName] = self::splitNames($this->legName($leg, $source), $before->distanceM / 1000);
        $kind = $leg->kind;

        $firstTrack = $this->composer->composeSlices($user, [$before], $this->attributes($itinerary, $fromName));
        $secondTrack = $this->composer->composeSlices($user, [$after], $this->attributes($itinerary, $toName));

        return DB::transaction(function () use ($itinerary, $leg, $kind, $firstTrack, $secondTrack, $fromName, $toName) {
            // Abre espaço logo a seguir; o renumber volta a pôr as posições seguidas.
            $itinerary->legs()->where('position', '>', $leg->position)->increment('position');

            $leg->forceFill(['track_id' => $firstTrack->id, 'name' => $fromName])->save();

            $second = $itinerary->legs()->create([
                'track_id' => $secondTrack->id,
                'kind' => $kind,
                'name' => $toName,
                'position' => $leg->position + 1,
                'alternative_to_id' => $leg->alternative_to_id,
            ]);

            $itinerary->renumber();
            $this->placer->place($itinerary);

            return [$leg->refresh(), $second->refresh()];
        });
    }

    /**
     * "Porto → Vilarinho" + "Vilarinho → Barcelos" = "Porto → Barcelos".
     */
    public static function mergedName(string $first, string $second): string
    {
        $a = self::ends($first);
        $b = self::ends($second);

        if ($a !== null && $b !== null) {
            return "{$a[0]} → {$b[1]}";
        }

        return "{$first} + {$second}";
    }

    /**
     * Nomes das duas partes, com o km do corte: "Porto → Barcelos" a 12,3 km
     * dá "Porto → km 12,3" e "km 12,3 → Barcelos". O dono muda-os depois.
     *
     * @return array{0: string, 1: string}
     */
    public static function splitNames(string $name, float $km): array
    {
        $mark = 'km '.number_format($km, 1, ',', '');
        $ends = self::ends($name);

        if ($ends !== null) {
            return ["{$ends[0]} → {$mark}", "{$mark} → {$ends[1]}"];
        }

        return ["{$name} (até ao {$mark})", "{$name} (desde o {$mark})"];
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    public static function ends(string $name): ?array
    {
        $parts = preg_split('/\s*(?:→|->)\s*/u', $name);

        if ($parts === false || count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return null;
        }

        return [trim($parts[0]), trim($parts[1])];
    }

    private function track(ItineraryTrack $leg): Track
    {
        return Track::query()->findOrFail($leg->track_id);
    }

    private function legName(ItineraryTrack $leg, Track $track): string
    {
        return $leg->name ?? $track->name;
    }

    /**
     * @return array{name: string, activity_type: string, visibility: string}
     */
    private function attributes(Itinerary $itinerary, string $name): array
    {
        return [
            'name' => "{$itinerary->name} · {$name}",
            'activity_type' => $itinerary->activity_type->value,
            'visibility' => $itinerary->visibility->forTracks()->value,
        ];
    }
}
