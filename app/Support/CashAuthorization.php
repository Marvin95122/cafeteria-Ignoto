<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class CashAuthorization
{
    public static function requireActive(Request $request, bool $adminOnly = false): void
    {
        $user = $request->user();
        $roles = $adminOnly ? ['admin'] : ['admin', 'gerente'];
        abort_unless($user?->active && in_array($user->role, $roles, true), 403, 'No tienes permiso para realizar este cambio.');
    }

    public static function confirm(Request $request, array $rules = [], ?string $reasonField = null, bool $adminOnly = false): array
    {
        self::requireActive($request, $adminOnly);
        $rules['admin_password'] = 'required|string';
        $messages = ['admin_password.required' => 'Escribe tu contraseña para confirmar el cambio.'];
        if ($reasonField !== null) {
            $rules[$reasonField] = 'required|string|min:5|max:255';
            $messages[$reasonField.'.required'] = 'Escribe el motivo del cambio.';
            $messages[$reasonField.'.min'] = 'Escribe un motivo de al menos cinco caracteres.';
        }

        $data = $request->validate($rules, $messages);
        if (! Hash::check($data['admin_password'], $request->user()->password)) {
            throw ValidationException::withMessages(['admin_password' => 'La contraseña de confirmación es incorrecta.']);
        }
        unset($data['admin_password']);

        return $data;
    }
}
