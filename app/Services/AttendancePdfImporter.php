<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\Student;

class AttendancePdfImporter
{
    public function __construct(private PdfAttendanceParser $parser)
    {
    }

    /**
     * Parse an attendance PDF and mark the listed students present in the given session.
     *
     * - Being listed means present, regardless of whether a check-out time was recorded.
     * - Only students in the session's group roster are recorded; others are skipped.
     * - One record per student per session: an existing record is overwritten, so a
     *   second PDF for the same session (e.g. students who joined another group's
     *   session) merges in without duplicates.
     * - Roster students never listed get no record and count as absent.
     *
     * Call inside a DB transaction. Throws \RuntimeException if nothing could be recorded.
     *
     * @return array{recorded: int, skipped: int, pdf_info: array{week_number: ?int, session_date: ?string}}
     */
    public function import(AttendanceSession $session, string $pdfPath): array
    {
        $text = $this->parser->extractText($pdfPath);

        $pattern = '/^(\d+)\s+([A-Za-z0-9]+)\s+(.*?)(?:\s+\d{2}:\d{2}:\d{2}){0,2}$/';
        $matchedRows = 0;
        $recorded = 0;
        $skipped = 0;

        foreach (explode("\n", $text) as $line) {
            if (!preg_match($pattern, trim($line), $matches)) {
                continue;
            }
            $matchedRows++;

            $student = Student::where('matrix_number', $matches[2])
                              ->where('group_id', $session->group_id)
                              ->first();

            if (!$student) {
                $skipped++;
                continue;
            }

            Attendance::updateOrCreate(
                ['student_id' => $student->id, 'attendance_session_id' => $session->id],
                ['status' => 'present']
            );
            $recorded++;
        }

        if ($matchedRows === 0) {
            throw new \RuntimeException('No valid attendance records found in the PDF. Please check the format.');
        }
        if ($recorded === 0) {
            $groupName = $session->group->name;
            throw new \RuntimeException("None of the {$matchedRows} students in the PDF are in {$groupName}'s roster.");
        }

        $session->imported_at = now();
        $session->save();

        return [
            'recorded' => $recorded,
            'skipped' => $skipped,
            'pdf_info' => $this->parser->extractSessionInfo($text),
        ];
    }

    /** One-line summary for flash messages. */
    public static function summary(array $result): string
    {
        return "{$result['recorded']} student(s) marked present"
            . ($result['skipped'] ? ", {$result['skipped']} not in this group's roster were skipped." : '.');
    }
}
