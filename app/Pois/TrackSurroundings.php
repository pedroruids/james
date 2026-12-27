<?php

namespace App\Pois;

use App\Models\Track;
use App\Osm\OsmPoiSource;
use App\Support\Memory;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Vai buscar ao OpenStreetMap os sítios à volta de um trilho, a pedido de quem
 * o está a ver. Ficam como POIs para todos, por isso só se repete de vez em quando.
 */
class TrackSurroundings
{
    /** Um trilho maior do que isto (m) é um pedido grande demais para se ficar à espera. */
    public const MAX_TRACK_M = 160_000;

    private const FRESH_DAYS = 90;

    public function __construct(
        private readonly OsmPoiSource $source,
        private readonly OsmPoiImporter $importer,
    ) {}

    public function canSearch(Track $track): bool
    {
        return $track->distance_m <= self::MAX_TRACK_M;
    }

    public function isFresh(Track $track): bool
    {
        return $track->pois_searched_at?->isAfter(now()->subDays(self::FRESH_DAYS)) ?? false;
    }

    /**
     * @throws RuntimeException se o OpenStreetMap não responder
     */
    public function search(Track $track): void
    {
        if (! $this->canSearch($track)) {
            throw new RuntimeException('Trilho demasiado comprido.');
        }

        // Dois pedidos ao mesmo tempo criavam os mesmos POIs duas vezes.
        $lock = Cache::lock('pois-osm', 120);
        if (! $lock->get()) {
            throw new RuntimeException('Já está uma pesquisa a decorrer.');
        }

        try {
            Memory::forLargeTracks();
            $this->importer->import(
                $this->source->around($track, NearbyPlaces::CORRIDOR_M),
                $track,
                NearbyPlaces::CORRIDOR_M,
                withElevation: false,
            );
            $track->timestamps = false;
            $track->forceFill(['pois_searched_at' => now()])->save();
        } finally {
            $lock->release();
        }
    }
}
