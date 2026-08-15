<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf_or_die(): void
{
    $token = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['csrf_token'] ?? '';

    if (!$token || !$sessionToken || !hash_equals($sessionToken, $token)) {
        http_response_code(403);
        exit('Invalid request token. Please refresh and try again.');
    }
}

function login_rate_limit_state(string $email, int $windowSeconds = 900, int $maxAttempts = 5): array
{
    $key = 'login_rate_' . hash('sha256', strtolower(trim($email)) . '|' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    $now = time();
    $state = $_SESSION[$key] ?? ['count' => 0, 'first_attempt_at' => $now, 'blocked_until' => 0];

    if (($state['blocked_until'] ?? 0) > $now) {
        return [
            'allowed' => false,
            'remaining_seconds' => (int)($state['blocked_until'] - $now),
            'key' => $key,
        ];
    }

    if (($now - (int)$state['first_attempt_at']) > $windowSeconds) {
        $state = ['count' => 0, 'first_attempt_at' => $now, 'blocked_until' => 0];
    }

    $_SESSION[$key] = $state;
    return ['allowed' => true, 'remaining_seconds' => 0, 'key' => $key];
}

function login_rate_limit_fail(string $key, int $windowSeconds = 900, int $maxAttempts = 5): void
{
    $now = time();
    $state = $_SESSION[$key] ?? ['count' => 0, 'first_attempt_at' => $now, 'blocked_until' => 0];

    if (($now - (int)$state['first_attempt_at']) > $windowSeconds) {
        $state = ['count' => 0, 'first_attempt_at' => $now, 'blocked_until' => 0];
    }

    $state['count'] = ((int)$state['count']) + 1;
    if ((int)$state['count'] >= $maxAttempts) {
        $state['blocked_until'] = $now + $windowSeconds;
        $state['count'] = 0;
        $state['first_attempt_at'] = $now;
    }

    $_SESSION[$key] = $state;
}

function login_rate_limit_reset(string $email): void
{
    $key = 'login_rate_' . hash('sha256', strtolower(trim($email)) . '|' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    unset($_SESSION[$key]);
}
