<?php
/**
 * Genera los sonidos de aviso (WAV) de public/assets/sounds/.
 * Son sonidos sintetizados aquí mismo: no proceden de ningún sitio y no tienen derechos de autor.
 *
 * Uso:
 *   C:\xampp\php\php.exe C:\xampp\htdocs\taller-app\bin\generate-sounds.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

use TallerApp\Notifications\SoundCatalog;

const SR = 32000; // muestras por segundo

/** Buffer de audio en coma flotante. */
final class Track
{
    /** @var array<int,float> */
    public array $s;

    public function __construct(float $seconds)
    {
        $this->s = array_fill(0, (int) ceil($seconds * SR), 0.0);
    }

    /**
     * Añade una nota.
     * @param string $type sine | square | triangle | bell | marimba
     * @param float $decay segundos que tarda en caer a ~37 % (grande = sostenida)
     */
    public function note(float $start, float $freq, float $dur, string $type = 'sine', float $decay = 0.3, float $amp = 1.0): self
    {
        $partials = match ($type) {
            'bell' => [[1, 1.0, 1.0], [2.0, 0.55, 0.7], [2.76, 0.4, 0.5], [5.4, 0.25, 0.3], [8.93, 0.12, 0.2]],
            'marimba' => [[1, 1.0, 1.0], [4.0, 0.28, 0.35], [9.2, 0.08, 0.15]],
            'square' => [[1, 1.0, 1.0], [3, 1 / 3, 1.0], [5, 1 / 5, 1.0], [7, 1 / 7, 1.0]],
            'triangle' => [[1, 1.0, 1.0], [3, -1 / 9, 1.0], [5, 1 / 25, 1.0]],
            default => [[1, 1.0, 1.0]],
        };
        $first = (int) round($start * SR);
        $count = (int) round($dur * SR);
        for ($i = 0; $i < $count && $first + $i < count($this->s); $i++) {
            $t = $i / SR;
            $value = 0.0;
            foreach ($partials as [$ratio, $gain, $decayFactor]) {
                if ($freq * $ratio >= SR / 2) {
                    continue;
                }
                $value += $gain * exp(-$t / ($decay * $decayFactor)) * sin(2 * M_PI * $freq * $ratio * $t);
            }
            $this->s[$first + $i] += $amp * $value * self::edges($t, $dur);
        }

        return $this;
    }

    /** Barrido de frecuencia (sirenas, gotas, burbujas). */
    public function sweep(float $start, float $dur, float $from, float $to, string $type = 'sine', float $decay = 10.0, float $amp = 1.0): self
    {
        $first = (int) round($start * SR);
        $count = (int) round($dur * SR);
        $phase = 0.0;
        for ($i = 0; $i < $count && $first + $i < count($this->s); $i++) {
            $t = $i / SR;
            $freq = $from + ($to - $from) * ($t / $dur);
            $phase += 2 * M_PI * $freq / SR;
            $wave = $type === 'triangle' ? (2 / M_PI) * asin(sin($phase)) : sin($phase);
            $this->s[$first + $i] += $amp * $wave * exp(-$t / $decay) * self::edges($t, $dur);
        }

        return $this;
    }

    /** Subida de 5 ms y bajada de 15 ms para evitar chasquidos. */
    private static function edges(float $t, float $dur): float
    {
        return min(1.0, $t / 0.005, max(0.0, ($dur - $t) / 0.015));
    }

    /** Escribe un WAV PCM de 16 bits, mono, normalizado al pico indicado (0–1). */
    public function save(string $file, float $peak = 0.9): int
    {
        $max = max(array_map('abs', $this->s)) ?: 1.0;
        $data = '';
        foreach ($this->s as $sample) {
            $data .= pack('v', (int) round($sample / $max * $peak * 32767) & 0xFFFF);
        }
        $header = 'RIFF' . pack('V', 36 + strlen($data)) . 'WAVE'
            . 'fmt ' . pack('VvvVVvv', 16, 1, 1, SR, SR * 2, 2, 16)
            . 'data' . pack('V', strlen($data));
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0777, true);
        }
        file_put_contents($file, $header . $data);

        return strlen($header . $data);
    }
}

// Notas (Hz)
const C5 = 523.25, D5 = 587.33, E5 = 659.25, G5 = 783.99, C6 = 1046.5, D6 = 1174.66, E6 = 1318.51, G6 = 1567.98, C7 = 2093.0, E7 = 2637.02;

/** Definición de cada sonido: [duración total, función que lo dibuja, pico]. */
$sounds = [
    'campanas/recepcion' => [1.5, fn (Track $t) => $t->note(0, E6, 1.5, 'bell', 0.45), 0.92],
    'campanas/campanilla' => [1.5, fn (Track $t) => $t->note(0, G6, 1.3, 'bell', 0.35)->note(0.13, C7, 1.35, 'bell', 0.35, 0.8), 0.92],
    'campanas/triangulo' => [1.8, fn (Track $t) => $t->note(0, E7, 1.8, 'sine', 0.7)->note(0, E7 * 2.4, 1.0, 'sine', 0.3, 0.25), 0.85],
    'campanas/iglesia' => [2.4, fn (Track $t) => $t->note(0, G5 / 2, 1.6, 'bell', 0.8)->note(0.75, G5 / 2, 1.6, 'bell', 0.8, 0.85), 0.95],

    'pitidos/corto' => [0.25, fn (Track $t) => $t->note(0, 1000, 0.2, 'square', 5), 0.8],
    'pitidos/doble' => [0.4, fn (Track $t) => $t->note(0, 880, 0.13, 'square', 5)->note(0.2, 880, 0.13, 'square', 5), 0.8],
    'pitidos/triple' => [0.45, fn (Track $t) => $t->note(0, 1200, 0.08, 'square', 5)->note(0.14, 1200, 0.08, 'square', 5)->note(0.28, 1200, 0.08, 'square', 5), 0.8],
    'pitidos/digital' => [0.6, fn (Track $t) => $t->note(0, G6, 0.07, 'square', 5)->note(0.09, C7, 0.1, 'square', 5)->note(0.3, G6, 0.07, 'square', 5)->note(0.39, C7, 0.1, 'square', 5), 0.75],

    'melodias/ascendente' => [1.1, fn (Track $t) => $t->note(0, C5, 0.6, 'marimba', 0.25)->note(0.11, E5, 0.6, 'marimba', 0.25)->note(0.22, G5, 0.6, 'marimba', 0.25)->note(0.33, C6, 0.75, 'marimba', 0.3), 0.92],
    'melodias/alegre' => [1.1, fn (Track $t) => $t->note(0, G5, 0.4, 'marimba', 0.2)->note(0.09, C6, 0.4, 'marimba', 0.2)->note(0.18, E6, 0.4, 'marimba', 0.2)->note(0.3, C6, 0.4, 'marimba', 0.2)->note(0.42, G6, 0.65, 'marimba', 0.28), 0.92],
    'melodias/ding-dong' => [1.5, fn (Track $t) => $t->note(0, E5, 0.9, 'triangle', 0.5)->note(0.45, C5, 1.05, 'triangle', 0.6), 0.92],
    'melodias/xilofono' => [1.1, fn (Track $t) => $t->note(0, E6, 0.35, 'marimba', 0.15)->note(0.1, D6, 0.35, 'marimba', 0.15)->note(0.2, C6, 0.35, 'marimba', 0.15)->note(0.3, D6, 0.35, 'marimba', 0.15)->note(0.4, E6, 0.6, 'marimba', 0.25), 0.92],

    'alarmas/sirena' => [2.0, fn (Track $t) => $t->sweep(0, 0.5, 600, 1300, 'triangle')->sweep(0.5, 0.5, 1300, 600, 'triangle')->sweep(1.0, 0.5, 600, 1300, 'triangle')->sweep(1.5, 0.5, 1300, 600, 'triangle'), 0.85],
    'alarmas/clasica' => [1.0, function (Track $t) { for ($i = 0; $i < 8; $i++) { $t->note($i * 0.125, $i % 2 ? 1000 : 800, 0.12, 'square', 5); } }, 0.8],
    'alarmas/urgente' => [1.0, function (Track $t) { for ($i = 0; $i < 8; $i++) { $t->note($i * 0.12, 1400, 0.06, 'square', 5); } }, 0.8],

    // Taller: claxon de dos tonos (pi-piii), martillo sobre metal y timbre eléctrico de campana.
    'taller/claxon' => [0.9, fn (Track $t) => $t->note(0, 415, 0.22, 'square', 5)->note(0, 523, 0.22, 'square', 5, 0.8)
        ->note(0.32, 415, 0.5, 'square', 5)->note(0.32, 523, 0.5, 'square', 5, 0.8), 0.85],
    'taller/metal' => [0.9, fn (Track $t) => $t->note(0, 1830, 0.5, 'bell', 0.09)->note(0, 2950, 0.4, 'bell', 0.06, 0.6)
        ->note(0.3, 1830, 0.55, 'bell', 0.1)->note(0.3, 2950, 0.45, 'bell', 0.07, 0.6), 0.9],
    'taller/timbre' => [1.3, function (Track $t) { for ($i = 0; $i < 28; $i++) { $t->note($i * 0.038, 1320, 0.3, 'bell', 0.04, 0.8); } }, 0.9],

    // Teléfono: martillo entre dos campanas (~25 golpes por segundo), dos timbrazos.
    'telefono/clasico' => [2.0, function (Track $t) {
        foreach ([0, 1.05] as $start) {
            for ($i = 0; $i < 20; $i++) {
                $t->note($start + $i * 0.04, $i % 2 ? 1175 : 1397, 0.25, 'bell', 0.05, 0.9);
            }
        }
    }, 0.9],
    'telefono/oficina' => [1.4, function (Track $t) {
        foreach ([0, 0.75] as $start) {
            for ($i = 0; $i < 10; $i++) {
                $t->note($start + $i * 0.05, $i % 2 ? 1250 : 1000, 0.05, 'triangle', 5);
            }
        }
    }, 0.8],
    'telefono/trino' => [1.2, function (Track $t) {
        foreach ([0, 0.6] as $start) {
            for ($i = 0; $i < 9; $i++) {
                $t->note($start + $i * 0.05, $i % 2 ? 1800 : 1400, 0.05, 'sine', 5);
            }
        }
    }, 0.8],

    'suaves/gota' => [0.4, fn (Track $t) => $t->sweep(0, 0.12, 1400, 450, 'sine', 0.06)->sweep(0.17, 0.1, 1200, 500, 'sine', 0.05, 0.3), 0.8],
    'suaves/burbuja' => [0.35, fn (Track $t) => $t->sweep(0, 0.1, 350, 900, 'sine', 0.07)->sweep(0.12, 0.1, 450, 1100, 'sine', 0.07, 0.8), 0.8],
    'suaves/tono' => [0.6, fn (Track $t) => $t->note(0, E5, 0.55, 'sine', 0.25), 0.8],
    'suaves/clic' => [0.15, fn (Track $t) => $t->note(0, 1800, 0.04, 'sine', 0.012)->note(0.06, 2400, 0.04, 'sine', 0.012, 0.7), 0.75],
];

// Comprueba que cada sonido del catálogo tiene definición.
foreach (SoundCatalog::CATEGORIES as $category => $info) {
    foreach (array_keys($info['sounds']) as $code) {
        if (!isset($sounds["{$category}/{$code}"])) {
            fwrite(STDERR, "Falta la definición de {$category}/{$code}\n");
            exit(1);
        }
    }
}

$dir = dirname(__DIR__) . '/public/assets/sounds/';
$total = 0;
foreach ($sounds as $name => [$seconds, $draw, $peak]) {
    $track = new Track($seconds);
    $draw($track);
    $bytes = $track->save($dir . $name . '.wav', $peak);
    $total += $bytes;
    printf("%-24s %5.1f KB\n", $name, $bytes / 1024);
}
printf("%d sonidos, %.0f KB en total\n", count($sounds), $total / 1024);
