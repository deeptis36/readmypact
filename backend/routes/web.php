<?php

use App\Http\Controllers\AdminSessionController;
use App\Http\Controllers\Api\Admin\AccountController;
use App\Http\Controllers\Api\Admin\ProfileController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\GoogleController;
use App\Http\Controllers\Api\MemberSessionController;
use App\Http\Middleware\RequireLoginOrigin;
use Illuminate\Support\Facades\Route;

Route::domain(parse_url(config('services.frontend'), PHP_URL_HOST))->prefix('api/v1')->middleware(RequireLoginOrigin::class)->group(function () {
    Route::get('documents', [DocumentController::class, 'index']);
    Route::post('documents/{id}/review', [DocumentController::class, 'review'])->whereUuid('id')->middleware('throttle:5,1,document-review');
    Route::post('documents/{id}/open', [DocumentController::class, 'open'])->whereUuid('id')->middleware('throttle:60,1,document-open');
    Route::post('documents', [DocumentController::class, 'store'])->middleware('throttle:20,1,member-upload');
    Route::prefix('auth')->group(function () {
        Route::get('session', [MemberSessionController::class, 'show']);
        Route::post('register', [MemberSessionController::class, 'register'])->middleware('throttle:5,1,member-register');
        Route::post('login', [MemberSessionController::class, 'login'])->middleware('throttle:5,1,member-login');
        Route::post('logout', [MemberSessionController::class, 'logout']);
        Route::get('google', [GoogleController::class, 'start'])->middleware('throttle:10,1,google');
        Route::get('google/callback', [GoogleController::class, 'callback']);
    });
});

Route::domain(parse_url(config('app.url'), PHP_URL_HOST))->group(function () {
    Route::middleware([RequireLoginOrigin::class, 'guest'])->group(function () {
        Route::view('/login', 'auth.login')->name('login');
        Route::post('/login', [AdminSessionController::class, 'store'])
            ->middleware('throttle:5,1')->name('login.store');
    });

    Route::post('/logout', [AdminSessionController::class, 'destroy'])->middleware('auth')->name('logout');

    Route::middleware(['auth', 'auth.session', 'can:access-admin'])->group(function () {
        Route::view('/', 'admin.app')->name('admin.dashboard');
        Route::view('/status', 'admin.app')->name('admin.status');
        Route::view('/profile', 'admin.app')->name('admin.profile');
        Route::patch('/api/v1/profile', [ProfileController::class, 'update'])->name('admin.profile.update');
        Route::put('/api/v1/profile/password', [ProfileController::class, 'updatePassword'])
            ->middleware('throttle:5,1,profile-password')->name('admin.profile.password');
        Route::patch('/api/v1/users/{user}/role', [AccountController::class, 'updateRole'])->middleware('can:manage-roles');
        Route::put('/api/v1/users/{user}/password', [AccountController::class, 'updatePassword'])
            ->middleware(['can:manage-roles', 'throttle:5,1,admin-user-password']);
        Route::view('/users', 'admin.app')->name('admin.users');
        Route::get('/api/v1/overview', [AccountController::class, 'overview'])->name('admin.overview');
        Route::get('/api/v1/users', [AccountController::class, 'index'])->name('admin.accounts');
    });
});
