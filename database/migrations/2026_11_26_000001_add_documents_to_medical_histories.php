<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Constancia o reposo médico opcional.
        Schema::table('medical_histories', function (Blueprint $table) {
            $table->string('certificate_type')->nullable()->after('notes'); // attendance | rest
            $table->date('rest_from')->nullable()->after('certificate_type');
            $table->date('rest_to')->nullable()->after('rest_from');
            $table->text('certificate_notes')->nullable()->after('rest_to');
        });

        // Exámenes adicionales (RX, laboratorios, ecos, TAC...).
        Schema::create('medical_history_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medical_history_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->string('original_name');
            $table->string('path');
            $table->string('disk');
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Medicamentos del récipe. Con supply_id: farmacia interna; sin él: farmacia externa.
        Schema::create('prescription_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medical_history_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supply_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('indications')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->timestamp('delivered_at')->nullable();
            $table->foreignId('delivered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prescription_items');
        Schema::dropIfExists('medical_history_attachments');
        Schema::table('medical_histories', function (Blueprint $table) {
            $table->dropColumn(['certificate_type', 'rest_from', 'rest_to', 'certificate_notes']);
        });
    }
};
