<?php
declare(strict_types=1);

session_start();

if (!isset($_SESSION['user_id'], $_SESSION['role']) || (int)$_SESSION['role'] !== 1) {
    header('Location: ../index.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../admin_uzytkownicy.php');
    exit();
}

$token = (string)($_POST['csrf_token'] ?? '');
if (empty($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], $token)) {
    header('Location: ../admin_uzytkownicy.php?error=' . urlencode('Nieprawidłowy token CSRF. Odśwież stronę.'));
    exit();
}

$userToDelete = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
if ($userToDelete === false || $userToDelete === null || $userToDelete <= 0) {
    header('Location: ../admin_uzytkownicy.php?error=' . urlencode('Identyfikator użytkownika musi być poprawną liczbą.'));
    exit();
}

if ($userToDelete === (int)$_SESSION['user_id']) {
    header('Location: ../admin_uzytkownicy.php?error=' . urlencode('Nie możesz usunąć własnego konta administratora.'));
    exit();
}

require_once __DIR__ . '/../dbconfig.php';

try {
    $conn = new PDO(
        "mysql:host={$dbserver};dbname={$dbbasename};charset=utf8mb4",
        $dbuser,
        $dbpass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $stmt = $conn->prepare('DELETE FROM users WHERE user_id = :id');
    $stmt->execute([':id' => $userToDelete]);

    if ($stmt->rowCount() === 0) {
        header('Location: ../admin_uzytkownicy.php?error=' . urlencode('Nie znaleziono wskazanego użytkownika.'));
        exit();
    }

    header('Location: ../admin_uzytkownicy.php?msg=' . urlencode('Konto zostało usunięte.'));
    exit();
} catch (PDOException $e) {
    error_log('uzytkownicy_usun.php DB error: ' . $e->getMessage());

    if ($e->getCode() === '23000') {
        header('Location: ../admin_uzytkownicy.php?error=' . urlencode('Nie można usunąć użytkownika, ponieważ posiada powiązane rezerwacje.'));
        exit();
    }

    header('Location: ../admin_uzytkownicy.php?error=' . urlencode('Nie udało się usunąć użytkownika.'));
    exit();
}