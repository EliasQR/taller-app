<?php

declare(strict_types=1);

$localConfigPath = __DIR__ . '/local.php';

if (!is_file($localConfigPath)) {
    throw new RuntimeException('Falta el archivo de configuración local: config/local.php');
}

$config = require $localConfigPath;

if (!is_array($config)) {
    throw new RuntimeException('La configuración local de base de datos no es válida.');
}

$requiredKeys = ['host', 'port', 'database', 'charset', 'username', 'password'];

foreach ($requiredKeys as $key) {
    if (!array_key_exists($key, $config)) {
        throw new RuntimeException(sprintf('Falta la clave de configuración de base de datos: %s', $key));
    }
}

return $config;
