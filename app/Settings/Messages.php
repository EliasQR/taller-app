<?php

declare(strict_types=1);

namespace TallerApp\Settings;

/**
 * Plantillas de los mensajes de WhatsApp. Se editan en Administración › Funcionamiento.
 * Huecos disponibles: {nombre} {vehiculo} {matricula} {taller} {importe}
 */
final class Messages
{
    /** clave => [cuándo se usa, texto por defecto] */
    public const TEMPLATES = [
        'wa_ready' => ['Vehículo terminado y listo para recoger', 'Hola {nombre}, tu {vehiculo} ({matricula}) ya está listo en {taller}. Importe: {importe}. ¡Te esperamos!'],
        'wa_quote' => ['Presupuesto pendiente de aprobar', 'Hola {nombre}, ya tenemos el presupuesto de tu {vehiculo} ({matricula}): {importe} con IVA. ¿Damos el visto bueno?'],
        'wa_parts' => ['Esperando piezas', 'Hola {nombre}, estamos esperando una pieza para tu {vehiculo} ({matricula}). Te avisamos en cuanto llegue.'],
        'wa_order' => ['Cualquier otro estado de la orden', 'Hola {nombre}, te escribimos de {taller} sobre tu {vehiculo} ({matricula}).'],
        'wa_client' => ['Desde la ficha del cliente', 'Hola {nombre}, te escribimos de {taller}. '],
    ];

    public const PLACEHOLDERS = [
        '{nombre}' => 'Nombre del cliente',
        '{vehiculo}' => 'Marca y modelo',
        '{matricula}' => 'Matrícula',
        '{taller}' => 'Nombre del taller',
        '{importe}' => 'Total con IVA de la orden',
    ];

    public static function template(string $key): string
    {
        return Settings::get($key, self::TEMPLATES[$key][1] ?? '');
    }

    /** @param array{nombre?:string, vehiculo?:string, matricula?:string, importe?:string} $vars */
    public static function render(string $key, array $vars): string
    {
        $vars += ['taller' => Settings::get('workshop_name', 'el taller')];
        $replace = [];
        foreach (array_keys(self::PLACEHOLDERS) as $placeholder) {
            $replace[$placeholder] = (string) ($vars[trim($placeholder, '{}')] ?? '');
        }

        return strtr(self::template($key), $replace);
    }

    /** Plantilla de WhatsApp que corresponde al estado de una orden. */
    public static function keyForStatus(string $statusCode): string
    {
        return match ($statusCode) {
            'finished' => 'wa_ready',
            'awaiting_approval', 'quotation' => 'wa_quote',
            'awaiting_parts' => 'wa_parts',
            default => 'wa_order',
        };
    }

    private function __construct()
    {
    }
}
