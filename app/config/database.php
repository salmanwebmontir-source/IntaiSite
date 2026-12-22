<?php

/**
 * Intaisite Database Configuration
 * Database: MySQL 8.4
 */

$host = getenv('DB_HOST') ?: 'db';
$port = getenv('DB_PORT') ?: '3306';
$database = getenv('DB_DATABASE');
$username = getenv('DB_USERNAME');
$password = getenv('DB_PASSWORD');

if (!$database || !$username || $password === false) {
    throw new RuntimeException(
        'Database environment configuration is incomplete.'
    );
}

$dsn = "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4";

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

try {

    $pdo = new PDO(
        $dsn,
        $username,
        $password,
        $options
    );

} catch (PDOException $exception) {

    error_log('Database connection failed: ' . $exception->getMessage());

    throw new RuntimeException(
        'Unable to connect to the database.'
    );

}