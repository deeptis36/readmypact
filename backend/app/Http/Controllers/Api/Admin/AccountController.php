<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AccountController extends Controller
{
    private const FIELDS = ['id', 'name', 'email', 'role', 'created_at'];

    public function overview(): JsonResponse
    {
        return response()->json([
            'total' => User::count(),
            'superusers' => User::where('role', UserRole::Superuser)->count(),
            'newUsers' => User::where('created_at', '>=', now()->subDays(30))->count(),
            'recent' => User::latest()->orderByDesc('id')->limit(5)->get(self::FIELDS),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $users = User::query();
        if (isset($input['search'])) {
            $term = '%'.$input['search'].'%';
            $users->whereLike('name', $term)->orWhereLike('email', $term);
        }

        $page = $users->latest()->orderByDesc('id')->paginate(10, self::FIELDS);

        return response()->json([
            'canManageRoles' => $request->user()->can('manage-roles'),
            'roles' => UserRole::cases(),
            'users' => $page->items(),
            'total' => $page->total(),
            'lastPage' => $page->lastPage(),
        ]);
    }

    public function updateRole(Request $request, User $user): Response
    {
        abort_if($request->user()->is($user), 403);
        $input = $request->validate(['role' => ['required', Rule::enum(UserRole::class)]]);
        abort_if($user->google_id && ! UserRole::from($input['role'])->isMember(), 422, 'Google-only accounts cannot use the password-based admin login.');
        $user->role = $input['role'];
        $user->save();

        return response()->noContent();
    }

    public function updatePassword(Request $request, User $user): Response
    {
        abort_if($request->user()->is($user), 403);
        abort_if($user->google_id || $user->role->isMember(), 422, 'Passwords can only be changed for password-based admin accounts.');

        $input = $request->validate([
            'password' => [
                'bail', 'required', 'string', 'min:12', 'confirmed', 'not_regex:/\x00/',
                function (string $attribute, string $value, Closure $fail): void {
                    if (config('hashing.driver') === 'bcrypt' && strlen($value) > 72) {
                        $fail('The password must be at most 72 bytes.');
                    }
                },
            ],
        ]);

        $user->password = Hash::make($input['password']);
        $user->saveOrFail();

        return response()->noContent();
    }
}
