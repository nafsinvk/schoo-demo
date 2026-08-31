<?php

namespace App\Config;

use PDO;
use PDOException;

class Database
{
    private static ?PDO $pdo = null;

    public static function getConnection(): PDO
    {
        if (self::$pdo === null) {
           $host = getenv('DB_HOST');
           $db   = getenv('DB_NAME');
           $user = getenv('DB_USER');
           $pass = getenv('DB_PASS');

            $host = $_ENV['DB_HOST'] ?? null;
            $db   = $_ENV['DB_NAME'] ?? null;
            $user = $_ENV['DB_USER'] ?? null;
            $pass = $_ENV['DB_PASS'] ?? null;
            $port = $_ENV['DB_PORT'] ?? null;

            $charset = 'utf8mb4';

            $dsn = "mysql:host=$host;" . ($port ? "port=$port;" : "") . "dbname=$db;charset=$charset";
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];
            try {
                self::$pdo = new PDO($dsn, $user, $pass, $options);
                // Force connection collation to match the database tables
                // and prevent "Illegal mix of collations" errors in queries
                self::$pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_general_ci");
            } catch (PDOException $e) {
                // Log the error in a real application
                error_log("Database Connection Error: " . $e->getMessage());
                // Show a user-friendly error page or message
                die("Database connection error. Please contact support.");
            }
        }
        return self::$pdo;
    }
}
