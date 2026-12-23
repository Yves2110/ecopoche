<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('objectifs_epargne', function (Blueprint $table) {
            $table->decimal('montant_verse', 15, 2)->default(0)->after('montant_actuel');
        });
    }

    public function down(): void
    {
        Schema::table('objectifs_epargne', function (Blueprint $table) {
            $table->dropColumn('montant_verse');
        });
    }
};
