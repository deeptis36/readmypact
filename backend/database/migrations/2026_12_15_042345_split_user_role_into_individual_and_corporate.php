<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('roles')->insert([['name' => 'individual'], ['name' => 'corporate']]);
        $this->changeDefault('individual');
        DB::table('users')->where('role', 'user')->update(['role' => 'individual']);
        DB::table('role_permissions')->where('role', 'user')->update(['role' => 'individual']);
        DB::table('roles')->where('name', 'user')->delete();
    }

    public function down(): void
    {
        DB::table('roles')->insert(['name' => 'user']);
        $this->changeDefault('user');
        DB::table('users')->whereIn('role', ['individual', 'corporate'])->update(['role' => 'user']);
        DB::table('role_permissions')->where('role', 'corporate')->delete();
        DB::table('role_permissions')->where('role', 'individual')->update(['role' => 'user']);
        DB::table('roles')->whereIn('name', ['individual', 'corporate'])->delete();
    }

    private function changeDefault(string $role): void
    {
        Schema::table('users', function (Blueprint $table) use ($role) {
            $table->string('role', 32)->default($role)->change();
        });
    }
};
