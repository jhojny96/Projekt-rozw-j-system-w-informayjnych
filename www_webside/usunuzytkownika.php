<?php
session_start();

// Blokada: tylko zalogowany użytkownik z rolą Admin (0) ma tu wstęp
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] != 1 || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: index.php");
    exit();
}

include 'dbconfig.php';

$id = isset($_POST['id']) ? $_POST['id'] : '';

// Przeprowadzenie walidacji czy pobrane id to liczba całkowita
$user_to_delete = filter_var($id, FILTER_VALIDATE_INT);

// sprawdzenie, czy walidacja się udała oraz czy ID jest większe od 0
if ($user_to_delete === false || $user_to_delete <= 0) {
    header("Location: admin_uzytkownicy.php?error=" . urlencode("Identyfikator użytkownika musi być poprawną liczbą."));
    exit();
}

// Blokada usunięcia własnego konta administratora
if ($user_to_delete == $_SESSION['user_id']) {
    header("Location: admin_uzytkownicy.php?error=" . urlencode("Nie możesz usunąć własnego konta administratora!"));
    exit();
}

try {   
    // definiowanie połączenia z bazą danych
    $conn = new PDO("mysql:host=$dbserver;dbname=$dbbasename", $dbuser, $dbpass);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // przygotowanie i wykonanie zapytania SQL
    $sql = "DELETE FROM users WHERE user_id = :id";
    $stmt = $conn->prepare($sql);
    // przekazanie wartości do zapytania
    $stmt->bindParam(':id', $user_to_delete, PDO::PARAM_INT);
    $stmt->execute();
    // przekierowanie do admin_uzytkownicy.php
    header("Location: admin_uzytkownicy.php?msg=" . urlencode("Konto zostało usunięte."));
} catch (PDOException $e) {
    echo "Connection failed: " . $e->getMessage();  
}

?>