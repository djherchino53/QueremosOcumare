<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            // "name" sigue siendo el nombre completo que usa todo el sistema; se arma con estos dos.
            $table->string('first_names')->nullable()->after('name');
            $table->string('last_names')->nullable()->after('first_names');
            $table->date('birth_date')->nullable()->after('dni');
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dropColumn(['first_names', 'last_names', 'birth_date']);
        });
    }
};
