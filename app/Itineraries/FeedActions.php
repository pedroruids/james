<?php

namespace App\Itineraries;

use App\Models\Itinerary;
use App\Models\ItineraryEntry;
use App\Models\ItineraryEntryComment;
use App\Models\Poi;
use App\Models\Track;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Publicar, comentar, carimbar, começar e terminar uma rota, com os respetivos avisos. Usado pelo site e pela API.
 */
class FeedActions
{
    public function __construct(private readonly FeedNotifier $notifier) {}

    /**
     * Publica uma nota, uma foto ou um sítio no feed da rota. Com `client_ref`,
     * repetir o envio devolve a publicação que já existe, sem novo aviso.
     *
     * @param  array<string, mixed>  $data  validado por `StoreEntryRequest`
     *
     * @throws ValidationException
     */
    public function post(User $user, Itinerary $itinerary, array $data, ?UploadedFile $photo = null): ItineraryEntry
    {
        Gate::forUser($user)->authorize('post', $itinerary);

        $ref = $data['client_ref'] ?? null;
        $existing = $ref === null ? null : $this->sentBefore($user, $ref);
        if ($existing) {
            return $existing;
        }

        try {
            $entry = DB::transaction(fn () => $this->createEntry($user, $itinerary, $data, $photo));
        } catch (UniqueConstraintViolationException $e) {
            // Dois envios ao mesmo tempo: o outro ganhou.
            return ($ref === null ? null : $this->sentBefore($user, $ref)) ?? throw $e;
        }

        $this->notifier->entryPosted($entry);

        return $entry;
    }

    private function sentBefore(User $user, string $ref): ?ItineraryEntry
    {
        return ItineraryEntry::query()->where('user_id', $user->id)->where('client_ref', $ref)->first();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createEntry(User $user, Itinerary $itinerary, array $data, ?UploadedFile $photo): ItineraryEntry
    {
        $entry = new ItineraryEntry([
            'type' => $data['type'],
            'title' => $data['title'],
            'body' => $data['body'] ?? null,
            'itinerary_track_id' => $data['itinerary_track_id'] ?? null,
        ]);
        $entry->itinerary_id = $itinerary->id;
        $entry->user_id = $user->id;
        $entry->client_ref = $data['client_ref'] ?? null;

        if (isset($data['lat'], $data['lon'])) {
            $entry->setLocation((float) $data['lat'], (float) $data['lon']);
        }

        if ($data['type'] === ItineraryEntry::TYPE_POI) {
            // Proposta da comunidade: fica pendente até ser aprovada.
            $poi = new Poi([
                'poi_category_id' => $data['poi_category_id'],
                'name' => $data['title'],
                'description' => $data['body'] ?? null,
            ]);
            $poi->forceFill(['user_id' => $user->id, 'source' => 'community', 'status' => 'pending'])
                ->setLocation((float) $data['lat'], (float) $data['lon'])
                ->save();
            $entry->poi_id = $poi->id;
        }

        if ($data['type'] === ItineraryEntry::TYPE_PHOTO) {
            $disk = config('james.photos_disk');
            $entry->photo_disk = $disk;
            $path = $photo?->store('itineraries/'.$itinerary->id, $disk) ?? false;

            if ($path === false) {
                throw ValidationException::withMessages(['photo' => 'Não foi possível guardar a foto.']);
            }

            $entry->photo_path = $path;
        }

        $entry->save();

        return $entry;
    }

    public function comment(User $user, ItineraryEntry $entry, string $body): ItineraryEntryComment
    {
        Gate::forUser($user)->authorize('interact', $entry);

        $comment = new ItineraryEntryComment(['body' => $body]);
        $comment->itinerary_entry_id = $entry->id;
        $comment->user_id = $user->id;
        $comment->save();

        $this->notifier->commentPosted($comment);

        return $comment;
    }

    /**
     * Diz que a pessoa começou a rota. Dizer outra vez só acerta a hora, sem novo aviso.
     */
    public function start(User $user, Itinerary $itinerary, ?CarbonInterface $at = null): ItineraryEntry
    {
        Gate::forUser($user)->authorize('start', $itinerary);

        $entry = DB::transaction(function () use ($user, $itinerary, $at) {
            // Dois toques seguidos no botão não criam dois inícios.
            Itinerary::query()->whereKey($itinerary->id)->lockForUpdate()->first();

            $entry = $itinerary->startOf($user)
                ?? new ItineraryEntry(['type' => ItineraryEntry::TYPE_START, 'title' => 'Começou a rota']);
            $entry->itinerary_id = $itinerary->id;
            $entry->user_id = $user->id;
            $entry->started_at = Carbon::instance($at ?? now())->utc();

            // Ao minuto: os formulários não têm segundos.
            if ($itinerary->endOf($user)?->ended_at?->lt($entry->started_at->copy()->startOfMinute())) {
                throw ValidationException::withMessages(['started_at' => 'Essa hora é depois de teres terminado a rota.']);
            }

            $entry->save();

            return $entry;
        });

        if ($entry->wasRecentlyCreated) {
            $this->notifier->routeStarted($entry);
        }

        return $entry;
    }

    /**
     * Diz que a pessoa terminou a rota, mesmo com dias por fazer. O que já se fez
     * fica como está, e os outros continuam a deles. Dizer outra vez só acerta a
     * hora e o motivo, sem novo aviso.
     */
    public function end(User $user, Itinerary $itinerary, ?CarbonInterface $at = null, ?string $reason = null): ItineraryEntry
    {
        Gate::forUser($user)->authorize('start', $itinerary);

        $entry = DB::transaction(function () use ($user, $itinerary, $at, $reason) {
            Itinerary::query()->whereKey($itinerary->id)->lockForUpdate()->first();

            $startedAt = $itinerary->startOf($user)?->started_at;
            $endedAt = Carbon::instance($at ?? now())->utc();

            if ($startedAt === null) {
                throw ValidationException::withMessages(['ended_at' => 'Ainda não disseste que começaste esta rota.']);
            }
            if ($endedAt->lt($startedAt->copy()->startOfMinute())) {
                throw ValidationException::withMessages(['ended_at' => 'Essa hora é antes de teres começado a rota.']);
            }

            $entry = $itinerary->endOf($user)
                ?? new ItineraryEntry(['type' => ItineraryEntry::TYPE_END, 'title' => 'Terminou a rota']);
            $entry->itinerary_id = $itinerary->id;
            $entry->user_id = $user->id;
            $entry->ended_at = $endedAt;
            $entry->body = $reason;
            $entry->save();

            return $entry;
        });

        if ($entry->wasRecentlyCreated) {
            $this->notifier->routeEnded($entry);
        }

        return $entry;
    }

    /**
     * Carimba ou tira o carimbo. Um trilho carregado carimba-se no próprio trilho.
     */
    public function toggleSeal(User $user, ItineraryEntry|ItineraryEntryComment|Itinerary|Track $sealable): ItineraryEntry|ItineraryEntryComment|Itinerary|Track
    {
        if ($sealable instanceof ItineraryEntry && $sealable->track_id && $sealable->track) {
            $sealable = $sealable->track;
        }

        Gate::forUser($user)->authorize('seal', $sealable);

        $seal = $sealable->toggleSeal($user);

        if ($seal) {
            $this->notifier->sealed($seal->setRelation('sealable', $sealable)->setRelation('user', $user));
        }

        return $sealable;
    }
}
