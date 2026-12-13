<?php
/**
 * Jedno miejsce odczytu kluczy API i haseł.
 *
 * Kolejność: zmienna środowiskowa, potem plik trustedone-secrets.php
 * w katalogu głównym strony (poza repozytorium, zwraca tablicę NAZWA => wartość).
 * Plik PHP niczego nie wypisuje, więc otwarty w przeglądarce nie ujawnia kluczy.
 */

if (!function_exists('trustedone_secret')) {
    function trustedone_secret(string $name): ?string
    {
        $env = getenv($name);
        if ($env !== false && trim($env) !== '') {
            return trim($env);
        }

        static $secrets = null;
        if ($secrets === null) {
            $file = __DIR__ . '/trustedone-secrets.php';
            $loaded = is_file($file) ? include $file : [];
            $secrets = is_array($loaded) ? $loaded : [];
        }

        $value = isset($secrets[$name]) ? trim((string)$secrets[$name]) : '';
        return $value !== '' ? $value : null;
    }
}
