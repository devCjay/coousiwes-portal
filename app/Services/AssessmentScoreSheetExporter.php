<?php

namespace App\Services;

use App\Models\Assessment;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Response;

class AssessmentScoreSheetExporter
{
    /**
     * @param  Collection<int, Assessment>  $assessments
     */
    public function download(Collection $assessments, string $filename): Response
    {
        $rows = $assessments->values()->map(
            fn (Assessment $assessment, int $index): array => [
                $index + 1,
                $assessment->student?->user?->name ?? 'N/A',
                $assessment->student?->matric_no ?? 'N/A',
                $assessment->total_score.' / '.$assessment->max_score,
                $assessment->feedback,
                $assessment->supervisor?->user?->name ?? 'N/A',
            ]
        );

        return response()->view('exports.assigned-students-list', [
            'headers' => [
                'S/NO.',
                'STUDENT NAME',
                'REG NO',
                'SCORE',
                'FEEDBACK',
                "SUPERVISOR'S NAME",
            ],
            'rows' => $rows,
            'emptyMessage' => 'No assessment records found.',
        ], 200, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }
}
