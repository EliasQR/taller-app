<?php

declare(strict_types=1);

namespace TallerApp\Notifications;

/**
 * Sonidos de aviso, agrupados por tipo como los tonos de un móvil.
 * Los archivos están en public/assets/sounds/<tipo>/<sonido>.wav y se generan con
 * bin/generate-sounds.php (sintetizados: sin derechos de autor).
 */
final class SoundCatalog
{
    public const DEFAULT = 'campanas/recepcion';

    public const CATEGORIES = [
        'campanas' => ['label' => 'Campanas', 'sounds' => [
            'recepcion' => 'Timbre de recepción',
            'campanilla' => 'Campanilla',
            'triangulo' => 'Triángulo',
            'iglesia' => 'Campana grave',
        ]],
        'pitidos' => ['label' => 'Pitidos', 'sounds' => [
            'corto' => 'Pitido corto',
            'doble' => 'Doble pitido',
            'triple' => 'Triple pitido',
            'digital' => 'Digital',
        ]],
        'melodias' => ['label' => 'Melodías', 'sounds' => [
            'ascendente' => 'Ascendente',
            'alegre' => 'Alegre',
            'ding-dong' => 'Ding-dong',
            'xilofono' => 'Xilófono',
        ]],
        'alarmas' => ['label' => 'Alarmas', 'sounds' => [
            'sirena' => 'Sirena',
            'clasica' => 'Alarma clásica',
            'urgente' => 'Urgente',
        ]],
        'taller' => ['label' => 'Taller', 'sounds' => [
            'claxon' => 'Claxon',
            'metal' => 'Golpe metálico',
            'timbre' => 'Timbre eléctrico',
        ]],
        'telefono' => ['label' => 'Teléfono clásico', 'sounds' => [
            'clasico' => 'Riiing clásico',
            'oficina' => 'Teléfono de oficina',
            'trino' => 'Trino',
        ]],
        'suaves' => ['label' => 'Suaves', 'sounds' => [
            'gota' => 'Gota',
            'burbuja' => 'Burbuja',
            'tono' => 'Tono suave',
            'clic' => 'Clic',
        ]],
    ];

    /** ¿Es un valor válido? 'none' o 'tipo/sonido' del catálogo. */
    public static function isValid(string $value): bool
    {
        if ($value === 'none') {
            return true;
        }
        [$category, $sound] = array_pad(explode('/', $value, 2), 2, '');

        return isset(self::CATEGORIES[$category]['sounds'][$sound]);
    }

    public static function url(string $value): string
    {
        return $value === 'none' || !self::isValid($value) ? '' : url('assets/sounds/' . $value . '.wav');
    }

    /** Catálogo para el selector de la página de configuración (tipo => [label, sounds => [código => [label, url]]]). */
    public static function forJs(): array
    {
        $out = [];
        foreach (self::CATEGORIES as $category => $info) {
            $sounds = [];
            foreach ($info['sounds'] as $code => $label) {
                $sounds[$code] = ['label' => $label, 'url' => url("assets/sounds/{$category}/{$code}.wav")];
            }
            $out[$category] = ['label' => $info['label'], 'sounds' => $sounds];
        }

        return $out;
    }

    private function __construct()
    {
    }
}
