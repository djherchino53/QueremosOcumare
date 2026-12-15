<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Une los bloques que ya estaban guardados por separado para el mismo médico,
 * consultorio y día cuando se tocan o se cruzan (08:00–12:00 + 12:00–16:00).
 * Solo modifica datos; no tiene vuelta atrás.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $rows = DB::table('consulting_room_assignments')
                ->orderBy('consulting_room_id')->orderBy('doctor_id')->orderBy('day')->orderBy('start_time')
                ->get();

            foreach ($rows->groupBy(fn ($r) => "{$r->consulting_room_id}|{$r->doctor_id}|{$r->day}") as $group) {
                $current = null;
                foreach ($group as $row) {
                    if ($current && $row->start_time <= $current->end_time) {
                        if ($row->end_time > $current->end_time) {
                            $current->end_time = $row->end_time;
                            DB::table('consulting_room_assignments')->where('id', $current->id)
                                ->update(['end_time' => $current->end_time, 'updated_at' => now()]);
                        }
                        DB::table('consulting_room_assignments')->where('id', $row->id)->delete();
                        continue;
                    }
                    $current = $row;
                }
            }
        });
    }

    public function down(): void
    {
        // Los bloques unidos no se pueden volver a separar.
    }
};
