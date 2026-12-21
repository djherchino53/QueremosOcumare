<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Caso social: la cita se exonera de pago solo si el médico asignado lo acepta.
        Schema::table('appointments', function (Blueprint $table) {
            $table->boolean('social_case')->default(false)->after('payment_method');
            $table->string('social_case_reason', 500)->nullable()->after('social_case');
            $table->string('social_case_status')->nullable()->after('social_case_reason'); // pending | approved | rejected
            $table->foreignId('social_case_decided_by')->nullable()->after('social_case_status')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('social_case_decided_at')->nullable()->after('social_case_decided_by');
            // Al aceptarse, el monto de la cita pasa a 0; aquí queda el monto que tenía, como referencia.
            $table->decimal('social_case_original_price', 10, 2)->nullable()->after('social_case_decided_at');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('social_case_decided_by');
            $table->dropColumn(['social_case', 'social_case_reason', 'social_case_status', 'social_case_decided_at', 'social_case_original_price']);
        });
    }
};
