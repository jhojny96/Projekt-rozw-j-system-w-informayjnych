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

$email = trim((string)($_POST['email'] ?? ''));
$surname = trim((string)($_POST['surname'] ?? ''));
$name = trim((string)($_POST['name'] ?? ''));
$password = (string)($_POST['password'] ?? '');
$role = filter_var($_POST['role'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1]]);

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    header('Location: admin_uzytkownicy.php?error=' . urlencode('Podaj poprawny adres e-mail.'));
    exit();
}

if ($surname === '' || $name === '') {
    header('Location: admin_uzytkownicy.php?error=' . urlencode('Imię i nazwisko są wymagane.'));
    exit();
}

if (mb_strlen($password) < 6) {
    header('Location: admin_uzytkownicy.php?error=' . urlencode('Hasło musi mieć co najmniej 6 znaków.'));
    exit();
}

if ($role === false || $role === null) {
    header('Location: admin_uzytkownicy.php?error=' . urlencode('Wybrano nieprawidłową rolę.'));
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

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    $sql = 'INSERT INTO users (email, password_hash, surname, name, role)
            VALUES (:email, :password_hash, :surname, :name, :role)';
    $stmt = $conn->prepare($sql);
    $stmt->execute([
        ':email'         => $email,
        ':password_hash' => $passwordHash,
        ':surname'       => $surname,
        ':name'          => $name,
        ':role'          => $role,
    ]);

    header('Location: ../admin_uzytkownicy.php?msg=' . urlencode('Użytkownik został dodany.'));
    exit();
} catch (PDOException $e) {
    error_log('uzytkownicy_dodaj.php DB error: ' . $e->getMessage());

    if ($e->getCode() === '23000') {
        header('Location: ../admin_uzytkownicy.php?error=' . urlencode('Użytkownik o takim adresie e-mail już istnieje.'));
        exit();
    }

    header('Location: ../admin_uzytkownicy.php?error=' . urlencode('Nie udało się dodać użytkownika.'));
    exit();
}