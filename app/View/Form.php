<?php

declare(strict_types=1);

namespace TallerApp\View;

use TallerApp\Auth\Session;

/**
 * Campos de formulario con etiqueta y mensaje de error.
 * $errors es el array de ValidationException::errors (o []).
 */
final class Form
{
    public static function csrf(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . e(Session::csrfToken()) . '">';
    }

    public static function errorSummary(array $errors): string
    {
        if (!$errors) {
            return '';
        }
        // Se listan todos los mensajes: algunos errores (p. ej. stock insuficiente) no tienen un campo visible al lado.
        $messages = array_values(array_unique($errors));
        if (count($messages) === 1) {
            return '<div class="alert alert-error" role="alert">' . e($messages[0]) . '</div>';
        }
        $items = '';
        foreach ($messages as $message) {
            $items .= '<li>' . e($message) . '</li>';
        }

        return '<div class="alert alert-error" role="alert">Revisa estos puntos:<ul style="margin:6px 0 0;padding-left:20px">' . $items . '</ul></div>';
    }

    /** @param array<string,string|int|float|bool|null> $attrs */
    public static function input(string $name, string $label, mixed $value, array $errors = [], array $attrs = []): string
    {
        $attrs += ['type' => 'text'];
        $wide = !empty($attrs['wide']);
        unset($attrs['wide']);
        $hint = $attrs['hint'] ?? null;
        unset($attrs['hint']);

        return self::wrap($name, $label, $errors, '<input id="f-' . e($name) . '" name="' . e($name) . '" value="'
            . e($value === null ? '' : (string) $value) . '"' . self::attrs($attrs, isset($errors[$name])) . '>', $wide, $hint);
    }

    /** @param array<string|int,string> $options */
    public static function select(string $name, string $label, array $options, mixed $selected, array $errors = [], array $attrs = []): string
    {
        $wide = !empty($attrs['wide']);
        unset($attrs['wide']);
        $placeholder = $attrs['placeholder'] ?? null;
        unset($attrs['placeholder']);
        $html = '<select id="f-' . e($name) . '" name="' . e($name) . '"' . self::attrs($attrs, isset($errors[$name])) . '>';
        if ($placeholder !== null) {
            $html .= '<option value="">' . e((string) $placeholder) . '</option>';
        }
        foreach ($options as $value => $text) {
            $isSelected = (string) $value === (string) $selected ? ' selected' : '';
            $html .= '<option value="' . e((string) $value) . '"' . $isSelected . '>' . e($text) . '</option>';
        }

        return self::wrap($name, $label, $errors, $html . '</select>', $wide);
    }

    public static function textarea(string $name, string $label, mixed $value, array $errors = [], array $attrs = []): string
    {
        $attrs += ['rows' => 3];

        return self::wrap($name, $label, $errors, '<textarea id="f-' . e($name) . '" name="' . e($name) . '"'
            . self::attrs($attrs, isset($errors[$name])) . '>' . e((string) ($value ?? '')) . '</textarea>', true);
    }

    public static function checkbox(string $name, string $label, bool $checked, array $errors = []): string
    {
        $html = '<label class="check"><input type="checkbox" name="' . e($name) . '" value="1"' . ($checked ? ' checked' : '') . '> '
            . e($label) . '</label>';
        if (isset($errors[$name])) {
            $html .= '<span class="field-error">' . e($errors[$name]) . '</span>';
        }

        return '<div class="field field-wide">' . $html . '</div>';
    }

    private static function wrap(string $name, string $label, array $errors, string $control, bool $wide, ?string $hint = null): string
    {
        $html = '<div class="field' . ($wide ? ' field-wide' : '') . '"><label for="f-' . e($name) . '">' . e($label) . '</label>' . $control;
        if ($hint) {
            $html .= '<span class="hint">' . e($hint) . '</span>';
        }
        if (isset($errors[$name])) {
            $html .= '<span class="field-error">' . e($errors[$name]) . '</span>';
        }

        return $html . '</div>';
    }

    private static function attrs(array $attrs, bool $invalid): string
    {
        $html = $invalid ? ' aria-invalid="true"' : '';
        foreach ($attrs as $key => $value) {
            if ($value === false || $value === null) {
                continue;
            }
            $html .= $value === true ? ' ' . e((string) $key) : ' ' . e((string) $key) . '="' . e((string) $value) . '"';
        }

        return $html;
    }

    private function __construct()
    {
    }
}
