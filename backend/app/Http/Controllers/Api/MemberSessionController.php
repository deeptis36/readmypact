<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MemberSessionController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $member = $request->user('member');
        if ($member && ! $member->role->isMember()) {
            return $this->logout($request);
        }

        return response()->json([
            'user' => $member?->only(['name', 'email', 'role']),
            'token' => $request->session()->token(),
            'google' => GoogleController::configured(),
            'googleAccount' => (bool) $member?->google_id,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function register(Request $request): JsonResponse
    {
        abort_if(Auth::guard('member')->check(), 409);
        $data = $request->validate([
            'role' => ['required', Rule::enum(UserRole::class)->only(UserRole::MEMBERS)],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:12', 'max:72', 'confirmed'],
        ]);
        $data['email'] = strtolower($data['email']);
        try {
            $user = new User(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
            $user->role = $data['role'];
            $user->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'An account already uses this email. Try logging in.']);
        }
        Auth::guard('member')->login($user);
        $request->session()->regenerate();

        return $this->show($request);
    }

    public function login(Request $request): JsonResponse
    {
        abort_if(Auth::guard('member')->check(), 409);
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ]);
        $data['email'] = strtolower($data['email']);
        if (! Auth::guard('member')->attemptWhen($data, fn (User $user): bool => $user->role->isMember())) {
            throw ValidationException::withMessages(['email' => 'The email or password is incorrect.']);
        }
        $request->session()->regenerate();

        return $this->show($request);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('member')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->show($request);
    }
}
