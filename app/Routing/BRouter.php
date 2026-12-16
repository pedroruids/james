<?php

namespace App\Routing;

use App\Enums\ActivityType;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Cliente do BRouter (self-hosted): liga dois pontos seguindo os caminhos
 * do OpenStreetMap, com o perfil adequado à atividade.
 */
class BRouter
{
    /** Perfis do BRouter que deixamos usar. */
    public const PROFILES = ['hiking-mountain', 'trekking', 'mtb', 'fastbike', 'shortest'];

    public function __construct(
        private readonly ?string $url,
        private readonly int $timeout = 20,
    ) {}

    public function available(): bool
    {
        return $this->url !== null && $this->url !== '';
    }

    /**
     * Perfil por omissão para cada atividade.
     */
    public static function profileFor(ActivityType|string|null $activity): string
    {
        $value = $activity instanceof ActivityType ? $activity->value : $activity;

        return match ($value) {
            'hiking', 'walking', 'pilgrimage', 'trail_running', 'running' => 'hiking-mountain',
            'mtb' => 'mtb',
            'road' => 'fastbike',
            default => 'trekking',
        };
    }

    /**
     * Caminho entre dois ou mais pontos [lon, lat].
     *
     * @param  list<array{0: float, 1: float}>  $waypoints
     * @return list<array{0: float, 1: float, 2?: float}> [lon, lat, altitude?]
     *
     * @throws RoutingException
     */
    public function route(array $waypoints, string $profile = 'trekking'): array
    {
        if (! $this->available()) {
            throw new RoutingException('O encaixe nos caminhos não está configurado.');
        }
        if (count($waypoints) < 2) {
            throw new RoutingException('São precisos pelo menos dois pontos.');
        }
        if (! in_array($profile, self::PROFILES, true)) {
            throw new RoutingException('Perfil de encaixe desconhecido.');
        }

        $lonlats = implode('|', array_map(
            fn (array $p) => round($p[0], 6).','.round($p[1], 6),
            $waypoints,
        ));

        try {
            $response = Http::timeout($this->timeout)->get(rtrim((string) $this->url, '/').'/brouter', [
                'lonlats' => $lonlats,
                'profile' => $profile,
                'alternativeidx' => 0,
                'format' => 'geojson',
            ]);
        } catch (ConnectionException) {
            throw new RoutingException('O serviço de encaixe não respondeu.');
        }

        if (! $response->successful()) {
            // O BRouter devolve o erro em texto, por exemplo "from-position not mapped".
            throw new RoutingException(str_contains($response->body(), 'not mapped')
                ? 'Não há caminhos conhecidos perto desse ponto.'
                : 'Não foi possível encontrar um caminho entre esses pontos.');
        }

        $coordinates = $response->json('features.0.geometry.coordinates');

        if (! is_array($coordinates) || count($coordinates) < 2) {
            throw new RoutingException('Não foi possível encontrar um caminho entre esses pontos.');
        }

        $line = [];
        foreach ($coordinates as $c) {
            if (! is_array($c) || ! isset($c[0], $c[1]) || ! is_numeric($c[0]) || ! is_numeric($c[1])) {
                continue;
            }
            $point = [round((float) $c[0], 7), round((float) $c[1], 7)];
            if (isset($c[2]) && is_numeric($c[2])) {
                $point[] = round((float) $c[2], 1);
            }
            $line[] = $point;
        }

        return $line;
    }
}
