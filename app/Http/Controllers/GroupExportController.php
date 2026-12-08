<?php

namespace App\Http\Controllers;

use App\Models\Group;
use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class GroupExportController extends Controller
{
    public function excel(Group $group, Request $request)
    {
        abort_if($group->semester->user_id !== $request->user()->id, 403);

        $group->load(['attendanceSessions' => fn($q) => $q->orderBy('week_number', 'asc'), 'students.attendances']);
        $sessions = $group->attendanceSessions;
        $students = $group->students->sortBy('name');

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Attendance');

        $columns = ['#', 'Matrix Number', 'Name', 'Rate', 'Status'];
        foreach ($sessions as $session) {
            $columns[] = "Week {$session->week_number}";
        }
        $sheet->fromArray($columns, null, 'A1');
        $lastCol = Coordinate::stringFromColumnIndex(count($columns));
        $sheet->getStyle("A1:{$lastCol}1")->getFont()->setBold(true);
        $sheet->freezePane('A2');

        $rowNum = 2;
        foreach ($students->values() as $i => $student) {
            $row = [
                $i + 1,
                $student->matrix_number,
                $student->name,
                $student->attendance_rate . '%',
                $student->is_at_risk ? 'At-Risk' : 'Good Standing',
            ];

            foreach ($sessions as $session) {
                $attendance = $student->attendances->firstWhere('attendance_session_id', $session->id);
                $status = $attendance ? $attendance->status : 'absent';

                if (!$session->isImported()) {
                    $row[] = '–';
                } elseif ($status === 'present' || $status === 'late') {
                    $row[] = '✓';
                } else {
                    $row[] = 'X' . ($attendance && $attendance->reason ? " ({$attendance->reason})" : '');
                }
            }

            $sheet->fromArray($row, null, "A{$rowNum}");
            // Keep matrix numbers as text so Excel doesn't reformat them
            $sheet->setCellValueExplicit("B{$rowNum}", (string) $student->matrix_number, DataType::TYPE_STRING);

            if ($student->is_at_risk) {
                $sheet->getStyle("A{$rowNum}:{$lastCol}{$rowNum}")->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setRGB('FEF08A');
            }
            $rowNum++;
        }

        for ($c = 1; $c <= count($columns); $c++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setAutoSize(true);
        }

        $safeName = \Illuminate\Support\Str::slug($group->name, '_');

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, "{$safeName}_attendance.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-cache, must-revalidate',
        ]);
    }

    public function pdf(Group $group, Request $request)
    {
        abort_if($group->semester->user_id !== $request->user()->id, 403);
        
        $group->load(['attendanceSessions' => fn($q) => $q->orderBy('week_number', 'asc'), 'students.attendances']);
        
        $pdf = Pdf::loadView('groups.pdf', [
            'group' => $group,
            'sessions' => $group->attendanceSessions,
            'students' => $group->students->sortBy('name')->values()
        ])->setPaper('a4', 'landscape');
        
        $safeName = \Illuminate\Support\Str::slug($group->name, '_');
        return $pdf->download("{$safeName}_attendance.pdf");
    }
}
