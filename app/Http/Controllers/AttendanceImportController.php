<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\AttendanceSession;
use App\Services\AttendancePdfImporter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AttendanceImportController extends Controller
{
    public function create(\App\Models\Group $group)
    {
        return view('groups.import', compact('group'));
    }

    /**
     * Read week number and session date from an uploaded PDF so the import
     * form can pre-fill them. Nothing is saved.
     */
    public function preview(Request $request, \App\Models\Group $group, \App\Services\PdfAttendanceParser $parser)
    {
        $request->validate([
            'pdf_file' => 'required|file|mimes:pdf|max:5120',
        ]);

        try {
            $text = $parser->extractText($request->file('pdf_file')->getPathname());
        } catch (\Exception $e) {
            return response()->json(['message' => 'Could not read this PDF.'], 422);
        }

        return response()->json($parser->extractSessionInfo($text));
    }

    public function store(Request $request, \App\Models\Group $group, AttendancePdfImporter $importer)
    {
        $request->validate([
            'week_number' => 'required|integer|min:1|max:52',
            'session_date' => 'required|date',
            'pdf_file' => 'required|file|mimes:pdf|max:5120', // Max 5MB
        ]);

        try {
            [$isExisting, $result] = DB::transaction(function () use ($request, $group, $importer) {
                // Reuse this group's session for the date if one exists, so a second PDF
                // for the same day merges into it instead of creating a duplicate session.
                $session = AttendanceSession::firstOrNew([
                    'group_id' => $group->id,
                    'session_date' => $request->session_date,
                ]);
                $isExisting = $session->exists;
                if (!$isExisting) {
                    $session->created_by_user_id = auth()->id();
                }
                $session->week_number = $request->week_number;
                $session->save();

                return [$isExisting, $importer->import($session, $request->file('pdf_file')->getPathname())];
            });

            $message = ($isExisting ? 'Merged into the existing session for this date: ' : 'Attendance imported: ')
                . AttendancePdfImporter::summary($result);

            return redirect()->route('groups.show', $group)->with('success', $message);

        } catch (\Exception $e) {
            Log::error('Attendance Import Failed: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Import failed: ' . $e->getMessage());
        }
    }
}
