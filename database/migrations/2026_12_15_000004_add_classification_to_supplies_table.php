<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplies', function (Blueprint $table) {
            // medication | medical_supply | surgical_material | consumable. Null = sin clasificar (insumos anteriores).
            $table->string('type', 30)->nullable()->after('name');
            $table->string('active_ingredient')->nullable()->after('type'); // solo medicamentos
            $table->decimal('strength', 10, 2)->nullable()->after('active_ingredient'); // p. ej. 500
            $table->string('strength_unit', 10)->nullable()->after('strength');       // mg, ml, ...
            // Existencia en la que hay que reponer. 10 era el límite fijo que usaba la pantalla.
            $table->unsignedInteger('min_stock')->default(10)->after('quantity');
            $table->index('type');
        });
    }

    public function down(): void
    {
        Schema::table('supplies', function (Blueprint $table) {
            $table->dropIndex(['type']);
            $table->dropColumn(['type', 'active_ingredient', 'strength', 'strength_unit', 'min_stock']);
        });
    }
};
