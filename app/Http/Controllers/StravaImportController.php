<?php

namespace App\Http\Controllers;

use App\Enums\Visibility;
use App\Http\Requests\Tracks\ImportStravaActivityRequest;
use App\Strava\StravaSport;
use App\Tracks\TrackImporter;
use App\Tracks\TrackParseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Ramsey\Uuid\Uuid;

/**
 * Importar o arquivo da conta do Strava. O zip é aberto no browser (pode ter
 * vários GB de fotografias) e cada atividade chega aqui num pedido próprio.
 */
class StravaImportController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('tracks/strava');
    }

    /**
     * Fica sempre privado e fora do feed: só entra lá quando o dono o publicar.
     * Repetir a importação não duplica (`client_ref` vem do id da atividade).
     */
    public function store(ImportStravaActivityRequest $request, TrackImporter $importer): JsonResponse
    {
        $user = $request->user();
        $ref = Uuid::uuid5(Uuid::NAMESPACE_URL, 'https://www.strava.com/activities/'.$request->validated('activity_id'))->toString();

        $existing = $user->tracks()->where('client_ref', $ref)->value('id');
        if ($existing) {
            return response()->json(['status' => 'duplicate', 'id' => $existing]);
        }

        try {
            $track = DB::transaction(function () use ($request, $importer, $user, $ref) {
                $track = $importer->import($user, $request->file('file'), [
                    'name' => $request->validated('name'),
                    'description' => $request->validated('description'),
                    'activity_type' => StravaSport::toActivityType((string) $request->validated('sport'))->value,
                    'visibility' => Visibility::Private->value,
                ]);
                $track->forceFill(['client_ref' => $ref])->save();

                return $track;
            });
        } catch (TrackParseException $e) {
            // Normal num arquivo: treinos em interior e atividades sem GPS.
            return response()->json(['status' => 'skipped', 'message' => $e->getMessage()]);
        }

        return response()->json(['status' => 'created', 'id' => $track->id], 201);
    }
}
