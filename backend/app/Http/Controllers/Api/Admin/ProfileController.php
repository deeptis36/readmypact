<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;

class ProfileController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['missing'],
        ]);

        $user = $request->user();
        $user->name = $input['name'];
        $user->saveOrFail();

        return response()->json(['name' => $user->name]);
    }

    public function updatePassword(Request $request): Response
    {
        $input = $request->validate([
            'current_password' => ['bail', 'required', 'string', 'current_password'],
            'password' => [
                'bail', 'required', 'string', 'min:12', 'confirmed', 'different:current_password', 'not_regex:/\x00/',
                function (string $attribute, string $value, Closure $fail): void {
                    if (config('hashing.driver') === 'bcrypt' && strlen($value) > 72) {
                        $fail('The password must be at most 72 bytes.');
                    }
                },
            ],
            'email' => ['missing'],
        ]);

        $user = $request->user();
        $user->password = Hash::make($input['password']);
        $user->saveOrFail();

        return response()->noContent();
    }
}
