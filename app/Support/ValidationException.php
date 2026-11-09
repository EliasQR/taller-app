<?php

declare(strict_types=1);

namespace TallerApp\Support;

use RuntimeException;

/** Errores de formulario, indexados por nombre de campo ('' para errores generales). */
final class ValidationException extends RuntimeException
{
    /** @param array<string,string> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(reset($errors) ?: 'Revisa los datos del formulario.');
    }

    public static function single(string $message, string $field = ''): self
    {
        return new self([$field => $message]);
    }
}
