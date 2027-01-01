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

$userId = (int)$_SESSION['user_id'];
$userName = (string)($_SESSION['name'] ?? 'Użytkowniku');
$isAdmin = isset($_SESSION['role']) && (int)$_SESSION['role'] === 1;

$tz = new DateTimeZone('Europe/Warsaw');

$historyRows = [];
$historyError = null;

try {
    $conn = new PDO(
        "mysql:host={$dbserver};dbname={$dbbasename};charset=utf8mb4",
        $dbuser,
        $dbpass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    syncCompletedReservations($conn, $tz);

    $sql = "SELECT
                sub.reservation_date,
                GROUP_CONCAT(DISTINCT sub.status ORDER BY sub.status ASC SEPARATOR ', ') AS reservation_statuses,
                MAX(sub.created_at) AS last_created_at,
                GROUP_CONCAT(
                    CONCAT(sub.eq_name, ' ---> ', sub.time_range)
                    ORDER BY sub.eq_name ASC
                    SEPARATOR '\n'
                ) AS items_summary
            FROM (
                SELECT
                    r.reservation_date,
                    r.status,
                    r.created_at,
                    e.eq_name,
                    CONCAT(
                        TIME_FORMAT(MIN(ri.slot_start), '%H:%i'),
                        '-',
                        TIME_FORMAT(MAX(ri.slot_end), '%H:%i')
                    ) AS time_range
                FROM reservations r
                INNER JOIN reservation_items ri
                    ON ri.reservation_id = r.reservation_id
                INNER JOIN equipment e
                    ON e.equipment_id = ri.equipment_id
                WHERE r.user_id = :user_id
                GROUP BY
                    r.reservation_date,
                    r.status,
                    r.created_at,
                    ri.equipment_id,
                    e.eq_name
            ) AS sub
            GROUP BY sub.reservation_date
            ORDER BY sub.reservation_date DESC";

    $stmt = $conn->prepare($sql);
    $stmt->execute([':user_id' => $userId]);
    $historyRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('historiarezerwacji.php DB error: ' . $e->getMessage());
    $historyError = 'Nie udało się pobrać historii rezerwacji.';
}

$statusLabels = [
    'active'    => 'Aktywna',
    'cancelled' => 'Anulowana',
    'completed' => 'Zakończona',
];
?>
<!DOCTYPE html>
<html lang="pl-PL">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="./css/styles.css">
    <title>Historia rezerwacji - System rezerwacji sprzętu laboratoryjnego</title>
</head>
<body>
    <header class="page-header">
        <div>
            <h1>Historia rezerwacji</h1>
            <p class="page-subtitle">
                <?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?> —
                <?= $isAdmin ? 'Administrator' : 'Wykładowca' ?>
            </p>
        </div>

        <nav class="nav-bar" aria-label="Nawigacja">
            <a href="stronaglowna.php" class="nav-link-secondary">Powrót do strony głównej</a>
        </nav>
    </header>

    <main class="box">
        <h2>Wszystkie Twoje rezerwacje</h2>

        <?php if ($historyError !== null): ?>
            <p class="msg-error"><?= htmlspecialchars($historyError, ENT_QUOTES, 'UTF-8') ?></p>
        <?php elseif (empty($historyRows)): ?>
            <p class="muted-note">Nie masz jeszcze żadnych rezerwacji.</p>
        <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Dzień</th>
                        <th>Status rezerwacji</th>
                        <th>Sprzęt i godziny</th>
                        <th>Utworzono</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($historyRows as $row): ?>
                        <?php
                        $rawStatuses = array_filter(array_map('trim', explode(',', (string)($row['reservation_statuses'] ?? ''))));
                        $mappedStatuses = array_map(
                            static fn(string $s): string => $statusLabels[$s] ?? $s,
                            $rawStatuses
                        );
                        $statusText = $mappedStatuses !== [] ? implode(', ', $mappedStatuses) : '-';

                        $summary = trim((string)($row['items_summary'] ?? ''));
                        $summaryHtml = $summary !== ''
                            ? nl2br(htmlspecialchars($summary, ENT_QUOTES, 'UTF-8'))
                            : 'Brak pozycji';
                        ?>
                        <tr>
                            <td><?= htmlspecialchars((string)$row['reservation_date'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($statusText, ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= $summaryHtml ?></td>
                            <td><?= htmlspecialchars((string)$row['last_created_at'], ENT_QUOTES, 'UTF-8') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <div class="actions-row">
            <a href="stronaglowna.php" class="nav-link-secondary">Powrót do strony głównej</a>
        </div>
    </main>
</body>
</html>