<?php

namespace App\Services;

use App\Models\Assessment;
use Illuminate\Database\Eloquent\Collection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class AssessmentScoreSheetExporter
{
    /**
     * @param  Collection<int, Assessment>  $assessments
     */
    public function download(Collection $assessments, string $filename): BinaryFileResponse
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Assessment Score Sheet');
        $sheet->fromArray([
            'S/NO.',
            'STUDENT NAME',
            'REG NO',
            'SCORE',
            'FEEDBACK',
            "SUPERVISOR'S NAME",
        ], null, 'A1');

        $assessments->values()->each(function (Assessment $assessment, int $index) use ($sheet): void {
            $sheet->fromArray([
                $index + 1,
                $assessment->student?->user?->name ?? 'N/A',
                $assessment->student?->matric_no ?? 'N/A',
                $assessment->total_score.' / '.$assessment->max_score,
                $assessment->feedback,
                $assessment->supervisor?->user?->name ?? 'N/A',
            ], null, 'A'.($index + 2));
        });

        if ($assessments->isEmpty()) {
            $sheet->setCellValue('A2', 'No assessment records found.');
        }

        foreach (range('A', 'F') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        $path = tempnam(sys_get_temp_dir(), 'logbook-score-sheet-');
        if ($path === false) {
            throw new RuntimeException('Unable to create a temporary assessment export file.');
        }

        try {
            (new Xlsx($spreadsheet))->save($path);
        } catch (Throwable $exception) {
            unlink($path);

            throw $exception;
        }

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }
}
