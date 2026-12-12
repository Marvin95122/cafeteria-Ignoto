<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\EnsureActiveAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\Support\CreatesSaleFixtures;
use Tests\TestCase;

class InactiveAccountSessionTest extends TestCase
{
    use CreatesSaleFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['session.driver' => 'database']);
    }

    #[DataProvider('protectedScreens')]
    public function test_deactivating_an_authenticated_account_ends_its_web_session(string $role, string $route): void
    {
        $session = $this->deactivateAfterLogin($role);

        $this->withBrowserSession($session['cookie'])->get(route($route))
            ->assertRedirectToRoute('login')
            ->assertSessionHasErrors(['email' => 'Esta cuenta está desactivada. Contacta a un administrador.']);

        $this->assertSessionRevoked($session);
    }

    public static function protectedScreens(): array
    {
        return [
            'POS de empleado' => ['empleado', 'pos.index'],
            'dashboard de empleado' => ['empleado', 'dashboard'],
            'perfil de gerente' => ['gerente', 'profile.edit'],
            'inventario de gerente' => ['gerente', 'inventory_movements.index'],
            'caja de gerente' => ['gerente', 'cash_registers.index'],
            'clientes VIP de gerente' => ['gerente', 'vip.index'],
            'empleados de administrador' => ['admin', 'employees.index'],
            'reportes de administrador' => ['admin', 'reports.index'],
            'confirmación de contraseña' => ['admin', 'password.confirm'],
        ];
    }

    public function test_a_previously_authenticated_employee_cannot_charge_after_deactivation(): void
    {
        $this->createSaleFixtures();
        $ingredient = $this->ingredient('Café', 100);
        $product = $this->recipeProduct('Espresso', [$ingredient->id => 10]);
        $customer = $this->customer();
        $session = $this->deactivateAfterLogin('empleado');

        $sale = [
            'payment_method' => 'puntos',
            'customer_id' => $customer->id,
            'items' => [$this->line($product)],
        ];

        $this->withBrowserSession($session['cookie'])->postJson(route('pos.store'), $sale)
            ->assertForbidden()
            ->assertJsonPath('message', 'Esta cuenta está desactivada. Contacta a un administrador.');

        $this->assertSessionRevoked($session);
        $this->assertNoSale();
        $this->assertDatabaseCount('vip_point_movements', 0);
        $this->assertDecimalSame(100, $ingredient->fresh()->current_quantity);
        $this->assertSame(30, $customer->fresh()->points);

        $session['user']->update(['active' => true]);

        $this->withBrowserSession($session['cookie'])->postJson(route('pos.store'), $sale)
            ->assertUnauthorized();
        $this->assertNoSale();
        $this->assertDatabaseCount('vip_point_movements', 0);
    }

    public function test_role_middleware_rejects_an_inactive_session_independently(): void
    {
        $session = $this->deactivateAfterLogin('gerente');
        $this->withoutMiddleware(EnsureActiveAccount::class);

        $this->withBrowserSession($session['cookie'])->getJson(route('cash_registers.index'))
            ->assertForbidden()
            ->assertJsonPath('message', 'No tienes permiso para acceder a esta pantalla.');
    }

    public function test_an_active_account_can_access_its_modules_and_process_a_sale(): void
    {
        $this->createSaleFixtures();
        $ingredient = $this->ingredient('Café', 100);
        $product = $this->recipeProduct('Espresso', [$ingredient->id => 10]);
        $customer = $this->customer();
        $session = $this->loginAsRole('gerente');

        $this->withBrowserSession($session['cookie'])->get(route('pos.index'))->assertOk();
        $this->withBrowserSession($session['cookie'])->get(route('cash_registers.index'))->assertOk();

        $this->withBrowserSession($session['cookie'])->postJson(route('pos.store'), [
            'payment_method' => 'puntos',
            'customer_id' => $customer->id,
            'items' => [$this->line($product)],
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertAuthenticatedAs($session['user'], 'web');
        $this->assertDatabaseHas('orders', ['user_id' => $session['user']->id, 'status' => 'completado']);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertDatabaseCount('vip_point_movements', 1);
        $this->assertDecimalSame(90, $ingredient->fresh()->current_quantity);
        $this->assertSame(20, $customer->fresh()->points);
    }

    /** @return array{user: User, cookie: Cookie, id: string, csrf: string} */
    private function deactivateAfterLogin(string $role): array
    {
        $admin = $this->loginAsRole('admin');
        $session = $this->loginAsRole($role);

        $this->withBrowserSession($admin['cookie'])->delete(route('employees.destroy', $session['user']))
            ->assertRedirectToRoute('employees.index');

        $this->assertFalse($session['user']->fresh()->active);

        return $session;
    }

    /** @return array{user: User, cookie: Cookie, id: string, csrf: string} */
    private function loginAsRole(string $role): array
    {
        $password = Str::random(32);
        $user = User::factory()->create(['role' => $role, 'password' => $password]);
        $response = $this->withBrowserSession()->post(route('login'), [
            'email' => $user->email,
            'password' => $password,
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user, 'web');
        $session = $this->app['session']->driver();
        $cookie = $response->getCookie(config('session.cookie'), decrypt: false);
        $this->assertNotNull($cookie);
        $this->assertDatabaseHas('sessions', ['id' => $session->getId(), 'user_id' => $user->id]);

        return ['user' => $user, 'cookie' => $cookie, 'id' => $session->getId(), 'csrf' => $session->token()];
    }

    private function withBrowserSession(?Cookie $cookie = null): static
    {
        // Cada navegador de prueba debe cargar su propia sesión desde la cookie.
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('auth.driver');
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->app->forgetInstance('redirect');
        $this->unencryptedCookies = $cookie === null ? [] : [$cookie->getName() => $cookie->getValue()];

        return $this->withCredentials();
    }

    private function assertSessionRevoked(array $previous): void
    {
        $this->assertGuest('web');
        $this->assertDatabaseMissing('sessions', ['id' => $previous['id']]);

        $session = $this->app['session']->driver();
        $this->assertNotSame($previous['id'], $session->getId());
        $this->assertNotSame($previous['csrf'], $session->token());
    }
}
