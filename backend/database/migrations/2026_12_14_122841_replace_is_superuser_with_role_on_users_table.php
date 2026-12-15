<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->string('name', 32)->primary();
        });
        Schema::create('permissions', function (Blueprint $table) {
            $table->string('name', 64)->primary();
        });
        Schema::create('role_permissions', function (Blueprint $table) {
            $table->string('role', 32);
            $table->string('permission', 64);
            $table->primary(['role', 'permission']);
            $table->foreign('role')->references('name')->on('roles');
            $table->foreign('permission')->references('name')->on('permissions');
        });
        DB::table('roles')->insert([['name' => 'user'], ['name' => 'admin'], ['name' => 'superuser']]);
        DB::table('permissions')->insert([['name' => 'access-admin'], ['name' => 'manage-roles']]);
        DB::table('role_permissions')->insert([
            ['role' => 'admin', 'permission' => 'access-admin'],
            ['role' => 'superuser', 'permission' => 'access-admin'],
            ['role' => 'superuser', 'permission' => 'manage-roles'],
        ]);
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 32)->default('user');
            $table->foreign('role')->references('name')->on('roles');
            $table->string('google_id')->nullable()->unique();
        });
        DB::table('users')->where('is_superuser', true)->update(['role' => 'superuser']);
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_superuser'));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->boolean('is_superuser')->default(false));
        DB::table('users')->where('role', 'superuser')->update(['is_superuser' => true]);
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['role']);
            $table->dropUnique(['google_id']);
            $table->dropColumn(['role', 'google_id']);
        });
        Schema::drop('role_permissions');
        Schema::drop('permissions');
        Schema::drop('roles');
    }
};
