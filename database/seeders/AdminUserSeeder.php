<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use InvalidArgumentException;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('IGNOTO_ADMIN_EMAIL');
        $password = env('IGNOTO_ADMIN_PASSWORD');

        if ($email === null && $password === null) {
            $this->command?->warn('Omite el alta de administrador. Define IGNOTO_ADMIN_EMAIL e IGNOTO_ADMIN_PASSWORD en el entorno para crear una cuenta inicial.');

            return;
        }

        if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || ! is_string($password) || mb_strlen($password) < 12) {
            throw new InvalidArgumentException('Se requiere un correo válido y una contraseña de al menos 12 caracteres para la cuenta inicial.');
        }

        User::firstOrCreate(['email' => $email], [
            'name' => 'Administrador',
            'password' => $password,
            'role' => 'admin',
            'active' => true,
        ]);
    }
}
