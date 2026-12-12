<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use InvalidArgumentException;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('ignoto.admin.email');
        $password = config('ignoto.admin.password');

        $missingEmail = $email === null || $email === '';
        $missingPassword = $password === null || $password === '';

        if ($missingEmail && $missingPassword) {
            if (app()->environment('production')) {
                throw new InvalidArgumentException(
                    'Configura las credenciales del administrador inicial.'
                );
            }

            $this->command?->warn(
                'Se omitió la creación del administrador inicial: faltan las credenciales.'
            );

            return;
        }

        if (
            ! is_string($email)
            || ! filter_var(trim($email), FILTER_VALIDATE_EMAIL)
            || ! is_string($password)
            || mb_strlen($password) < 12
        ) {
            throw new InvalidArgumentException(
                'Se requiere un correo válido y una contraseña de al menos 12 caracteres.'
            );
        }

        $email = mb_strtolower(trim($email));

        $existing = User::query()
            ->where('email', $email)
            ->first();

        if ($existing !== null) {
            if ($existing->role !== 'admin' || ! $existing->active) {
                throw new InvalidArgumentException(
                    'El correo ya pertenece a una cuenta que no es un administrador activo.'
                );
            }

            $this->command?->info(
                'El administrador inicial ya existe. No se realizaron cambios.'
            );

            return;
        }

        User::create([
            'name' => 'Administrador',
            'email' => $email,
            'password' => $password,
            'role' => 'admin',
            'active' => true,
        ]);

        $this->command?->info(
            'Administrador inicial creado correctamente.'
        );
    }
}
