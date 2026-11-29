<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Colonne JSON : permet de filtrer en SQL (where('data->projet_id', ...)) au lieu de charger puis filtrer en PHP
    public function up(): void
    {
        // PostgreSQL ne convertit pas text -> json tout seul : la clause USING est obligatoire
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE notifications ALTER COLUMN data TYPE json USING data::json');

            return;
        }

        Schema::table('notifications', function (Blueprint $table) {
            $table->json('data')->change();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE notifications ALTER COLUMN data TYPE text USING data::text');

            return;
        }

        Schema::table('notifications', function (Blueprint $table) {
            $table->text('data')->change();
        });
    }
};
