<?php

namespace App\Tracks;

use App\Enums\ActivityType;
use App\Models\ItineraryTrack;
use App\Models\Track;
use App\Models\User;
use App\Support\Search;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Filtros de "Explorar trilhos", lidos do endereço. O que vier mal escrito é ignorado.
 */
final readonly class TrackFilters
{
    /** "Perto de": o trilho passa a menos disto do sítio. */
    public const NEAR_M = 10_000;

    /** Letras com acentos e as mesmas sem eles, para "geres" encontrar "Gerês". */
    private const ACCENTS = 'áàâãäéèêëíìîïóòôõöúùûüçñ';

    private const PLAIN = 'aaaaaeeeeiiiiooooouuuucn';

    /**
     * @param  array{0: float, 1: float}|null  $near  [lat, lon]
     */
    private function __construct(
        public ?string $text,
        public ?ActivityType $activity,
        public ?string $distance,
        public ?string $climb,
        public ?array $near,
        public ?string $place,
        public bool $mine,
        public bool $withoutCaminhos,
    ) {}

    /**
     * `?q=lima&activity=mtb&distance=10-25&climb=-300&near=41.76,-8.58&place=Ponte de Lima&mine=1&caminhos=0`
     * (`distance` em km, `climb` em metros; qualquer das pontas pode faltar).
     */
    public static function fromRequest(Request $request): self
    {
        $near = self::point($request->string('near')->toString());

        return new self(
            text: $request->string('q')->trim()->limit(100, '')->toString() ?: null,
            activity: $request->enum('activity', ActivityType::class),
            distance: self::range($request->string('distance')->toString()),
            climb: self::range($request->string('climb')->toString()),
            near: $near,
            place: $near ? ($request->string('place')->trim()->limit(100, '')->toString() ?: null) : null,
            mine: $request->user() !== null && $request->boolean('mine'),
            withoutCaminhos: ! $request->boolean('caminhos', true),
        );
    }

    /**
     * @param  Builder<Track>  $query
     * @return Builder<Track>
     */
    public function apply(Builder $query, ?User $user): Builder
    {
        if ($this->text !== null) {
            $query->whereRaw('translate(lower(tracks.name), ?, ?) LIKE translate(lower(?), ?, ?)', [
                self::ACCENTS, self::PLAIN, Search::contains($this->text), self::ACCENTS, self::PLAIN,
            ]);
        }

        if ($this->activity !== null) {
            $query->where('activity_type', $this->activity);
        }

        $this->between($query, 'distance_m', $this->distance, 1000);
        $this->between($query, 'elevation_gain_m', $this->climb, 1);

        if ($this->near !== null) {
            [$lat, $lon] = $this->near;
            // A caixa (com o índice) deixa poucas linhas para a distância exata, que é lenta.
            $latMargin = self::NEAR_M / 111_000;
            $lonMargin = $latMargin / max(0.1, cos(deg2rad($lat)));
            $query
                ->inBbox([$lon - $lonMargin, $lat - $latMargin, $lon + $lonMargin, $lat + $latMargin])
                ->whereRaw(
                    'ST_DWithin(ST_Force2D(geom)::geography, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?)',
                    [$lon, $lat, self::NEAR_M],
                );
        }

        if ($this->mine) {
            $query->where('user_id', $user->id ?? 0);
        }

        if ($this->withoutCaminhos) {
            $query->whereNotIn('tracks.id', ItineraryTrack::query()
                ->join('itineraries', 'itineraries.id', '=', 'itinerary_tracks.itinerary_id')
                ->whereNotNull('itineraries.caminho_id')
                ->select('itinerary_tracks.track_id'));
        }

        return $query;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'q' => $this->text,
            'activity' => $this->activity?->value,
            'distance' => $this->distance,
            'climb' => $this->climb,
            'near' => $this->near ? implode(',', $this->near) : null,
            'place' => $this->place,
            'mine' => $this->mine,
            'caminhos' => ! $this->withoutCaminhos,
        ];
    }

    /**
     * @param  Builder<Track>  $query
     */
    private function between(Builder $query, string $column, ?string $range, int $unit): void
    {
        if ($range === null) {
            return;
        }

        [$min, $max] = explode('-', $range);

        if ($min !== '') {
            $query->where($column, '>=', (int) $min * $unit);
        }

        if ($max !== '') {
            $query->where($column, '<', (int) $max * $unit);
        }
    }

    /** "10-25", "100-" ou "-300". */
    private static function range(string $value): ?string
    {
        return preg_match('/^(\d{1,5}-\d{0,5}|-\d{1,5})$/', $value) ? $value : null;
    }

    /**
     * @return array{0: float, 1: float}|null
     */
    private static function point(string $value): ?array
    {
        if (! preg_match('/^(-?\d{1,2}(?:\.\d+)?),(-?\d{1,3}(?:\.\d+)?)$/', $value, $m)) {
            return null;
        }

        [$lat, $lon] = [(float) $m[1], (float) $m[2]];

        return abs($lat) <= 85 && abs($lon) <= 180 ? [$lat, $lon] : null;
    }
}
