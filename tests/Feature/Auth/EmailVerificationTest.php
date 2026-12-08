<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_verification_screen_can_be_rendered(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get('/verify-email');

        $response->assertStatus(200);
    }

    // The app verifies with a 6-digit code instead of Laravel's signed link.
    public function test_email_can_be_verified_with_correct_code(): void
    {
        $user = User::factory()->unverified()->create(['verification_code' => '123456']);

        Event::fake();

        $response = $this->actingAs($user)->post(route('verification.verify.code'), ['code' => '123456']);

        Event::assertDispatched(Verified::class);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertNull($user->fresh()->verification_code);
        $response->assertRedirect(route('dashboard', absolute: false).'?verified=1');
    }

    public function test_email_is_not_verified_with_wrong_code(): void
    {
        $user = User::factory()->unverified()->create(['verification_code' => '123456']);

        Event::fake();

        $this->actingAs($user)
            ->from('/verify-email')
            ->post(route('verification.verify.code'), ['code' => '654321'])
            ->assertRedirect('/verify-email')
            ->assertSessionHasErrors('code');

        Event::assertNotDispatched(Verified::class);
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_email_is_not_verified_with_invalid_hash(): void
    {
        $user = User::factory()->unverified()->create();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1('wrong-email')]
        );

        $this->actingAs($user)->get($verificationUrl);

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }
}
