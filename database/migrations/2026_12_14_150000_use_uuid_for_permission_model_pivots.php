<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $tableNames = config('permission.table_names');

        $this->changeModelKey(
            $tableNames['model_has_permissions'],
            'model_has_permissions',
            'permission_id',
            'model_id',
            'model_uuid',
        );
        $this->changeModelKey(
            $tableNames['model_has_roles'],
            'model_has_roles',
            'role_id',
            'model_id',
            'model_uuid',
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $tableNames = config('permission.table_names');

        $this->changeModelKey(
            $tableNames['model_has_permissions'],
            'model_has_permissions',
            'permission_id',
            'model_uuid',
            'model_id',
            false,
        );
        $this->changeModelKey(
            $tableNames['model_has_roles'],
            'model_has_roles',
            'role_id',
            'model_uuid',
            'model_id',
            false,
        );
    }

    private function changeModelKey(
        string $tableName,
        string $indexPrefix,
        string $pivotKey,
        string $from,
        string $to,
        bool $useUuid = true,
    ): void {
        if (! Schema::hasColumn($tableName, $from) || Schema::hasColumn($tableName, $to)) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($indexPrefix, $pivotKey) {
            $table->index($pivotKey, "{$indexPrefix}_pivot_key_index");
        });

        Schema::table($tableName, function (Blueprint $table) use ($indexPrefix) {
            $table->dropPrimary("{$indexPrefix}_".($indexPrefix === 'model_has_permissions' ? 'permission' : 'role').'_model_type_primary');
            $table->dropIndex("{$indexPrefix}_model_id_model_type_index");
        });

        Schema::table($tableName, function (Blueprint $table) use ($from, $to) {
            $table->renameColumn($from, $to);
        });

        Schema::table($tableName, function (Blueprint $table) use ($to, $useUuid) {
            $useUuid
                ? $table->uuid($to)->change()
                : $table->unsignedBigInteger($to)->change();
        });

        Schema::table($tableName, function (Blueprint $table) use ($indexPrefix, $pivotKey, $to) {
            $table->index([$to, 'model_type'], "{$indexPrefix}_model_id_model_type_index");
            $table->primary(
                [$pivotKey, $to, 'model_type'],
                "{$indexPrefix}_".($indexPrefix === 'model_has_permissions' ? 'permission' : 'role').'_model_type_primary',
            );
            $table->dropIndex("{$indexPrefix}_pivot_key_index");
        });
    }
};
