<?php
declare(strict_types=1);

session_start();

// Blokada: jeśli ktoś nie jest zalogowany, wraca do logowania
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

require_once __DIR__ . '/dbconfig.php';
require_once __DIR__ . '/includes/rezerwacje_zakoncz.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = (string)$_SESSION['csrf_token'];

$userId = (int)$_SESSION['user_id'];
$userName = (string)($_SESSION['name'] ?? 'Użytkowniku');
$isAdmin = isset($_SESSION['role']) && (int)$_SESSION['role'] === 1;

$showReservationSuccess = isset($_GET['success']) && (string)$_GET['success'] === '1';
$msg = isset($_GET['msg']) ? trim((string)$_GET['msg']) : '';
$error = isset($_GET['error']) ? trim((string)$_GET['error']) : '';

$tz = new DateTimeZone('Europe/Warsaw');
$now = new DateTimeImmutable('now', $tz);

$activeReservationsByDay = [];
$reservationsError = null;

try {
    $conn = new PDO(
        "mysql:host={$dbserver};dbname={$dbbasename};charset=utf8mb4",
        $dbuser,
        $dbpass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    syncCompletedReservations($conn, $tz);

    $sql = "SELECT
                r.reservation_date,
                ri.slot_no,
                TIME_FORMAT(MIN(ri.slot_start), '%H:%i') AS slot_start_hm,
                TIME_FORMAT(MAX(ri.slot_end), '%H:%i') AS slot_end_hm,
                GROUP_CONCAT(DISTINCT e.eq_name ORDER BY e.eq_name ASC SEPARATOR ', ') AS equipment_list
            FROM reservation_items ri
            INNER JOIN reservations r
                ON r.reservation_id = ri.reservation_id
            INNER JOIN equipment e
                ON e.equipment_id = ri.equipment_id
            WHERE ri.item_status = 'active'
              AND r.status = 'active'
              AND r.user_id = :user_id
              AND (
                  r.reservation_date > :today
                  OR (r.reservation_date = :today AND ri.slot_end > :now_time)
              )
            GROUP BY r.reservation_date, ri.slot_no
            ORDER BY r.reservation_date ASC, ri.slot_no ASC";

    $stmt = $conn->prepare($sql);
    $stmt->execute([
        ':user_id'  => $userId,
        ':today'    => $now->format('Y-m-d'),
        ':now_time' => $now->format('H:i:s'),
    ]);
    $activeReservationsByDay = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('stronaglowna.php DB error: ' . $e->getMessage());
    $reservationsError = 'Nie udało się pobrać listy aktywnych rezerwacji.';
}
?>

<!DOCTYPE html>
<html lang="pl-PL">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="./css/styles.css">
    <title>System rezerwacji sprzętu laboratoryjnego - Strona główna</title>
</head>
<body>
    <header class="page-header">
        <div>
            <h1>Witaj, <?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?>!</h1>
            <p class="page-subtitle">
                <?= $isAdmin ? 'Zalogowany jako Administrator' : 'Zalogowany jako Wykładowca' ?>
            </p>
        </div>

        <nav class="nav-bar" aria-label="Nawigacja główna">
            <?php if ($isAdmin): ?>
                <a href="admin_uzytkownicy.php">Panel zarządzania użytkownikami</a>
                <a href="admin_sprzet.php">Panel zarządzania sprzętem</a>
                <!-- <a href="admin_rezerwacje.php">Panel zarządzania rezerwacjami</a> -->
            <?php endif; ?>
            <a href="logout.php" class="logout-link">Wyloguj się</a>
        </nav>
    </header>

    <?php if ($showReservationSuccess): ?>
        <div class="alert alert-success">
            <strong>Sukces!</strong> Sprzęt został pomyślnie zarezerwowany. Szczegóły znajdziesz na stronie „Moje rezerwacje”.
        </div>
    <?php endif; ?>

    <?php if ($msg !== ''): ?>
        <div class="alert alert-success"><?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error">Uwaga: <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <main class="box">
        <h2>Aktywne rezerwacje</h2>

        <?php if ($reservationsError !== null): ?>
            <p class="msg-error"><?= htmlspecialchars($reservationsError, ENT_QUOTES, 'UTF-8') ?></p>
        <?php elseif (empty($activeReservationsByDay)): ?>
            <p class="muted-note">Brak aktywnych rezerwacji.</p>
        <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Dzień</th>
                        <th>Slot</th>
                        <th>Zarezerwowany sprzęt</th>
                        <th>Akcje</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($activeReservationsByDay as $row): ?>
                        <?php
                        $day = (string)$row['reservation_date'];
                        $slotNo = (int)$row['slot_no'];
                        $slotLabel = $slotNo . ': ' . (string)$row['slot_start_hm'] . '-' . (string)$row['slot_end_hm'];
                        ?>
                        <tr>
                            <td><?= htmlspecialchars($day, ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($slotLabel, ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string)$row['equipment_list'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td>
                                <form method="post"
                                      action="api/anuluj_rezerwacje.php"
                                      class="inline-form"
                                      onsubmit="return confirm('Anulować wszystkie swoje rezerwacje dla slotu <?= htmlspecialchars($slotLabel, ENT_QUOTES, 'UTF-8') ?> w dniu <?= htmlspecialchars($day, ENT_QUOTES, 'UTF-8') ?>?');">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="reservation_date" value="<?= htmlspecialchars($day, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="slot_no" value="<?= $slotNo ?>">
                                    <button type="submit" class="action-delete">Anuluj slot</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <div class="actions-row">
            <!-- <a href="rezerwacja.php" class="btn-submit">Zarezerwuj sprzęt</a> -->
            <a href="historiarezerwacji.php" class="nav-link-secondary">Historia rezerwacji</a>
        </div>
    </main>
</body>
</html>