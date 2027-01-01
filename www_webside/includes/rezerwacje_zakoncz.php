<?php
declare(strict_types=1);


function syncCompletedReservations(PDO $conn, ?DateTimeZone $tz = null): void
{
    $timezone = $tz ?? new DateTimeZone('Europe/Warsaw');
    $now = new DateTimeImmutable('now', $timezone);
    $today = $now->format('Y-m-d');
    $nowTime = $now->format('H:i:s');

    $startedTransaction = !$conn->inTransaction();
    if ($startedTransaction) {
        $conn->beginTransaction();
    }

    try {
        $sqlItems = "UPDATE reservation_items ri
                     INNER JOIN reservations r
                         ON r.reservation_id = ri.reservation_id
                     SET ri.item_status = 'completed'
                     WHERE ri.item_status = 'active'
                       AND r.status = 'active'
                       AND (
                           r.reservation_date < :today
                           OR (r.reservation_date = :today AND ri.slot_end <= :now_time)
                       )";

        $stmtItems = $conn->prepare($sqlItems);
        $stmtItems->execute([
            ':today'    => $today,
            ':now_time' => $nowTime,
        ]);

        $sqlHeaders = "UPDATE reservations r
                       SET r.status = 'completed'
                       WHERE r.status = 'active'
                         AND EXISTS (
                             SELECT 1
                             FROM reservation_items ri
                             WHERE ri.reservation_id = r.reservation_id
                               AND ri.item_status = 'completed'
                         )
                         AND NOT EXISTS (
                             SELECT 1
                             FROM reservation_items ri
                             WHERE ri.reservation_id = r.reservation_id
                               AND ri.item_status = 'active'
                         )";

        $stmtHeaders = $conn->prepare($sqlHeaders);
        $stmtHeaders->execute();

        if ($startedTransaction) {
            $conn->commit();
        }
    } catch (Throwable $e) {
        if ($startedTransaction && $conn->inTransaction()) {
            $conn->rollBack();
        }
        throw $e;
    }
}