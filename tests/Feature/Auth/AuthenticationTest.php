<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertOk()->assertSee(route('password.request'))
            ->assertSee(asset('images/FondoLogin.jpg'))->assertSee(asset(config('ignoto.logo')));
        $this->assertFileExists(public_path('images/FondoLogin.jpg'));
        $this->assertFileExists(public_path(config('ignoto.logo')));
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $password = Str::random(32);
        $user = User::factory()->create(['password' => $password]);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => $password,
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => Str::random(32),
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }
}
