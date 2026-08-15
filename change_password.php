<?php
require 'db.php';

$email = "admin@hackmatch.com";
$newPassword = password_hash("new123456", PASSWORD_DEFAULT);

$stmt = $pdo->prepare("UPDATE users SET password = ? WHERE email = ?");
$stmt->execute([$newPassword, $email]);

echo "Password updated successfully!";
?>
