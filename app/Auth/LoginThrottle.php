<?php

declare(strict_types=1);

namespace TallerApp\Auth;

final class LoginThrottle
{
    private const MAX_ATTEMPTS = 5;
    private const WINDOW_SECONDS = 900;

    public static function isBlocked(): bool
    {
        Session::start();
        self::discardExpiredAttempts();

        return count($_SESSION['login_attempts'] ?? []) >= self::MAX_ATTEMPTS;
    }

    public static function recordFailure(): void
    {
        Session::start();
        self::discardExpiredAttempts();
        $_SESSION['login_attempts'][] = time();
    }

    public static function clear(): void
    {
        Session::start();
        unset($_SESSION['login_attempts']);
    }

    private static function discardExpiredAttempts(): void
    {
        $cutoff = time() - self::WINDOW_SECONDS;
        $attempts = $_SESSION['login_attempts'] ?? [];

        $_SESSION['login_attempts'] = array_values(array_filter(
            $attempts,
            static fn (mixed $attempt): bool => is_int($attempt) && $attempt > $cutoff,
        ));
    }

    private function __construct()
    {
    }
}
