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

class AttendanceImportTest extends TestCase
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

    private function importRequest(array $overrides = []): array
    {
        return $overrides + [
            'week_number' => 1,
            'session_date' => '2024-01-01',
            'pdf_file' => UploadedFile::fake()->create('attendance.pdf', 10, 'application/pdf'),
        ];
    }

    public function test_unauthorized_users_redirected_to_login()
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get(route('groups.import', $this->group))->assertRedirect('/login');
        $this->post(route('groups.import.store', $this->group), $this->importRequest())->assertRedirect('/login');
    }

    public function test_uploading_invalid_corrupted_pdf_gracefully_fails()
    {
        // Parser is NOT mocked, so it throws its natural exception on a fake (empty) file
        $this->actingAs($this->user)
            ->post(route('groups.import.store', $this->group), $this->importRequest())
            ->assertSessionHas('error');

        // The session created before parsing is rolled back with the failed transaction
        $this->assertDatabaseCount('attendance_sessions', 0);
    }

    public function test_uploading_identical_pdf_twice_updates_instead_of_duplicating()
    {
        Student::factory()->create(['group_id' => $this->group->id, 'matrix_number' => '105285']);
        Student::factory()->create(['group_id' => $this->group->id, 'matrix_number' => '105286']);

        $this->mock(\App\Services\PdfAttendanceParser::class, function (MockInterface $mock) {
            $mock->shouldReceive('extractText')->andReturn("1 105285 MUHAMMAD SYAHMI BIN MASRA 09:59:44 11:54:33\n2 105286 JOHN DOE");
            $mock->shouldReceive('extractSessionInfo')->andReturn(['week_number' => 1, 'session_date' => '2024-01-01']);
        });

        $this->actingAs($this->user);
        $this->post(route('groups.import.store', $this->group), $this->importRequest())->assertSessionHas('success');
        $this->post(route('groups.import.store', $this->group), $this->importRequest())->assertSessionHas('success');

        $this->assertSame(1, AttendanceSession::count());
        $this->assertSame(2, Attendance::count());
        $this->assertSame(2, Attendance::where('status', 'present')->count());
        $this->assertTrue(AttendanceSession::sole()->isImported());
    }
}
