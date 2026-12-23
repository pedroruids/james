<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;

/**
 * Entrar e sair na app móvel: troca email e palavra-passe por um token (Sanctum).
 */
class AuthController extends Controller
{
    /**
     * POST /api/auth/token. Com verificação em dois passos ligada, o primeiro
     * pedido responde 422 com `two_factor: true` e repete-se com `code`.
     */
    public function store(Request $request, TwoFactorAuthenticationProvider $twoFactor): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:100'],
            'code' => ['nullable', 'string', 'max:50'],
        ], attributes: ['password' => 'palavra-passe']);

        $user = User::query()->where('email', Str::lower($data['email']))->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'O email ou a palavra-passe não estão certos.']);
        }

        if ($user->hasEnabledTwoFactorAuthentication()) {
            $code = trim((string) ($data['code'] ?? ''));

            if ($code === '' || ! $this->passesTwoFactor($user, $code, $twoFactor)) {
                $message = $code === ''
                    ? 'Escreve o código da tua app de autenticação.'
                    : 'O código não está certo.';

                return response()->json([
                    'message' => $message,
                    'errors' => ['code' => [$message]],
                    'two_factor' => true,
                ], 422);
            }
        }

        if (! $user->hasVerifiedEmail()) {
            throw ValidationException::withMessages([
                'email' => 'Confirma primeiro o teu email: enviámos-te uma mensagem quando criaste a conta.',
            ]);
        }

        return response()->json([
            'token' => $user->createToken($data['device_name'])->plainTextToken,
            'user' => $this->user($user),
        ], 201);
    }

    /**
     * GET /api/me
     */
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->user($request->user())]);
    }

    /**
     * DELETE /api/auth/token: termina a sessão neste telemóvel.
     */
    public function destroy(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    private function passesTwoFactor(User $user, string $code, TwoFactorAuthenticationProvider $twoFactor): bool
    {
        $secret = Fortify::currentEncrypter()->decrypt((string) $user->two_factor_secret);

        if ($twoFactor->verify($secret, $code)) {
            return true;
        }

        foreach ($user->recoveryCodes() as $recovery) {
            if (hash_equals((string) $recovery, $code)) {
                $user->replaceRecoveryCode($recovery);

                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private function user(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'stats' => [
                'tracks' => $user->tracks()->count(),
                'itineraries' => $user->itineraries()->count(),
                'distance_m' => (float) $user->tracks()->sum('distance_m'),
                'elevation_gain_m' => (float) $user->tracks()->sum('elevation_gain_m'),
            ],
            'unread_notifications' => $user->unreadNotifications()->count(),
        ];
    }
}
