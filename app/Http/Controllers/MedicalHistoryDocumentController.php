<?php

namespace App\Http\Controllers;

use App\Models\MedicalHistory;
use App\Models\MedicalHistoryAttachment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class MedicalHistoryDocumentController extends Controller
{
    public const DOCUMENTS = [
        'informe' => 'Informe Médico',
        'recipe-farmacia' => 'Récipe - Farmacia de la Fundación',
        'recipe-externo' => 'Récipe - Farmacia Externa',
        'constancia' => 'Constancia Médica',
        'reposo' => 'Reposo Médico',
    ];

    /**
     * Imprime en una hoja carta de 4 cuadrantes. $documents es "todos" o una lista separada por comas
     * (p. ej. "informe,recipe-farmacia"); los cuadrantes no seleccionados quedan en blanco.
     */
    public function print(Request $request, MedicalHistory $history, string $documents)
    {
        $requested = $documents === 'todos'
            ? array_keys(self::DOCUMENTS)
            : array_values(array_unique(explode(',', $documents)));
        abort_unless(empty(array_diff($requested, array_keys(self::DOCUMENTS))), 404);

        abort_unless($history->canBePrintedBy($request->user()), 403);

        $history->load(['patient', 'doctor.specialties', 'doctor.doctorProfile', 'prescriptionItems.supply', 'prescriptionItems.deliveredBy']);

        $available = $this->availableSheets($history);
        if ($documents !== 'todos') {
            abort_if(array_diff($requested, array_keys($available)), 404, 'Un documento seleccionado no aplica para esta historia.');
        }

        $sheets = array_intersect_key($available, array_flip($requested));
        $title = count($sheets) === 1 ? self::DOCUMENTS[array_key_first($sheets)] : 'Documentos de la consulta';

        return view('print.medical-history', compact('history', 'sheets', 'title'));
    }

    /**
     * Documentos que aplican a la historia: los récipes solo si tienen medicamentos; la constancia
     * y el reposo solo si el médico los marcó (puede ser uno, ambos o ninguno).
     */
    private function availableSheets(MedicalHistory $history): array
    {
        $internal = $history->prescriptionItems->filter->isInternal()->values();
        $external = $history->prescriptionItems->reject->isInternal()->values();

        return collect([
            'informe' => true,
            'recipe-farmacia' => $internal->isNotEmpty(),
            'recipe-externo' => $external->isNotEmpty(),
            'constancia' => $history->hasAttendanceCertificate(),
            'reposo' => $history->hasRestCertificate(),
        ])->filter()->map(fn ($_, $document) => [
            'document' => $document,
            'items' => match ($document) {
                'recipe-farmacia' => $internal,
                'recipe-externo' => $external,
                default => collect(),
            },
        ])->all();
    }

    public function attachment(Request $request, MedicalHistoryAttachment $attachment)
    {
        abort_unless($attachment->medicalHistory->canBeViewedBy($request->user()), 403);

        $disk = Storage::disk($attachment->disk);
        abort_unless($disk->exists($attachment->path), 404);

        // inline: imágenes y PDF se abren en el navegador.
        return $disk->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime_type ?? 'application/octet-stream',
        ], 'inline');
    }
}
