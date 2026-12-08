<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Models\Group;
use App\Models\Semester;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Mockery\MockInterface;
use Tests\TestCase;

class GroupAttendanceImportMergeTest extends TestCase
{
    use RefreshDatabase;

    public function test_second_pdf_for_same_date_merges_into_existing_session_without_duplicates()
    {
        $user = User::factory()->create();
        $semester = Semester::create(['name' => 'Sem 1', 'user_id' => $user->id]);
        $g01 = Group::create(['semester_id' => $semester->id, 'name' => 'G01']);

        $alice = Student::factory()->create(['group_id' => $g01->id, 'matrix_number' => '100001']); // in both PDFs
        $bob   = Student::factory()->create(['group_id' => $g01->id, 'matrix_number' => '100002']); // G01 PDF only
        $cara  = Student::factory()->create(['group_id' => $g01->id, 'matrix_number' => '100003']); // joined G02, no check-out
        $dan   = Student::factory()->create(['group_id' => $g01->id, 'matrix_number' => '100004']); // absent

        $g01Pdf = "1 100001 ALICE\t15:56:02 17:47:43\n2 100002 BOB\t15:56:03 17:47:51";
        $g02Pdf = "1 200001 G02 STUDENT\t15:56:02 17:47:43\n2 100003 CARA\t15:59:08\n3 100001 ALICE\t16:00:00 17:00:00";

        $this->mock(\App\Services\PdfAttendanceParser::class, function (MockInterface $mock) use ($g01Pdf, $g02Pdf) {
            $mock->shouldReceive('extractText')->andReturn($g01Pdf, $g02Pdf);
            $mock->shouldReceive('extractSessionInfo')->andReturn(['week_number' => null, 'session_date' => null]);
        });

        $upload = fn () => $this->actingAs($user)->post(route('groups.import.store', $g01), [
            'week_number' => 10,
            'session_date' => '2026-12-01',
            'pdf_file' => UploadedFile::fake()->create('attendance.pdf', 10, 'application/pdf'),
        ]);

        $upload()->assertSessionHas('success');
        $upload()->assertSessionHas('success', fn ($msg) => str_contains($msg, 'Merged') && str_contains($msg, '1 not in'));

        $this->assertSame(1, AttendanceSession::where('group_id', $g01->id)->count());
        $this->assertSame(3, Attendance::count());
        $this->assertSame(1, Attendance::where('student_id', $alice->id)->count());
        foreach ([$alice, $bob, $cara] as $s) {
            $this->assertDatabaseHas('attendances', ['student_id' => $s->id, 'status' => 'present']);
        }
        $this->assertDatabaseMissing('attendances', ['student_id' => $dan->id]);
    }
}
