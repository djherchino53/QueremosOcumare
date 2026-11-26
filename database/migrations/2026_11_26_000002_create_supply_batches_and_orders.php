<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Stock por lote: cada lote tiene su vencimiento y su cantidad restante.
        Schema::create('supply_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supply_id')->constrained()->cascadeOnDelete();
            $table->string('lot_number')->nullable();
            $table->date('expiration_date')->nullable();
            $table->integer('quantity')->default(0);
            $table->timestamps();
            $table->index(['supply_id', 'expiration_date']);
        });

        // Órdenes de entrada (incorporación) y salida (desincorporación).
        Schema::create('supply_orders', function (Blueprint $table) {
            $table->id();
            $table->string('type'); // in | out
            $table->unsignedInteger('number'); // consecutivo propio de cada tipo: OE-000001, OS-000001
            $table->string('reason');
            $table->string('counterpart')->nullable(); // proveedor, donante, destino...
            $table->string('reference')->nullable();   // N° de factura, acta, guía...
            $table->text('notes')->nullable();
            $table->date('date');
            $table->foreignId('user_id')->constrained();
            $table->timestamps();
            $table->unique(['type', 'number']);
        });

        Schema::create('supply_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supply_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supply_id')->constrained();
            $table->foreignId('supply_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('lot_number')->nullable();
            $table->date('expiration_date')->nullable();
            $table->integer('quantity');
            $table->timestamps();
        });

        Schema::table('supply_movements', function (Blueprint $table) {
            $table->foreignId('supply_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supply_batch_id')->nullable()->constrained()->nullOnDelete();
        });

        // El stock que ya existe pasa a un lote inicial con el vencimiento que tenía el insumo.
        $now = now();
        foreach (DB::table('supplies')->where('quantity', '>', 0)->get() as $supply) {
            DB::table('supply_batches')->insert([
                'supply_id' => $supply->id,
                'lot_number' => null,
                'expiration_date' => $supply->expiration_date,
                'quantity' => $supply->quantity,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('supply_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supply_batch_id');
            $table->dropConstrainedForeignId('supply_order_id');
        });
        Schema::dropIfExists('supply_order_items');
        Schema::dropIfExists('supply_orders');
        Schema::dropIfExists('supply_batches');
    }
};
