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

class AttendanceSessionManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Group $group;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->group = Group::create([
            'semester_id' => Semester::create(['name' => 'S', 'user_id' => $this->user->id])->id,
            'name' => 'G01',
        ]);
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->create('attendance.pdf', 10, 'application/pdf');
    }

    public function test_added_session_is_pending_and_does_not_affect_rate_until_pdf_uploaded()
    {
        $alice = Student::factory()->create(['group_id' => $this->group->id, 'matrix_number' => '100001']);
        $bob = Student::factory()->create(['group_id' => $this->group->id, 'matrix_number' => '100002']);

        $this->actingAs($this->user)
            ->post(route('sessions.store', $this->group), ['week_number' => 1, 'session_date' => '2026-09-01', 'created_by_user_id' => $this->user->id])
            ->assertSessionHas('success');

        $session = AttendanceSession::sole();
        $this->assertFalse($session->isImported());
        $this->assertSame(100.0, $alice->fresh()->attendance_rate);

        $this->get(route('groups.show', $this->group))->assertOk()->assertSee('Not imported');

        $this->mock(\App\Services\PdfAttendanceParser::class, function (MockInterface $mock) {
            $mock->shouldReceive('extractText')->andReturn("Week 1\nDate:2026-09-01\n1 100001 ALICE\t15:56:02");
            $mock->shouldReceive('extractSessionInfo')->andReturn(['week_number' => 1, 'session_date' => '2026-09-01', 'created_by_user_id' => $this->user->id]);
        });

        $this->post(route('sessions.upload', $session), ['pdf_file' => $this->pdf()])
            ->assertSessionHas('success', fn ($m) => str_contains($m, '1 student(s) marked present') && !str_contains($m, 'Note:'));

        $this->assertTrue($session->fresh()->isImported());
        $this->assertSame(100.0, $alice->fresh()->attendance_rate);
        $this->assertSame(0.0, $bob->fresh()->attendance_rate);
    }

    public function test_upload_warns_when_pdf_date_differs_from_session()
    {
        Student::factory()->create(['group_id' => $this->group->id, 'matrix_number' => '100001']);
        $session = $this->group->attendanceSessions()->create(['week_number' => 2, 'session_date' => '2026-09-08', 'created_by_user_id' => $this->user->id]);

        $this->mock(\App\Services\PdfAttendanceParser::class, function (MockInterface $mock) {
            $mock->shouldReceive('extractText')->andReturn('1 100001 ALICE');
            $mock->shouldReceive('extractSessionInfo')->andReturn(['week_number' => 3, 'session_date' => '2026-09-15']);
        });

        $this->actingAs($this->user)
            ->post(route('sessions.upload', $session), ['pdf_file' => $this->pdf()])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'PDF is dated 2026-09-15'));
    }

    public function test_failed_upload_leaves_session_unimported()
    {
        $session = $this->group->attendanceSessions()->create(['week_number' => 2, 'session_date' => '2026-09-08', 'created_by_user_id' => $this->user->id]);

        $this->mock(\App\Services\PdfAttendanceParser::class, function (MockInterface $mock) {
            $mock->shouldReceive('extractText')->andReturn('nothing useful here');
        });

        $this->actingAs($this->user)
            ->post(route('sessions.upload', $session), ['pdf_file' => $this->pdf()])
            ->assertSessionHas('error');

        $this->assertFalse($session->fresh()->isImported());
    }

    public function test_session_can_be_edited_but_not_to_a_date_already_used()
    {
        $s1 = $this->group->attendanceSessions()->create(['week_number' => 1, 'session_date' => '2026-09-01', 'created_by_user_id' => $this->user->id]);
        $this->group->attendanceSessions()->create(['week_number' => 2, 'session_date' => '2026-09-08', 'created_by_user_id' => $this->user->id]);

        $this->actingAs($this->user)
            ->put(route('sessions.update', $s1), ['week_number' => 5, 'session_date' => '2026-09-02'])
            ->assertSessionHas('success');
        $this->assertSame(5, (int) $s1->fresh()->week_number);

        $this->put(route('sessions.update', $s1), ['week_number' => 5, 'session_date' => '2026-09-08', 'created_by_user_id' => $this->user->id])
            ->assertSessionHasErrors('session_date');

        // Adding a session on a date that already has one is also rejected
        $this->post(route('sessions.store', $this->group), ['week_number' => 9, 'session_date' => '2026-09-08', 'created_by_user_id' => $this->user->id])
            ->assertSessionHasErrors('session_date');
    }

    public function test_session_delete_removes_its_attendance()
    {
        $student = Student::factory()->create(['group_id' => $this->group->id]);
        $session = $this->group->attendanceSessions()->create(['week_number' => 1, 'session_date' => '2026-09-01', 'imported_at' => now(), 'created_by_user_id' => $this->user->id]);
        Attendance::create(['student_id' => $student->id, 'attendance_session_id' => $session->id, 'status' => 'present']);

        $this->actingAs($this->user)->delete(route('sessions.destroy', $session))->assertSessionHas('success');

        $this->assertDatabaseCount('attendance_sessions', 0);
        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_other_users_cannot_manage_sessions()
    {
        $session = $this->group->attendanceSessions()->create(['week_number' => 1, 'session_date' => '2026-09-01', 'created_by_user_id' => $this->user->id]);
        $other = User::factory()->create();

        $this->actingAs($other)->delete(route('sessions.destroy', $session))->assertForbidden();
        $this->actingAs($other)->put(route('sessions.update', $session), ['week_number' => 2, 'session_date' => '2026-09-02'])->assertForbidden();
        $this->actingAs($other)->post(route('sessions.store', $this->group), ['week_number' => 2, 'session_date' => '2026-09-02'])->assertForbidden();
        $this->assertDatabaseCount('attendance_sessions', 1);
    }
}
