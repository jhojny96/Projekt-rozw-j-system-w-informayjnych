<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/dbconfig.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['login'], $_POST['pass'])) {
    header('Location: index.php');
    exit();
}

$login = trim((string)$_POST['login']);
$pass = (string)$_POST['pass'];

if ($login === '' || $pass === '') {
    session_destroy();
    echo 'Nieprawidłowy login lub hasło!<br>';
    echo "<a href='index.php'>Powrót do strony logowania</a>";
    exit();
}

try {
    $conn = new PDO(
        "mysql:host={$dbserver};dbname={$dbbasename};charset=utf8mb4",
        $dbuser,
        $dbpass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $sql = 'SELECT user_id, name, email, password_hash, role
            FROM users
            WHERE email = :login
            LIMIT 1';
    $stmt = $conn->prepare($sql);
    $stmt->execute([':login' => $login]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    $storedHash = (string)($user['password_hash'] ?? '');
    $authenticated = false;

    if ($user && $storedHash !== '') {
        if (password_verify($pass, $storedHash)) {
            $authenticated = true;

            if (password_needs_rehash($storedHash, PASSWORD_DEFAULT)) {
                $newHash = password_hash($pass, PASSWORD_DEFAULT);
                $upd = $conn->prepare('UPDATE users SET password_hash = :hash WHERE user_id = :id');
                $upd->execute([':hash' => $newHash, ':id' => $user['user_id']]);
            }
        }
    }

    if ($authenticated) {
        session_regenerate_id(true);
        $_SESSION['name'] = $user['name'];
        $_SESSION['user_id'] = (int)$user['user_id'];
        $_SESSION['role'] = (int)$user['role'];

        header('Location: stronaglowna.php');
        exit();
    }

    $_SESSION = [];
    session_destroy();
    echo 'Nieprawidłowy login lub hasło!<br>';
    echo "<a href='index.php'>Powrót do strony logowania</a>";
    exit();
} catch (PDOException $e) {
    error_log('login.php DB error: ' . $e->getMessage());
    echo 'Wystąpił błąd połączenia z bazą danych.';
    exit();
}