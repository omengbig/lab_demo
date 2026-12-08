<?php

namespace App\Http\Controllers;

use App\Models\AttendanceSession;
use App\Models\Group;
use App\Services\AttendancePdfImporter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class AttendanceSessionController extends Controller
{
    /** Add a session (week + date) to the grid without importing a PDF yet. */
    public function store(Request $request, Group $group)
    {
        abort_if($group->semester->user_id !== $request->user()->id, 403);

        $data = $request->validate($this->rules($group));

        $group->attendanceSessions()->create($data + ['created_by_user_id' => $request->user()->id]);

        return back()->with('success', "Week {$data['week_number']} session added. Upload its attendance PDF from the grid.");
    }

    /** Change a session's week number or date. */
    public function update(Request $request, AttendanceSession $session)
    {
        $group = $session->group;
        abort_if($group->semester->user_id !== $request->user()->id, 403);

        $data = $request->validate($this->rules($group, $session));
        $session->update($data);

        return back()->with('success', "Session updated to Week {$session->week_number}.");
    }

    /** Delete a session and all attendance records in it. */
    public function destroy(Request $request, AttendanceSession $session)
    {
        abort_if($session->group->semester->user_id !== $request->user()->id, 403);

        $week = $session->week_number;
        $session->delete(); // attendances cascade on delete

        return back()->with('success', "Week {$week} session and its attendance records were deleted.");
    }

    /** Upload and parse an attendance PDF into this existing session. */
    public function upload(Request $request, AttendanceSession $session, AttendancePdfImporter $importer)
    {
        abort_if($session->group->semester->user_id !== $request->user()->id, 403);

        $request->validate(['pdf_file' => 'required|file|mimes:pdf|max:5120']);

        try {
            $result = DB::transaction(
                fn () => $importer->import($session, $request->file('pdf_file')->getPathname())
            );
        } catch (\Exception $e) {
            Log::error('Session PDF Import Failed: ' . $e->getMessage());
            return back()->with('error', "Week {$session->week_number} import failed: " . $e->getMessage());
        }

        $message = "Week {$session->week_number}: " . AttendancePdfImporter::summary($result);

        // Warn (don't block) if the PDF looks like it belongs to a different day
        $pdfDate = $result['pdf_info']['session_date'];
        $sessionDate = \Carbon\Carbon::parse($session->session_date)->format('Y-m-d');
        if ($pdfDate && $pdfDate !== $sessionDate) {
            $message .= " Note: the PDF is dated {$pdfDate} but this session is {$sessionDate}.";
        }

        return back()->with('success', $message);
    }

    /** One session per group per date (matches how PDF imports merge). */
    private function rules(Group $group, ?AttendanceSession $ignore = null): array
    {
        $uniqueDate = Rule::unique('attendance_sessions', 'session_date')
            ->where('group_id', $group->id);
        if ($ignore) {
            $uniqueDate->ignore($ignore->id);
        }

        return [
            'week_number' => 'required|integer|min:1|max:52',
            'session_date' => ['required', 'date', $uniqueDate],
        ];
    }
}
