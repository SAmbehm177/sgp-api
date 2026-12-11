<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    private const LOGIN_MAX_ATTEMPTS = 5;

    private const LOGIN_DECAY_SECONDS = 60;

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $key = $this->loginRateLimitKey($request, $data['email']);

        if (RateLimiter::tooManyAttempts($key, self::LOGIN_MAX_ATTEMPTS)) {
            $retryAfter = RateLimiter::availableIn($key);

            return response()->json([
                'message' => 'Trop de tentatives. Réessayez dans quelques instants.',
                'retry_after' => $retryAfter,
            ], 429)->header('Retry-After', $retryAfter);
        }

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($key, self::LOGIN_DECAY_SECONDS);

            return response()->json(['message' => 'Identifiants invalides.'], 401);
        }

        if (! $user->estActif()) {
            return response()->json(['message' => 'Compte désactivé.'], 403);
        }

        RateLimiter::clear($key);

        return response()->json([
            'token' => $user->createToken('api')->plainTextToken,
            'user' => $user->load('personnel'),
        ]);
    }

    private function loginRateLimitKey(Request $request, string $email): string
    {
        return 'login:'.strtolower($email).'|'.$request->ip();
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Déconnecté.']);
    }

    // PUT /password : l'utilisateur change son propre mot de passe (par exemple le mot de passe provisoire donné par l'admin)
    public function changerMotDePasse(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed', 'different:current_password'],
        ]);

        $user = $request->user();

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Le mot de passe actuel est incorrect.'],
            ]);
        }

        $user->forceFill(['password' => $data['password'], 'must_change_password' => false])->save();

        // Les autres sessions (autres appareils) sont déconnectées ; la session courante reste ouverte
        $courant = $user->currentAccessToken();
        $user->tokens()
            ->when($courant instanceof PersonalAccessToken, fn ($requete) => $requete->where('id', '!=', $courant->id))
            ->delete();

        return response()->json(['message' => 'Mot de passe modifié.']);
    }

    public function me(Request $request)
    {
        return $request->user()->load('personnel');
    }
}
