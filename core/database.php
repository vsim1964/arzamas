<?php
declare(strict_types=1);

function valid_database_name(string $name): bool
{
    return preg_match('/\A[A-Za-z0-9_]{1,64}\z/D', $name) === 1;
}

function connect_database(array $settings, bool $select = true): PDO
{
    $host = $settings['host'];
    $port = (int) $settings['port'];
    $name = $settings['name'];
    if (!preg_match('/\A[A-Za-z0-9_.:-]+\z/D', $host) || $port < 1 || $port > 65535 || !valid_database_name($name)) {
        throw new InvalidArgumentException('Некорректные параметры базы данных.');
    }
    $dsn = 'mysql:host=' . $host . ';port=' . $port . ';charset=utf8mb4';
    if ($select) {
        $dsn .= ';dbname=' . $name;
    }
    return new PDO($dsn, $settings['user'], $settings['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}
