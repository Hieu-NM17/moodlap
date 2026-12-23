<?php
declare(strict_types=1);

/**
 * Database connection & automatic schema/seed bootstrap for MoodLAP.
 * Configured for Laragon MySQL defaults (localhost / root / empty password).
 */

define('DB_HOST', getenv('MOODLAP_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', (int) (getenv('MOODLAP_DB_PORT') ?: 3306));
define('DB_USER', getenv('MOODLAP_DB_USER') ?: 'root');
define('DB_PASS', getenv('MOODLAP_DB_PASS') !== false ? getenv('MOODLAP_DB_PASS') : '');
define('DB_NAME', getenv('MOODLAP_DB_NAME') ?: 'moodlap');

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    try {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        // Auto-create database if it does not exist yet (zero-friction Laragon setup).
        if (strpos($e->getMessage(), '1049') !== false || strpos($e->getMessage(), 'Unknown database') !== false) {
            $serverDsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', DB_HOST, DB_PORT);
            $tmpPdo = new PDO($serverDsn, DB_USER, DB_PASS, $options);
            $tmpPdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } else {
            http_response_code(500);
            die('Database connection failed. Please ensure Laragon MySQL is running. Error: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
        }
    }

    // Ensure schema & sample data exist on first boot.
    ensure_schema_initialized($pdo);

    return $pdo;
}

function ensure_schema_initialized(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $stmt = $pdo->query("SHOW TABLES LIKE 'users'");
    if ($stmt && $stmt->fetchColumn() !== false) {
        // Lightweight idempotent column migration for existing installations.
        $col = $pdo->query("SHOW COLUMNS FROM `quizzes` LIKE 'shuffle_questions'");
        if ($col && $col->fetchColumn() === false) {
            $pdo->exec("ALTER TABLE `quizzes` ADD COLUMN `shuffle_questions` TINYINT(1) NOT NULL DEFAULT 0 AFTER `allow_review_answers`");
        }
        return;
    }

    $sqlFile = dirname(__DIR__, 2) . '/database/moodlap.sql';
    if (!is_file($sqlFile)) {
        return;
    }

    $sql = file_get_contents($sqlFile);
    if ($sql === false) {
        return;
    }

    // Strip SQL line comments and CREATE DATABASE / USE statements before splitting.
    $sql = str_replace("\r\n", "\n", $sql);
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    $sql = preg_replace('/^\s*(CREATE\s+DATABASE|USE)\b[^;]*;/mi', '', $sql);
    $statements = array_filter(array_map('trim', explode(";\n", $sql)));
    foreach ($statements as $statement) {
        $clean = trim($statement, "; \t\n\r");
        if ($clean === '') {
            continue;
        }
        $pdo->exec($clean);
    }

    // Seed sample demo learner, quizzes, attempts, and study time data so all charts work immediately.
    $seedFile = dirname(__DIR__, 2) . '/database/seed.php';
    if (is_file($seedFile)) {
        require_once $seedFile;
        if (function_exists('moodlap_seed_demo_data')) {
            moodlap_seed_demo_data($pdo);
        }
    }
}
