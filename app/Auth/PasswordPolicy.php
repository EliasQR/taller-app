<?php

declare(strict_types=1);

namespace TallerApp\Auth;

final class PasswordPolicy
{
    public const DESCRIPTION = 'Mínimo 12 caracteres, con mayúscula, minúscula, número y símbolo.';

    public static function isStrong(string $password): bool
    {
        return strlen($password) >= 12
            && preg_match('/[a-z]/', $password)
            && preg_match('/[A-Z]/', $password)
            && preg_match('/[0-9]/', $password)
            && preg_match('/[^a-zA-Z0-9]/', $password);
    }

    private function __construct()
    {
    }
}
