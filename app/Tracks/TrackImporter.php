<?php

namespace App\Tracks;

use App\Enums\ActivityType;
use App\Enums\Visibility;
use App\Models\Track;
use App\Models\User;
use App\Support\Memory;
use App\Tracks\Parsers\FitParser;
use App\Tracks\Parsers\GpxParser;
use App\Tracks\Parsers\TcxParser;
use App\Tracks\Parsers\TrackParser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TrackImporter
{
    /**
     * Deteta o formato pelo conteúdo (não pela extensão).
     */
    public function detectFormat(string $contents): ?string
    {
        if (strlen($contents) >= 12 && substr($contents, 8, 4) === '.FIT') {
            return 'fit';
        }

        if (preg_match('/<gpx[\s>]/i', substr($contents, 0, 4096))) {
            return 'gpx';
        }

        if (preg_match('/<TrainingCenterDatabase[\s>]/', substr($contents, 0, 4096))) {
            return 'tcx';
        }

        return null;
    }

    public function parser(string $format): TrackParser
    {
        return match ($format) {
            'gpx' => new GpxParser,
            'fit' => new FitParser,
            'tcx' => new TcxParser,
            default => throw new TrackParseException('Formato não suportado. Usa GPX, FIT ou TCX.'),
        };
    }

    /**
     * @param  array{name?: ?string, description?: ?string, activity_type?: ?string, visibility?: ?string}  $attributes
     *
     * @throws TrackParseException
     */
    public function import(User $user, UploadedFile $file, array $attributes = []): Track
    {
        Memory::forLargeTracks();
        $contents = $file->get();

        if (! is_string($contents)) {
            throw new TrackParseException('Não foi possível ler o ficheiro.');
        }

        $contents = $this->decompress($contents);

        $format = $this->detectFormat($contents)
            ?? throw new TrackParseException('Formato não suportado. Usa GPX, FIT ou TCX.');

        $parsed = $this->parser($format)->parse($contents);

        $name = $attributes['name'] ?? null ?: $parsed->name
            ?: pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME) ?: 'Trilho sem nome';

        return $this->store($user, $parsed, $contents, [...$attributes, 'name' => $name]);
    }

    /**
     * Ficheiros .gz (como os do arquivo do Strava), com o tamanho máximo de um
     * upload normal depois de abertos.
     */
    private function decompress(string $contents): string
    {
        if (! str_starts_with($contents, "\x1f\x8b")) {
            return $contents;
        }

        $decompressed = @gzdecode($contents, config('james.max_upload_kb') * 1024);

        return is_string($decompressed)
            ? $decompressed
            : throw new TrackParseException('Não foi possível abrir o ficheiro comprimido.');
    }

    /**
     * Guarda o ficheiro original no disco dos trilhos e cria o Track.
     *
     * @param  array{name?: ?string, description?: ?string, activity_type?: ?string, visibility?: ?string}  $attributes
     */
    public function store(User $user, ParsedTrack $parsed, string $contents, array $attributes = []): Track
    {
        $format = $parsed->format;
        $stats = TrackStatistics::fromPoints($parsed->points);

        $disk = config('james.tracks_disk');
        $path = sprintf('tracks/%d/%s.%s', $user->id, Str::ulid(), $format);
        Storage::disk($disk)->put($path, $contents);

        $name = $attributes['name'] ?? null ?: $parsed->name ?: 'Trilho sem nome';

        return DB::transaction(function () use ($user, $attributes, $parsed, $stats, $format, $disk, $path, $name) {
            $track = new Track([
                'name' => Str::limit($name, 250, ''),
                'description' => $attributes['description'] ?? null ?: $parsed->description,
                'activity_type' => $attributes['activity_type'] ?? null ?: ActivityType::Other->value,
                'visibility' => $attributes['visibility'] ?? null ?: Visibility::Public->value,
            ]);

            $track->forceFill([
                'user_id' => $user->id,
                'source_format' => $format,
                'source_disk' => $disk,
                'source_path' => $path,
                'points_count' => count($parsed->points),
                'distance_m' => $stats->distanceM,
                'elevation_gain_m' => $stats->elevationGainM,
                'elevation_loss_m' => $stats->elevationLossM,
                'min_elevation_m' => $stats->minElevationM,
                'max_elevation_m' => $stats->maxElevationM,
                'duration_s' => $stats->durationS,
                'started_at' => $stats->startedAt,
                // WKT só com números formatados por nós (ver lineStringZ()).
                // @phpstan-ignore argument.type
                'geom' => DB::raw(sprintf(
                    "ST_GeomFromText('%s', 4326)",
                    self::lineStringZ($parsed->points),
                )),
            ])->save();

            return $track->refresh();
        });
    }

    /**
     * WKT só com números formatados por nós, portanto seguro para interpolar.
     *
     * @param  list<TrackPoint>  $points
     */
    public static function lineStringZ(array $points): string
    {
        $coords = array_map(
            fn (TrackPoint $p) => sprintf('%.7F %.7F %.1F', $p->lon, $p->lat, $p->elevation ?? 0),
            $points,
        );

        return 'LINESTRING Z ('.implode(',', $coords).')';
    }
}
