<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Personal al que se le paga: usuarios del sistema (enlazados) y personal sin cuenta.
        Schema::create('staff_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('dni')->nullable();
            $table->string('phone')->nullable();
            $table->string('position'); // cargo: Médico, Enfermera, Limpieza...
            $table->string('category')->default('collaborator'); // medical | collaborator | directive
            $table->string('pay_frequency')->default('biweekly'); // daily | biweekly | monthly (lo fija el tipo)
            $table->decimal('base_salary', 12, 2)->default(0);
            $table->decimal('consultation_percentage', 5, 2)->nullable(); // médicos: % de sus consultas cobradas
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Pagos de nómina (por período) y adelantos.
        Schema::create('staff_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_member_id')->constrained();
            $table->string('type'); // payroll | advance
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->decimal('base_amount', 12, 2)->default(0);
            $table->unsignedInteger('consultation_count')->default(0);
            $table->decimal('consultation_total', 12, 2)->default(0);
            $table->decimal('consultation_percentage', 5, 2)->nullable();
            $table->decimal('commission_amount', 12, 2)->default(0);
            $table->decimal('bonus_total', 12, 2)->default(0);
            $table->decimal('deduction_total', 12, 2)->default(0);
            $table->decimal('advances_total', 12, 2)->default(0);
            $table->decimal('net_amount', 12, 2);
            $table->string('payment_method')->nullable();
            $table->string('payment_reference')->nullable();
            $table->text('notes')->nullable();
            $table->date('date');
            // Adelanto: pago de nómina en el que se descontó.
            $table->foreignId('settled_payment_id')->nullable()->constrained('staff_payments')->nullOnDelete();
            $table->foreignId('cash_movement_id')->nullable()->constrained('cash_movements')->nullOnDelete();
            $table->foreignId('user_id')->constrained(); // quién lo registró
            $table->timestamps();
            $table->index(['staff_member_id', 'type', 'period_start']);
        });

        // Bonos y deducciones de un pago.
        Schema::create('staff_payment_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_payment_id')->constrained()->cascadeOnDelete();
            $table->string('kind'); // bonus | deduction
            $table->string('description');
            $table->decimal('amount', 12, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_payment_items');
        Schema::dropIfExists('staff_payments');
        Schema::dropIfExists('staff_members');
    }
};
