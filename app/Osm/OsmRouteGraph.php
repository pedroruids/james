<?php

namespace App\Osm;

use SplMinHeap;

/**
 * Rede de vias de uma ou mais relações do OpenStreetMap. Serve para tirar o
 * traçado entre localidades, pelo caminho mais curto, sem depender da ordem
 * das vias nem dos ramos que as relações costumam ter.
 *
 * @phpstan-type Position array{0: float, 1: float}
 */
class OsmRouteGraph
{
    /** Pontas soltas mais perto do que isto (m) ligam-se em linha reta. */
    public const JOIN_M = 400.0;

    /** Duas pontas soltas quase encostadas (m) são o mesmo caminho, com uma falha. */
    public const GAP_M = 100.0;

    /** @var array<string, Position> */
    private array $nodes = [];

    /** @var array<string, array<string, float>> metros até cada vizinho */
    private array $edges = [];

    /**
     * @param  list<OsmRoute>  $routes
     */
    public function __construct(array $routes)
    {
        foreach ($routes as $route) {
            foreach ($route->ways as $way) {
                $previous = null;
                foreach ($way as $position) {
                    // Vias que se tocam partilham o nó, logo as coordenadas.
                    $key = sprintf('%.7F,%.7F', $position[0], $position[1]);
                    $this->nodes[$key] = $position;
                    if ($previous !== null && $previous !== $key) {
                        $this->connect($previous, $key);
                    }
                    $previous = $key;
                }
            }
        }

        $this->join();
        $this->closeGaps();
    }

    /**
     * Traçado que passa por todas as posições, por ordem.
     *
     * @param  list<Position>  $positions
     * @return list<Position>|null null quando não há ligação
     */
    public function line(array $positions): ?array
    {
        $line = [];
        $from = null;

        foreach ($positions as $position) {
            $to = $this->nearest($position);
            if ($to === null) {
                return null;
            }

            if ($from !== null) {
                $path = $this->path($from, $to);
                if ($path === null) {
                    return null;
                }
                foreach (array_slice($path, $line === [] ? 0 : 1) as $key) {
                    $line[] = $this->nodes[$key];
                }
            }
            $from = $to;
        }

        return $line;
    }

    /**
     * @param  Position  $position
     */
    private function nearest(array $position): ?string
    {
        $best = INF;
        $nearest = null;

        // Comparação plana: basta para escolher o nó mais próximo.
        $scale = cos(deg2rad($position[1]));
        foreach ($this->nodes as $key => $node) {
            $d = (($node[0] - $position[0]) * $scale) ** 2 + ($node[1] - $position[1]) ** 2;
            if ($d < $best) {
                $best = $d;
                $nearest = $key;
            }
        }

        return $nearest;
    }

    /**
     * Dijkstra entre dois nós.
     *
     * @return list<string>|null
     */
    private function path(string $from, string $to): ?array
    {
        $distances = [$from => 0.0];
        $previous = [];
        $done = [];
        /** @var SplMinHeap<array{0: float, 1: string}> $queue */
        $queue = new SplMinHeap;
        $queue->insert([0.0, $from]);

        while (! $queue->isEmpty()) {
            [, $node] = $queue->extract();
            if ($node === $to) {
                break;
            }
            if (isset($done[$node])) {
                continue;
            }
            $done[$node] = true;

            foreach ($this->edges[$node] ?? [] as $next => $meters) {
                $distance = $distances[$node] + $meters;
                if ($distance < ($distances[$next] ?? INF)) {
                    $distances[$next] = $distance;
                    $previous[$next] = $node;
                    $queue->insert([$distance, $next]);
                }
            }
        }

        if (! isset($distances[$to])) {
            return null;
        }

        $path = [$to];
        while (isset($previous[$path[count($path) - 1]])) {
            $path[] = $previous[$path[count($path) - 1]];
        }

        return array_reverse($path);
    }

    private function connect(string $a, string $b): void
    {
        $meters = OsmRoute::distance($this->nodes[$a], $this->nodes[$b]);
        $this->edges[$a][$b] = $meters;
        $this->edges[$b][$a] = $meters;
    }

    /**
     * Fecha as falhas entre duas pontas soltas do mesmo pedaço. Numa rota
     * circular, uma falha de poucos metros obrigava a dar a volta toda.
     */
    private function closeGaps(): void
    {
        $ends = array_keys(array_filter($this->edges, fn (array $neighbours) => count($neighbours) === 1));

        foreach ($ends as $i => $a) {
            foreach (array_slice($ends, $i + 1) as $b) {
                if (! isset($this->edges[$a][$b]) && OsmRoute::distance($this->nodes[$a], $this->nodes[$b]) <= self::GAP_M) {
                    $this->connect($a, $b);
                }
            }
        }
    }

    /**
     * Liga os pedaços que ficaram separados, a começar pelas ligações mais
     * curtas e só entre pedaços que ainda não se tocam.
     */
    private function join(): void
    {
        $pieces = $this->pieces();
        if (count(array_unique($pieces)) < 2) {
            return;
        }

        $candidates = [];
        foreach ($this->edges as $end => $neighbours) {
            if (count($neighbours) !== 1) {
                continue;
            }
            foreach ($this->closestPerPiece($end, $pieces) as [$node, $meters]) {
                $candidates[] = [$meters, $end, $node];
            }
        }
        usort($candidates, fn (array $a, array $b) => $a[0] <=> $b[0]);

        foreach ($candidates as [, $end, $node]) {
            $from = $pieces[$end];
            $into = $pieces[$node];
            if ($from === $into) {
                continue;
            }
            $this->connect($end, $node);
            foreach ($pieces as $key => $piece) {
                if ($piece === $from) {
                    $pieces[$key] = $into;
                }
            }
        }
    }

    /**
     * O nó mais próximo de cada um dos outros pedaços, até JOIN_M.
     *
     * @param  array<string, int>  $pieces
     * @return array<int, array{0: string, 1: float}>
     */
    private function closestPerPiece(string $end, array $pieces): array
    {
        $position = $this->nodes[$end];
        $closest = [];

        foreach ($this->nodes as $key => $node) {
            // Caixa um pouco maior do que JOIN_M, para medir só os que estão perto.
            if ($pieces[$key] === $pieces[$end]
                || abs($node[1] - $position[1]) > 0.004
                || abs($node[0] - $position[0]) > 0.006) {
                continue;
            }

            $meters = OsmRoute::distance($position, $node);
            if ($meters <= self::JOIN_M && $meters < ($closest[$pieces[$key]][1] ?? INF)) {
                $closest[$pieces[$key]] = [$key, $meters];
            }
        }

        return $closest;
    }

    /**
     * Número do pedaço (componente ligada) de cada nó.
     *
     * @return array<string, int>
     */
    private function pieces(): array
    {
        $pieces = [];
        $count = 0;

        foreach (array_keys($this->nodes) as $start) {
            if (isset($pieces[$start])) {
                continue;
            }
            $pieces[$start] = $count;
            $stack = [$start];
            while ($stack !== []) {
                $node = array_pop($stack);
                foreach ($this->edges[$node] ?? [] as $next => $_) {
                    if (! isset($pieces[$next])) {
                        $pieces[$next] = $count;
                        $stack[] = $next;
                    }
                }
            }
            $count++;
        }

        return $pieces;
    }
}
