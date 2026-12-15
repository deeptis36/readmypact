<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class GoogleController extends Controller
{
    public static function configured(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'))
            && filled(config('services.google.redirect'));
    }

    public function start(Request $request): RedirectResponse
    {
        abort_unless(self::configured(), 503);
        $input = $request->validate(['document' => ['sometimes', 'uuid'], 'role' => ['sometimes', Rule::enum(UserRole::class)->only(UserRole::MEMBERS)]]);
        if (isset($input['document'])) {
            abort_unless($request->user('member')?->google_id, 403);
        }
        $request->session()->put('google_document', $input['document'] ?? null);
        $request->session()->put('google_role', $input['role'] ?? null);
        $state = Str::random(64);
        $request->session()->put('google_state', $state);

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => config('services.google.redirect'),
            'scope' => 'openid email profile',
            'response_type' => 'code',
            'state' => $state,
            'prompt' => 'select_account',
        ]));
    }

    public function callback(Request $request): RedirectResponse
    {
        $state = $request->session()->pull('google_state');
        $document = $request->session()->pull('google_document');
        $role = $request->session()->pull('google_role');
        $home = config('services.frontend').'/';
        $failure = redirect()->away($home.($document ? 'upload?verification=failed' : '?auth=failed'));
        if (! self::configured() || ! $state || ! is_string($request->state) || ! hash_equals($state, $request->state)
            || ! is_string($request->code) || (! $document && Auth::guard('member')->check())) {
            return $failure;
        }
        try {
            $response = Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', [
                'code' => $request->code,
                'client_id' => config('services.google.client_id'),
                'client_secret' => config('services.google.client_secret'),
                'redirect_uri' => config('services.google.redirect'),
                'grant_type' => 'authorization_code',
            ]);
            if (! $response->ok() || ! $response->json('access_token')) {
                return $failure;
            }
            $profile = Http::withToken($response->json('access_token'))->timeout(10)
                ->get('https://openidconnect.googleapis.com/v1/userinfo');
        } catch (ConnectionException) {
            return $failure;
        }
        if (! $profile->ok() || $profile->json('email_verified') !== true || ! $profile->json('sub')
            || ! filter_var($profile->json('email'), FILTER_VALIDATE_EMAIL)) {
            return $failure;
        }
        $email = strtolower($profile->json('email'));
        if ($document) {
            $member = $request->user('member');
            if (! $member || ! $member->role->isMember() || $member->google_id !== $profile->json('sub') || $member->email !== $email) {
                return $failure;
            }
            $request->session()->put('google_reader', ['owner' => $member->id, 'id' => $document, 'expires' => time() + 120]);

            return redirect()->away($home.'upload?open='.$document);
        }
        $user = User::where('google_id', $profile->json('sub'))->first();
        if (! $user) {
            if (! $role) {
                return redirect()->away($home.'?auth=signup');
            }
            $user = new User([
                'name' => Str::limit($profile->json('name') ?: $email, 255, ''),
                'email' => $email,
                'password' => Str::random(64),
            ]);
            $user->role = $role;
            $user->google_id = $profile->json('sub');
            $user->email_verified_at = now();
            try {
                $user->save();
            } catch (UniqueConstraintViolationException) {
                return redirect()->away($home.'?auth=conflict');
            }
        }
        if ($user->google_id !== $profile->json('sub') || $user->email !== $email) {
            return $failure;
        }
        if (! $user->role->isMember() || ($role && $role !== $user->role->value)) {
            return redirect()->away($home.'?auth=conflict');
        }
        Auth::guard('member')->login($user);
        $request->session()->regenerate();

        return redirect()->away($home.'upload');
    }
}
