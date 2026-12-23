<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // % du salaire dépensable alloué aux objectifs d'épargne (max 20)
            $table->unsignedTinyInteger('objectifs_salaire_pct')->default(10)->after('epargne_salaire_pct');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('objectifs_salaire_pct');
        });
    }
};
