<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertOk()
            ->assertViewIs('auth.forgot-password')
            ->assertSee('name="_token"', false)
            ->assertSee(route('password.email'));
    }

    public function test_reset_password_link_can_be_requested(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $user->email])
            ->assertRedirectToRoute('password.request')
            ->assertSessionHas('status', __('passwords.sent'));

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        $notification = Notification::sent($user, ResetPassword::class)->sole();
        $this->get($notification->toMail($user)->actionUrl)
            ->assertOk()
            ->assertViewIs('auth.reset-password')
            ->assertSee(route('password.store'))
            ->assertSee($user->email)
            ->assertSee('name="token" value="'.$notification->token.'"', false);
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        $notification = Notification::sent($user, ResetPassword::class)->sole();
        $newPassword = Str::random(32);

        $this->post(route('password.store'), [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => $newPassword,
            'password_confirmation' => $newPassword,
        ])->assertSessionHasNoErrors()
            ->assertRedirectToRoute('login')
            ->assertSessionHas('status', __('passwords.reset'));

        $this->assertTrue(Hash::check($newPassword, $user->fresh()->password));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_expired_password_reset_link_does_not_change_the_password(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $originalHash = $user->password;

        $this->post(route('password.email'), ['email' => $user->email]);

        $notification = Notification::sent($user, ResetPassword::class)->sole();
        $this->travel(config('auth.passwords.users.expire') + 1)->minutes();
        $newPassword = Str::random(32);

        $this->from($notification->toMail($user)->actionUrl)
            ->post(route('password.store'), [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => $newPassword,
                'password_confirmation' => $newPassword,
            ])->assertSessionHasErrors(['email' => __('passwords.token')]);

        $this->assertSame($originalHash, $user->fresh()->password);
    }
}
