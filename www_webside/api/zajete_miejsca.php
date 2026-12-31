<?php
declare(strict_types=1);

session_start();

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'], $_SESSION['role'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Brak autoryzacji.'], JSON_UNESCAPED_UNICODE);
    exit();
}

require_once __DIR__ . '/../dbconfig.php';
require_once __DIR__ . '/../includes/rezerwacja.php';

$equipmentId = filter_input(INPUT_GET, 'equipment_id', FILTER_VALIDATE_INT);
$reservationDate = trim((string)($_GET['reservation_date'] ?? ''));

if ($equipmentId === false || $equipmentId === null || $equipmentId <= 0) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Nieprawidłowy identyfikator sprzętu.'], JSON_UNESCAPED_UNICODE);
    exit();
}

$dateObj = DateTimeImmutable::createFromFormat('Y-m-d', $reservationDate);
if (!$dateObj || $dateObj->format('Y-m-d') !== $reservationDate) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Nieprawidłowy format daty (YYYY-MM-DD).'], JSON_UNESCAPED_UNICODE);
    exit();
}

try {
    $conn = new PDO(
        "mysql:host={$dbserver};dbname={$dbbasename};charset=utf8mb4",
        $dbuser,
        $dbpass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $eqStmt = $conn->prepare('SELECT eq_status FROM equipment WHERE equipment_id = :equipment_id');
    $eqStmt->execute([':equipment_id' => $equipmentId]);
    $eqRow = $eqStmt->fetch(PDO::FETCH_ASSOC);

    if ($eqRow === false) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Nie znaleziono sprzętu.'], JSON_UNESCAPED_UNICODE);
        exit();
    }

    $inRepair = (int)$eqRow['eq_status'] === 1;

    $sql = "SELECT DISTINCT ri.slot_no
            FROM reservation_items ri
            INNER JOIN reservations r ON r.reservation_id = ri.reservation_id
            WHERE ri.equipment_id = :equipment_id
              AND r.reservation_date = :reservation_date
              AND ri.item_status = 'active'
              AND r.status IN ('pending', 'confirmed')
            ORDER BY ri.slot_no ASC";

    $stmt = $conn->prepare($sql);
    $stmt->execute([
        ':equipment_id'     => $equipmentId,
        ':reservation_date' => $reservationDate,
    ]);

    $tz = new DateTimeZone('Europe/Warsaw');
    $now = new DateTimeImmutable('now', $tz);
    $pastDate = $reservationDate < $now->format('Y-m-d');

    $slots = getLessonSlots();
    $busySlots = [];
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $slotNo) {
        $num = (int)$slotNo;
        if (isset($slots[$num])) {
            $busySlots[] = $num;
        }
    }

    $pastSlots = [];
    foreach (array_keys($slots) as $slotNo) {
        $num = (int)$slotNo;
        if (isLessonSlotInPast($reservationDate, $num, $now)) {
            $pastSlots[] = $num;
        }
    }

    echo json_encode([
        'ok'               => true,
        'equipment_id'     => $equipmentId,
        'reservation_date' => $reservationDate,
        'in_repair'        => $inRepair,
        'past_date'        => $pastDate,
        'busy_slots'       => $busySlots,
        'past_slots'       => $pastSlots,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('api/zajete_miejsca.php error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Błąd odczytu dostępności slotów.'], JSON_UNESCAPED_UNICODE);
}
