<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PasswordConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirm_password_screen_can_be_rendered(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/confirm-password');

        $response->assertOk()
            ->assertViewIs('auth.confirm-password')
            ->assertSee('name="_token"', false)
            ->assertSee(route('password.confirm'));
    }

    public function test_password_can_be_confirmed(): void
    {
        $password = Str::random(32);
        $user = User::factory()->create(['password' => $password]);

        $response = $this->actingAs($user)->post('/confirm-password', [
            'password' => $password,
        ]);

        $response->assertRedirect(route('dashboard', absolute: false))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('auth.password_confirmed_at');
    }

    public function test_password_is_not_confirmed_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/confirm-password', [
            'password' => Str::random(32),
        ]);

        $response->assertSessionHasErrors('password')->assertSessionMissing('auth.password_confirmed_at');
    }
}
