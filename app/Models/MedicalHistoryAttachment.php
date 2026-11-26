<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class MedicalHistoryAttachment extends Model
{
    public const TYPES = [
        'rx' => 'Rayos X (RX)',
        'laboratorio' => 'Laboratorio',
        'eco' => 'Ecografía',
        'tac' => 'Tomografía (TAC)',
        'resonancia' => 'Resonancia magnética',
        'electrocardiograma' => 'Electrocardiograma',
        'otro' => 'Otro',
    ];

    protected $fillable = [
        'medical_history_id', 'type', 'original_name', 'path', 'disk', 'mime_type', 'size', 'uploaded_by',
    ];

    protected static function booted(): void
    {
        // Al borrar el registro también se borra el archivo.
        static::deleting(fn (self $attachment) => Storage::disk($attachment->disk)->delete($attachment->path));
    }

    public function medicalHistory()
    {
        return $this->belongsTo(MedicalHistory::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
