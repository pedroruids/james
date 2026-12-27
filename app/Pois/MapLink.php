<?php

namespace App\Pois;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Lê o nome e o local de um link do Google Maps ou do Apple Maps. Os links
 * curtos só dizem para onde vão: lê-se esse endereço, sem abrir a página.
 *
 * Ao partilhar do telemóvel, o Google manda muitas vezes só o nome e um código
 * (`ftid`). Esse código não dá o local (pode falhar por quilómetros): nesse caso
 * vem sem coordenadas, e a pessoa marca-o no mapa.
 */
class MapLink
{
    private const SHORT_HOSTS = ['maps.app.goo.gl', 'goo.gl'];

    private const NUMBER = '(-?\d{1,3}\.\d+)';

    /**
     * @return array{name: string|null, lat: float|null, lon: float|null}|null null se não for um link de mapa
     */
    public function read(string $url): ?array
    {
        $host = $this->host($url);

        if (in_array($host, self::SHORT_HOSTS, true)) {
            $url = $this->expand($url);
            $host = $url === null ? null : $this->host($url);
        }

        if ($url === null || $host === null || ! preg_match('/^((www|maps)\.)?google\.[a-z.]{2,6}$|^maps\.apple\.com$/', $host)) {
            return null;
        }

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $path = (string) parse_url($url, PHP_URL_PATH);
        $text = $query['q'] ?? $query['query'] ?? null;
        $text = is_string($text) ? trim($text) : null;

        $name = preg_match('~/place/([^/@]+)~', $path, $m) ? trim(urldecode($m[1])) : null;
        // Em `q` vem o nome seguido da morada.
        $name ??= $text === null ? null : trim(explode(',', $text)[0]);

        [$lat, $lon] = $this->coordinates($url, $query, $text);

        return [
            // Um ponto largado no mapa tem as coordenadas no lugar do nome.
            'name' => $name === null || $name === '' || preg_match('/^[-\d.,°\'"\sNSEWO+]+$/u', $name) ? null : mb_substr($name, 0, 200),
            'lat' => $lat,
            'lon' => $lon,
        ];
    }

    /**
     * @param  array<int|string, mixed>  $query
     * @return array{float, float}|array{null, null}
     */
    private function coordinates(string $url, array $query, ?string $text): array
    {
        // O local do sítio; o `@lat,lon` é só o centro do mapa que se estava a ver.
        $found = preg_match_all('/!3d'.self::NUMBER.'!4d'.self::NUMBER.'/', urldecode($url), $m, PREG_SET_ORDER)
            ? $m[count($m) - 1]
            : null;

        foreach ([$text, $query['ll'] ?? null, $query['coordinate'] ?? null] as $value) {
            if ($found === null && is_string($value) && preg_match('/^'.self::NUMBER.',\s*'.self::NUMBER.'$/', trim($value), $m)) {
                $found = $m;
            }
        }

        if ($found === null || abs((float) $found[1]) > 90 || abs((float) $found[2]) > 180) {
            return [null, null];
        }

        return [(float) $found[1], (float) $found[2]];
    }

    private function expand(string $url): ?string
    {
        try {
            $location = Http::withoutRedirecting()->timeout(8)->get($url)->header('Location');
        } catch (ConnectionException) {
            return null;
        }

        return $location === '' ? null : $location;
    }

    private function host(string $url): ?string
    {
        $parts = parse_url($url);

        return is_array($parts) && ($parts['scheme'] ?? '') === 'https' && ! isset($parts['port'])
            ? strtolower($parts['host'] ?? '')
            : null;
    }
}
