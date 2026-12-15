<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pago de las órdenes de entrada por compra; el egreso queda registrado en Caja.
        Schema::table('supply_orders', function (Blueprint $table) {
            $table->decimal('total_amount', 12, 2)->nullable()->after('reference');
            $table->string('payment_method')->nullable()->after('total_amount'); // Efectivo | Pago Móvil | Transferencia
            $table->string('payment_reference')->nullable()->after('payment_method'); // N° de transferencia / pago móvil
            $table->foreignId('cash_movement_id')->nullable()->after('payment_reference')
                ->constrained('cash_movements')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('supply_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cash_movement_id');
            $table->dropColumn(['total_amount', 'payment_method', 'payment_reference']);
        });
    }
};
