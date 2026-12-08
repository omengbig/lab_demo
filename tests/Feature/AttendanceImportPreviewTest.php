<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Semester;
use App\Models\User;
use App\Services\PdfAttendanceParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AttendanceImportPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_reads_week_and_date_from_sample_pdf()
    {
        $samplePdf = base_path('sample/sample data.pdf');
        if (!file_exists($samplePdf)) {
            $this->markTestSkipped('sample/sample data.pdf not present (sample files are git-ignored)');
        }

        $user = User::factory()->create();
        $group = Group::create([
            'semester_id' => Semester::create(['name' => 'S', 'user_id' => $user->id])->id,
            'name' => 'G01',
        ]);

        $this->actingAs($user)
            ->postJson(route('groups.import.preview', $group), [
                'pdf_file' => new UploadedFile($samplePdf, 'sample data.pdf', 'application/pdf', null, true),
            ])
            ->assertOk()
            ->assertExactJson(['week_number' => 10, 'session_date' => '2026-12-01']);
    }

    public function test_extract_session_info_handles_formats_and_missing_values()
    {
        $parser = new PdfAttendanceParser();

        $this->assertSame(
            ['week_number' => 3, 'session_date' => '2026-09-15'],
            $parser->extractSessionInfo("QR Attendance List for X - WEEK 3 (Lab)\nDate: 15/09/2026 Time: 4:00 PM")
        );
        $this->assertSame(
            ['week_number' => null, 'session_date' => null],
            $parser->extractSessionInfo("1 108560 SOMEONE\t15:56:02 17:47:43")
        );
        // Invalid calendar date is rejected rather than rolled over
        $this->assertNull($parser->extractSessionInfo('Week 2 Date:2026-02-31')['session_date']);
    }
}
