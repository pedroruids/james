<?php

namespace App\Http\Controllers;

use App\Courses\Course;
use App\Courses\CoursePlaces;
use App\Courses\FitCourseWriter;
use App\Itineraries\GpxWriter;
use App\Itineraries\ShareLinkAccess;
use App\Models\Itinerary;
use App\Models\Track;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Ficheiros para seguir num aparelho (Garmin, Wahoo, Karoo...): só a linha e os
 * sítios, sem as horas nem o ritmo da gravação original. O endereço acaba em
 * `.gpx` porque o painel da Hammerhead só importa por link se acabar assim.
 */
class CourseController extends Controller
{
    public function __construct(
        private readonly GpxWriter $gpx,
        private readonly FitCourseWriter $fit,
        private readonly CoursePlaces $places,
    ) {}

    public function track(int $track, string $format): Response
    {
        $model = Track::query()->withGeoJson()->findOrFail($track);
        Gate::authorize('view', $model);

        return $this->file(new Course($model->name, $model->activity_type, self::coordinates($model)), $format);
    }

    public function leg(Request $request, Itinerary $itinerary, int $leg, string $format, ShareLinkAccess $links): Response
    {
        $links->grantFromRequest($itinerary);
        Gate::authorize('view', $itinerary);

        $model = $itinerary->legs()->whereKey($leg)->firstOrFail();
        $track = Track::query()->withGeoJson()->findOrFail($model->track_id);
        $coordinates = self::coordinates($track);

        return $this->file(new Course(
            name: $model->name ?? $track->name,
            activity: $itinerary->activity_type,
            coordinates: $coordinates,
            places: $this->places->forLeg($itinerary, $model, $coordinates, $request->user()),
        ), $format, creditOsm: $itinerary->caminho_id !== null || $itinerary->source_itinerary_id !== null);
    }

    private function file(Course $course, string $format, bool $creditOsm = false): Response
    {
        $contents = $format === 'fit'
            ? $this->fit->write($course)
            : $this->gpx->write($course->name, [[
                'name' => $course->name,
                'type' => $course->activity->value,
                'coordinates' => $course->coordinates,
            ]], $creditOsm, $course->places);
        $filename = (str($course->name)->slug()->toString() ?: 'percurso').'.'.$format;

        return response($contents, 200, [
            'Content-Type' => $format === 'fit' ? 'application/vnd.ant.fit' : 'application/gpx+xml',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * @return list<list<float>>
     */
    private static function coordinates(Track $track): array
    {
        // Sem altitude no ficheiro original, o Z da base é 0: não é uma altitude.
        $size = $track->min_elevation_m === null ? 2 : 3;

        return array_map(
            fn (array $point) => array_values(array_map('floatval', array_slice($point, 0, $size))),
            array_values($track->geoJsonGeometry()['coordinates'] ?? []),
        );
    }
}
