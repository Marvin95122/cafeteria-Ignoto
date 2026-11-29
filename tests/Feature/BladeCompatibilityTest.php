<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

class BladeCompatibilityTest extends TestCase
{
    public function test_all_blade_templates_cache_and_clear_in_an_isolated_directory(): void
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ignoto-blade-'.bin2hex(random_bytes(8));
        $originalCompiledDirectory = config('view.compiled');

        try {
            // El motor de vistas puede conservar un compilador resuelto antes del cambio.
            View::getEngineResolver()->resolve('blade');
            Blade::getFacadeRoot();

            File::makeDirectory($directory);
            config(['view.compiled' => $directory]);
            $this->forgetViewInstances();

            $this->assertSame(0, Artisan::call('view:clear'), Artisan::output());
            $this->assertSame(0, Artisan::call('view:cache'), Artisan::output());
            foreach (['auth/register', 'profile/partials/delete-user-form', 'layouts/navigation'] as $template) {
                $source = realpath(resource_path("views/{$template}.blade.php"));
                $this->assertFileExists(app('blade.compiler')->getCompiledPath($source));
            }
            $this->assertSame(0, Artisan::call('view:clear'), Artisan::output());
            $this->assertSame([], File::files($directory));
        } finally {
            config(['view.compiled' => $originalCompiledDirectory]);
            $this->forgetViewInstances();
            File::deleteDirectory($directory);
        }
    }

    public function test_blade_compatibility_components_preserve_slots_and_html_attributes(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-input-label for="code" value="Código" />
            <x-text-input id="code" type="number" min="0" name="code" disabled />
            <x-input-error :messages="['Dato inválido']" />
            <x-primary-button>Guardar</x-primary-button>
            <x-secondary-button>Volver</x-secondary-button>
            <x-nav-link href="/pos" :active="true">Caja</x-nav-link>
            <x-dropdown align="left" width="64">
                <x-slot:trigger>Opciones</x-slot:trigger>
                <x-slot:content><x-dropdown-link href="/pos">Abrir caja</x-dropdown-link></x-slot:content>
            </x-dropdown>
            BLADE);

        $this->assertStringContainsString('for="code"', $html);
        $this->assertStringContainsString('type="number"', $html);
        $this->assertStringContainsString('min="0"', $html);
        $this->assertStringContainsString('disabled', $html);
        $this->assertStringContainsString('Dato inválido', $html);
        $this->assertStringContainsString('type="submit"', $html);
        $this->assertStringContainsString('type="button"', $html);
        $this->assertStringContainsString('aria-current="page"', $html);
        $this->assertStringContainsString('Opciones', $html);
        $this->assertStringContainsString('Abrir caja', $html);
        $this->assertStringContainsString('w-64', $html);
    }

    private function forgetViewInstances(): void
    {
        foreach (['view', 'view.engine.resolver', 'blade.compiler'] as $service) {
            $this->app->forgetInstance($service);
            Facade::clearResolvedInstance($service);
        }
    }
}
