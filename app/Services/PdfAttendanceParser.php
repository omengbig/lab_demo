<?php

namespace App\Services;

use Smalot\PdfParser\Parser;

class PdfAttendanceParser
{
    /**
     * Extract raw text from a given PDF file path.
     *
     * @param string $path
     * @return string
     */
    public function extractText(string $path): string
    {
        $parser = new Parser();
        $pdf = $parser->parseFile($path);

        return $pdf->getText();
    }

    /**
     * Read the week number and session date from the attendance PDF header, e.g.
     *   "QR Attendance List for TMF2034 LAB G01 DE - Week 10 (Extra Lab - NoSQL) ..."
     *   "Date:2026-12-01   Time: 4:00 PM ..."
     *
     * @return array{week_number: ?int, session_date: ?string} session_date as Y-m-d
     */
    public function extractSessionInfo(string $text): array
    {
        $week = null;
        if (preg_match('/\bWeek\s*(\d{1,2})\b/i', $text, $m)) {
            $week = (int) $m[1];
            if ($week < 1 || $week > 52) {
                $week = null;
            }
        }

        $date = null;
        if (preg_match('/\bDate\s*:?\s*(\d{4})-(\d{1,2})-(\d{1,2})/i', $text, $m)) {
            $date = $this->toDate((int) $m[1], (int) $m[2], (int) $m[3]);
        } elseif (preg_match('/\bDate\s*:?\s*(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4})/i', $text, $m)) {
            // Day-first (dd/mm/yyyy), as used in Malaysia
            $date = $this->toDate((int) $m[3], (int) $m[2], (int) $m[1]);
        }

        return ['week_number' => $week, 'session_date' => $date];
    }

    /** Y-m-d string, or null for impossible dates like 2026-02-31. */
    private function toDate(int $year, int $month, int $day): ?string
    {
        return checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }
}
