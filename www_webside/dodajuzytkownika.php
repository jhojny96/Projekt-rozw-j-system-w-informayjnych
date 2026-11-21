<?php
session_start();

// Blokada: tylko zalogowany użytkownik z rolą Admin (0) oraz żądaniem POST ma tu wstęp
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] != 1 || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: index.php");
    exit();
}

// Przypisywanie zmiennych z formularza POST
$email = $_POST['email'];
$password_hash = sha1($_POST['password']);
$nazwisko = $_POST['surname'];   
$imie = $_POST['name'];
$role = $_POST['role'];

include 'dbconfig.php';
try {
    // definiowanie połączenia z bazą danych
    $conn = new PDO("mysql:host=$dbserver;dbname=$dbbasename", $dbuser, $dbpass);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // przygotowanie i wykonanie zapytania SQL
    $sql = "INSERT INTO users (email, password_hash, surname, name, role) VALUES (:email, :password_hash, :surname, :name, :role)";
    $stmt = $conn->prepare($sql);
    // przekazanie wartości do zapytania
    $stmt->bindParam(':email', $email);
    $stmt->bindParam(':password_hash', $password_hash);
    $stmt->bindParam(':name', $imie);
    $stmt->bindParam(':surname', $nazwisko);
    $stmt->bindParam(':role', $role);
    $stmt->execute();
    // przekierowanie do admin_uzytkownicy.php
    header("Location: admin_uzytkownicy.php");
} catch (PDOException $e) {
    echo "Connection failed: " . $e->getMessage();  
}