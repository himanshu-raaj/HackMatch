<?php
function env_or_default(string $key, string $default): string
{
    $val = getenv($key);
    return ($val === false || $val === '') ? $default : $val;
}

$host     = env_or_default('DB_HOST', '127.0.0.1');
$port     = env_or_default('DB_PORT', '3307');
$dbname   = env_or_default('DB_NAME', 'hackathon_db');
$username = env_or_default('DB_USER', 'root');
$password = env_or_default('DB_PASS', '');

try {
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}
?>
