<?php
declare(strict_types=1);

session_start();

// Blokada: tylko zalogowany użytkownik z rolą Admin (1) ma tu wstęp
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] != 1) {
    header("Location: index.php");
    exit();
}

require_once __DIR__ . '/dbconfig.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$msg = isset($_GET['msg']) ? (string)$_GET['msg'] : null;
$error = isset($_GET['error']) ? (string)$_GET['error'] : null;
$results = [];
$lp = 1;

try {
    $conn = new PDO(
        "mysql:host={$dbserver};dbname={$dbbasename};charset=utf8mb4",
        $dbuser,
        $dbpass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $sql = 'SELECT user_id, surname, name, email, role, created_at
            FROM users
            ORDER BY surname ASC, name ASC, user_id ASC';
    $stmt = $conn->prepare($sql);
    $stmt->execute();
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('admin_uzytkownicy.php DB error: ' . $e->getMessage());
    $error = 'Nie udało się pobrać listy użytkowników.';
}
?>

<!DOCTYPE html>
<html lang="pl-PL">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="./css/styles.css">
    <title>Panel zarządzania użytkownikami</title>  
</head>
<body>
   <header class="page-header">
        <h1>Panel zarządzania użytkownikami</h1>
        <nav class="nav-bar" aria-label="Nawigacja panelu">
            <a href="stronaglowna.php">Strona główna</a>
            <a href="admin_sprzet.php">Panel zarządzania sprzętem</a>
        </nav>
    </header>

    <?php if ($msg !== null && $msg !== ''): ?>
        <p class="msg-success"><?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>

    <?php if ($error !== null && $error !== ''): ?>
        <p class="msg-error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>

    <section class="box">
        <h2 class="text-center">Lista użytkowników</h2>

        <?php if (!empty($results)): ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Lp.</th>
                        <th>Nazwisko</th>
                        <th>Imię</th>
                        <th>Email</th>
                        <th>Rola</th>
                        <th>Data rejestracji</th>
                        <th>Akcja</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($results as $row): ?>
                        <?php
                        $rowId = (int)$row['user_id'];
                        $rowRole = (int)$row['role'];
                        $roleLabel = match ($rowRole) {
                            0 => 'Wykładowca',
                            1 => 'Administrator',
                            default => 'Nieznana - SPRAWDZIĆ NATYCHMIAST',
                        };
                        ?>
                        <tr>
                            <td><?= $lp++ ?></td>
                            <td><span class="user-highlight"><?= htmlspecialchars((string)$row['surname'], ENT_QUOTES, 'UTF-8') ?></span></td>
                            <td><?= htmlspecialchars((string)$row['name'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string)$row['email'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string)$row['created_at'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td>
                                <?php if ($rowRole !== 1): ?>
                                    <form action="api/uzytkownicy_usun.php" method="post" class="inline-form" onsubmit="return confirm('Czy na pewno chcesz usunąć tego użytkownika?');">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)$_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="id" value="<?= $rowId ?>">
                                        <button type="submit" class="action-delete">Usuń</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p>W tym momencie nie ma żadnych aktywnych użytkowników w systemie.</p>
        <?php endif; ?>
    </section>
    <!-- Formularz dodawania nowego użytkownika -->
    <section class="box box--narrow">
        <h2 class="text-center">Dodaj użytkownika</h2>
        <form action="api/uzytkownicy_dodaj.php" method="post" class="centered-form">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)$_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

            <label for="userEmail">Adres e-mail</label>
            <input id="userEmail" type="email" placeholder="Podaj adres email (służy również jako login)" name="email" autocomplete="off" required>

            <label for="userSurname">Nazwisko</label>
            <input id="userSurname" type="text" placeholder="Podaj nazwisko" name="surname" autocomplete="off" required>

            <label for="userName">Imię</label>
            <input id="userName" type="text" placeholder="Podaj imię" name="name" autocomplete="off" required>

            <label for="userPassword">Hasło</label>
            <input id="userPassword" type="password" placeholder="Podaj hasło" name="password" autocomplete="off" minlength="6" required>

            <label for="role">Wybierz rolę:</label>
                <select name="role" id="role" required>
                    <option value="0">Wykładowca</option>
                    <option value="1">Administrator</option>
                </select>

            <button type="submit" class="btn-submit" style="margin-top: 10px;">Dodaj użytkownika</button>
        </form>
    </section>
</body>
</html>

