<?php

declare(strict_types=1);

namespace TallerApp\Support;

/** Lectura y validación sencilla de datos de formularios. */
final class Input
{
    /** @var array<string,string> */
    private array $errors = [];

    /** @param array<string,mixed> $data */
    public function __construct(private readonly array $data)
    {
    }

    public static function post(): self
    {
        return new self($_POST);
    }

    public function str(string $key, string $label = '', bool $required = false, int $max = 255): ?string
    {
        $value = trim((string) ($this->data[$key] ?? ''));
        if ($value === '') {
            if ($required) {
                $this->errors[$key] = ($label ?: 'Este campo') . ' es obligatorio.';
            }
            return null;
        }
        if (mb_strlen($value) > $max) {
            $this->errors[$key] = ($label ?: 'Este campo') . " admite como máximo {$max} caracteres.";
        }

        return $value;
    }

    public function email(string $key, string $label = 'Email', bool $required = false): ?string
    {
        $value = $this->str($key, $label, $required);
        if ($value !== null && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $this->errors[$key] = 'El email no es válido.';
        }

        return $value !== null ? mb_strtolower($value) : null;
    }

    public function int(string $key, string $label = '', bool $required = false, int $min = 0, ?int $max = null): ?int
    {
        $raw = trim((string) ($this->data[$key] ?? ''));
        $raw = str_replace(['.', ' '], '', $raw);
        if ($raw === '') {
            if ($required) {
                $this->errors[$key] = ($label ?: 'Este campo') . ' es obligatorio.';
            }
            return null;
        }
        if (!preg_match('/^-?\d+$/', $raw) || (int) $raw < $min || ($max !== null && (int) $raw > $max)) {
            $this->errors[$key] = ($label ?: 'Este campo') . ' debe ser un número entero válido.';
            return null;
        }

        return (int) $raw;
    }

    /** Acepta "1.234,56", "1234,56" o "1234.56". */
    public function decimal(string $key, string $label = '', bool $required = false, float $min = 0.0): ?float
    {
        $raw = trim((string) ($this->data[$key] ?? ''));
        if ($raw === '') {
            if ($required) {
                $this->errors[$key] = ($label ?: 'Este campo') . ' es obligatorio.';
            }
            return null;
        }
        if (str_contains($raw, ',')) {
            $raw = str_replace(['.', ','], ['', '.'], $raw);
        }
        if (!is_numeric($raw) || (float) $raw < $min) {
            $this->errors[$key] = ($label ?: 'Este campo') . ' debe ser un número válido' . ($min >= 0 ? ' (no negativo).' : '.');
            return null;
        }

        return round((float) $raw, 3);
    }

    public function date(string $key, string $label = '', bool $required = false): ?string
    {
        $value = $this->str($key, $label, $required);
        if ($value === null) {
            return null;
        }
        $d = \DateTime::createFromFormat('Y-m-d', $value);
        if (!$d || $d->format('Y-m-d') !== $value) {
            $this->errors[$key] = ($label ?: 'La fecha') . ' no es válida.';
            return null;
        }

        return $value;
    }

    public function dateTime(string $key, string $label = '', bool $required = false): ?string
    {
        $value = $this->str($key, $label, $required);
        if ($value === null) {
            return null;
        }
        $d = \DateTime::createFromFormat('Y-m-d\TH:i', $value);
        if (!$d) {
            $this->errors[$key] = ($label ?: 'La fecha') . ' no es válida.';
            return null;
        }

        return $d->format('Y-m-d H:i:00');
    }

    public function bool(string $key): bool
    {
        return !empty($this->data[$key]);
    }

    public function error(string $key, string $message): void
    {
        $this->errors[$key] = $message;
    }

    /** Lanza ValidationException si hubo errores. */
    public function check(): void
    {
        if ($this->errors) {
            throw new ValidationException($this->errors);
        }
    }
}
