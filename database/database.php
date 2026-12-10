<?php

/**
 * Membaca konfigurasi dari file .env di folder utama project.
 * Variabel environment dari server tetap diprioritaskan jika sudah tersedia.
 */
function loadEnvFile(string $path): void
{
    if (!is_readable($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    foreach ($lines as $line) {
        $line = trim($line);

        // Abaikan komentar dan baris yang tidak memiliki tanda "=".
        if ($line === '' || strpos($line, '#') === 0 || strpos($line, '=') === false) {
            continue;
        }

        [$name, $value] = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value);

        if ($name === '' || getenv($name) !== false) {
            continue;
        }

        // Hilangkan tanda kutip pembungkus jika ada.
        if (
            (substr($value, 0, 1) === '"' && substr($value, -1) === '"') ||
            (substr($value, 0, 1) === "'" && substr($value, -1) === "'")
        ) {
            $value = substr($value, 1, -1);
        }

        putenv($name . '=' . $value);
        $_ENV[$name] = $value;
        $_SERVER[$name] = $value;
    }
}

// Lokasi .env berada satu tingkat di atas folder database.
loadEnvFile(dirname(__DIR__) . '/.env');

function getConnection(): PDO
{
    $host     = getenv('DB_HOST') ?: '127.0.0.1';
    $port     = getenv('DB_PORT') ?: '5432';
    $dbname   = getenv('DB_DATABASE') ?: 'simkos';
    $user     = getenv('DB_USERNAME') ?: 'postgres';
    $password = getenv('DB_PASSWORD');
    $sslmode  = getenv('DB_SSLMODE') ?: 'prefer';

    if (!in_array($sslmode, ['disable', 'allow', 'prefer', 'require', 'verify-ca', 'verify-full'], true)) {
        die('Konfigurasi DB_SSLMODE tidak valid.');
    }

    if ($password === false) {
        $password = '';
    }

    try {
        $dsn = "pgsql:host={$host};port={$port};dbname={$dbname};sslmode={$sslmode}";
        $conn = new PDO($dsn, $user, $password);
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        return $conn;
    } catch (PDOException $e) {
        die('Koneksi database gagal. Periksa konfigurasi database pada file .env.');
    }
}
