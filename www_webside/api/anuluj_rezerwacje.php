<?php
declare(strict_types=1);

session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../stronaglowna.php');
    exit();
}

$postedToken = (string)($_POST['csrf_token'] ?? '');
$sessionToken = (string)($_SESSION['csrf_token'] ?? '');
if ($sessionToken === '' || !hash_equals($sessionToken, $postedToken)) {
    header('Location: ../stronaglowna.php?error=' . urlencode('Nieprawidłowy token bezpieczeństwa (CSRF).'));
    exit();
}

$day = trim((string)($_POST['reservation_date'] ?? ''));
$dtDay = DateTimeImmutable::createFromFormat('Y-m-d', $day);
if (!$dtDay || $dtDay->format('Y-m-d') !== $day) {
    header('Location: ../stronaglowna.php?error=' . urlencode('Nieprawidłowa data rezerwacji.'));
    exit();
}

require_once __DIR__ . '/../dbconfig.php';

$userId = (int)$_SESSION['user_id'];
$tz = new DateTimeZone('Europe/Warsaw');
$now = new DateTimeImmutable('now', $tz);
$today = $now->format('Y-m-d');
$nowTime = $now->format('H:i:s');

$slotNo = filter_input(INPUT_POST, 'slot_no', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => 7],
]);
if ($slotNo === false || $slotNo === null) {
    header('Location: ../stronaglowna.php?error=' . urlencode('Nieprawidłowy numer slotu.'));
    exit();
}

try {
    $conn = new PDO(
        "mysql:host={$dbserver};dbname={$dbbasename};charset=utf8mb4",
        $dbuser,
        $dbpass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $conn->beginTransaction();

    // Anuluj tylko aktywne, jeszcze niezakończone pozycje należące do zalogowanego użytkownika
    $sqlCancelItems = "UPDATE reservation_items ri
                       INNER JOIN reservations r
                           ON r.reservation_id = ri.reservation_id
                       SET ri.item_status = 'cancelled'
                       WHERE r.user_id = :user_id
                         AND r.reservation_date = :reservation_date
                         AND ri.slot_no = :slot_no
                         AND r.status = 'active'
                         AND ri.item_status = 'active'
                         AND (
                             r.reservation_date > :today
                             OR (r.reservation_date = :today AND ri.slot_end > :now_time)
                         )";

    $stmtItems = $conn->prepare($sqlCancelItems);
    $stmtItems->execute([
        ':user_id'          => $userId,
        ':reservation_date' => $day,
        ':slot_no'          => $slotNo,
        ':today'            => $today,
        ':now_time'         => $nowTime,
    ]);

    $cancelledCount = $stmtItems->rowCount();

    if ($cancelledCount === 0) {
        $conn->rollBack();
        header('Location: ../stronaglowna.php?error=' . urlencode('Nie znaleziono aktywnych rezerwacji do anulowania dla tego dnia.'));
        exit();
    }

    // Zaktualizuj nagłówek rezerwacji, jeśli nie ma już żadnych aktywnych pozycji
    $sqlCancelHeaders = "UPDATE reservations r
                         SET r.status = 'cancelled'
                         WHERE r.user_id = :user_id
                           AND r.reservation_date = :reservation_date
                           AND r.status = 'active'
                           AND NOT EXISTS (
                               SELECT 1
                               FROM reservation_items ri
                               WHERE ri.reservation_id = r.reservation_id
                                 AND ri.item_status = 'active'
                           )";

    $stmtHeaders = $conn->prepare($sqlCancelHeaders);
    $stmtHeaders->execute([
        ':user_id'          => $userId,
        ':reservation_date' => $day,
    ]);

    $conn->commit();

    header('Location: ../stronaglowna.php?msg=' . urlencode("Anulowano rezerwacje na dzień {$day}."));
    exit();
} catch (Throwable $e) {
    if (isset($conn) && $conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log('anuluj_rezerwacje.php error: ' . $e->getMessage());
    header('Location: ../stronaglowna.php?error=' . urlencode('Nie udało się anulować rezerwacji.'));
    exit();
}
