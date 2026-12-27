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

    /** Um pedido sem resposta deixa de se repetir ao fim destes dias. */
    private const GIVE_UP_DAYS = 2;

    /** Trilhos por volta do agendador. */
    private const RETRY_BATCH = 3;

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

        $this->mark($track, ['pois_requested_at' => $track->pois_requested_at ?? now()]);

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
            $this->mark($track, ['pois_searched_at' => now(), 'pois_requested_at' => null]);
        } finally {
            $lock->release();
        }
    }

    /**
     * Repete em segundo plano os pedidos a que o OpenStreetMap não respondeu.
     *
     * @return array{done: int, failed: int}
     */
    public function retry(): array
    {
        $stats = ['done' => 0, 'failed' => 0];
        $tracks = Track::query()
            ->where('pois_requested_at', '>', now()->subDays(self::GIVE_UP_DAYS))
            ->inRandomOrder()
            ->limit(self::RETRY_BATCH)
            ->get();

        foreach ($tracks as $track) {
            try {
                $this->search($track);
                $stats['done']++;
            } catch (RuntimeException) {
                $stats['failed']++;
            }
        }

        return $stats;
    }

    /**
     * Sem mexer em `updated_at`: o trilho não mudou.
     *
     * @param  array<string, mixed>  $values
     */
    private function mark(Track $track, array $values): void
    {
        $track->timestamps = false;
        $track->forceFill($values)->save();
    }
}
