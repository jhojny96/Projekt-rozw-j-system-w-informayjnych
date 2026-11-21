<?php
session_start();
// Blokada: jeśli ktoś nie jest zalogowany, wraca do logowania
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="pl-PL">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
 <!--   <link rel="stylesheet" href="./css/darkstyles.css"> -->
    <title>System rezerwacji sprzętu Laboratoryjnego - Strona główna</title>  
</head>
<body>

<?php
include 'dbconfig.php';
$user_id = $_SESSION['user_id'];
$is_admin = (isset($_SESSION['role']) && $_SESSION['role'] == 1);

?>

<!-- Panel nawigacyjny dla administratora -->
<?php if ($is_admin): ?>
        <div class="nav-bar">
            <span>Zalogowany jako Administrator |</span>
            <a href="admin_uzytkownicy.php">Przejdź do Panelu Zarządzania Użytkownikami</a>
          <!--   <a href="admin_miejsca.php">Przejdź do Panelu Zarządzania Miejscami Parkingowymi</a>
            <a href="admin_rezerwacje.php">Przejdź do Panelu Zarządzania Rezerwacjami</a> -->
        </div>
    <?php endif; ?>


    <!-- Komunikat o sukcesie w rezerwacji -->
    <?php if (isset($_GET['success']) && $_GET['success'] == 1): ?>
        <div class="alert alert-success">
            <strong>Sukces! Sprzęt został pomyślnie zarezerwowany. Szczegóły znajdziesz na stronie "Moje rezerwacje".</strong>
        </div>
    <?php endif; ?>
    <!-- Domyślny komunikat o sukcesie -->
    <?php if (isset($_GET['msg']) && !empty($_GET['msg'])): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($_GET['msg']); ?></div>
    <?php endif; ?>
    <!--Komunikat o błędzie -->
    <?php if (isset($_GET['error']) && !empty($_GET['error'])): ?>
            <div class="alert alert-error">Uwaga: <?php echo htmlspecialchars($_GET['error']); ?></div>
    <?php endif; ?>

    <h1>Witaj, <?php echo htmlspecialchars($_SESSION['name']); ?>!</h1>
        <!-- Przycisk do wylogowania się -->
        <p><a href="logout.php" style="color: #ff4d4d;">Wyloguj się</a></p>
    <div class="section">
        <br>
 <!--       <a href="rezerwacja.php"><button class="btn-submit" style="margin-top: 10px;">Zarezerwuj miejsce</button></a>
        <h1 style="text-align: center;"><a href="historiarezerwacji.php">Historia rezerwacji</a></h1> -->
    </div>



</body>
</html>