<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Consultorios físicos de la fundación y el horario en que están abiertos.
        Schema::create('consulting_rooms', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('location')->nullable(); // piso, ala, referencia
            $table->text('notes')->nullable();
            $table->string('opens_at', 5)->default('07:00');  // HH:MM
            $table->string('closes_at', 5)->default('19:00'); // HH:MM
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Bloques semanales: qué médico ocupa qué consultorio, qué día y en qué horario.
        Schema::create('consulting_room_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consulting_room_id')->constrained()->cascadeOnDelete();
            $table->foreignId('doctor_id')->constrained('users')->cascadeOnDelete();
            $table->string('day', 10); // monday ... saturday
            $table->string('start_time', 5); // HH:MM
            $table->string('end_time', 5);   // HH:MM
            $table->timestamps();
            $table->index(['consulting_room_id', 'day']);
            $table->index(['doctor_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consulting_room_assignments');
        Schema::dropIfExists('consulting_rooms');
    }
};
