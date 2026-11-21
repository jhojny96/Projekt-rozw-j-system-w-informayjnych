<?php
session_start();
include 'dbconfig.php';

if (!isset($_POST['login']) || !isset($_POST['pass'])) {
    header("Location: index.php");
    exit();
}

$login = $_POST['login'];
$pass = sha1($_POST['pass']);

try {
    // definiowanie połączenia z bazą danych
    $conn = new PDO("mysql:host=$dbserver;dbname=$dbbasename", $dbuser, $dbpass);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // przygotowanie i wykonanie zapytania SQL
    $sql = "SELECT * FROM users WHERE email = :login AND password_hash = :pass LIMIT 1";
    $stmt = $conn->prepare($sql);
    $stmt->bindParam(':login', $login);
    $stmt->bindParam(':pass', $pass);
    $stmt->execute();  

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user) {
        $_SESSION['name'] = $user['name'];
        $_SESSION['user_id'] = $user['user_id']; 
        $_SESSION['role'] = $user['role'];
        
        header("Location: stronaglowna.php");
        exit();
    } else {
        // Błąd logowania
        session_destroy();
        echo "Nieprawidłowy login lub hasło!<br>";
        echo "<a href='index.php'>Powrót do strony logowania</a>";
    }
} catch (PDOException $e) {
    echo "Connection failed: " . $e->getMessage();
}
?>