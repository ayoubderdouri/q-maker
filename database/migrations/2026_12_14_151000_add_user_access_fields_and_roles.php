<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('email_verified_at');
        });

        Role::findOrCreate(User::ROLE_ADMIN);
        Role::findOrCreate(User::ROLE_CREATOR);

        $firstUser = User::query()->oldest()->first();

        if ($firstUser !== null && $firstUser->roles()->doesntExist()) {
            $firstUser->assignRole(User::ROLE_ADMIN);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_active');
        });

        Role::query()->whereIn('name', User::ROLES)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
