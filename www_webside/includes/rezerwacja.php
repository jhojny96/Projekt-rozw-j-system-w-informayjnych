<?php
declare(strict_types=1);

/**
 * Stałe przedziały godzin lekcyjnych (slot_no => [start, end, label]).
 */
function getLessonSlots(): array
{
    return [
        1 => ['start' => '08:00:00', 'end' => '09:30:00', 'label' => '8:00 - 9:30'],
        2 => ['start' => '09:45:00', 'end' => '11:15:00', 'label' => '9:45 - 11:15'],
        3 => ['start' => '11:30:00', 'end' => '13:00:00', 'label' => '11:30 - 13:00'],
        4 => ['start' => '13:15:00', 'end' => '14:45:00', 'label' => '13:15 - 14:45'],
        5 => ['start' => '15:00:00', 'end' => '16:30:00', 'label' => '15:00 - 16:30'],
        6 => ['start' => '16:45:00', 'end' => '18:15:00', 'label' => '16:45 - 18:15'],
        7 => ['start' => '18:30:00', 'end' => '20:00:00', 'label' => '18:30 - 20:00'],
    ];
}

function getLessonSlot(int $slotNo): ?array
{
    $slots = getLessonSlots();
    return $slots[$slotNo] ?? null;
}

/**
 * Sprawdza, czy sprzęt jest zajęty w danym dniu i slocie.
 */
function isEquipmentSlotReserved(PDO $conn, int $equipmentId, string $reservationDate, int $slotNo): bool
{
    $sql = "SELECT COUNT(*)
            FROM reservation_items ri
            INNER JOIN reservations r ON r.reservation_id = ri.reservation_id
            WHERE ri.equipment_id = :equipment_id
              AND r.reservation_date = :reservation_date
              AND ri.slot_no = :slot_no
              AND ri.item_status = 'active'
              AND r.status IN ('pending', 'confirmed')";

    $stmt = $conn->prepare($sql);
    $stmt->execute([
        ':equipment_id'   => $equipmentId,
        ':reservation_date' => $reservationDate,
        ':slot_no'          => $slotNo,
    ]);

    return (int)$stmt->fetchColumn() > 0;
}

/**
 * Tworzy rezerwację dla wielu przedmiotów w jednym dniu (koszyk).
 *
 * @param array<int, array{equipment_id: int, slot_no: int}> $items
 * @return array{ok: bool, reservation_id?: int, error?: string}
 */
function createCartReservation(
    PDO $conn,
    int $actorUserId,
    int $actorRole,
    ?int $requestedUserId,
    string $reservationDate,
    array $items,
    ?string $notes = null
): array {
    // 1. Walidacja daty (YYYY-MM-DD, zawsze jeden dzień)
    $dateObj = DateTimeImmutable::createFromFormat('Y-m-d', $reservationDate);
    if (!$dateObj || $dateObj->format('Y-m-d') !== $reservationDate) {
        return ['ok' => false, 'error' => 'Nieprawidłowy format daty rezerwacji.'];
    }

    if (empty($items)) {
        return ['ok' => false, 'error' => 'Koszyk rezerwacji jest pusty.'];
    }

    // 2. Normalizacja i walidacja pozycji + slotów 1..7
    $slots = getLessonSlots();
    $normalizedItems = [];
    $equipmentIds = [];

    foreach ($items as $item) {
        $eqId   = (int)($item['equipment_id'] ?? 0);
        $slotNo = (int)($item['slot_no'] ?? 0);

        if ($eqId <= 0 || !isset($slots[$slotNo])) {
            return ['ok' => false, 'error' => 'Nieprawidłowy sprzęt lub przedział godzinowy.'];
        }

        $key = $eqId . ':' . $slotNo;
        if (isset($normalizedItems[$key])) {
            return ['ok' => false, 'error' => 'Ten sam sprzęt i slot powtarzają się w rezerwacji.'];
        }

        $normalizedItems[$key] = [
            'equipment_id' => $eqId,
            'slot_no'      => $slotNo,
            'slot_start'   => $slots[$slotNo]['start'],
            'slot_end'     => $slots[$slotNo]['end'],
        ];
        $equipmentIds[$eqId] = $eqId;
    }

    // 3. Tylko admin (rola 1) może zarezerwować sprzęt dla innego użytkownika
    $targetUserId = ($actorRole === 1 && $requestedUserId !== null && $requestedUserId > 0)
        ? $requestedUserId
        : $actorUserId;

    // 3b. Blokada rezerwacji na minione przedziały godzinowe (chyba że świadomie dopuszczasz dla admina)
    foreach ($normalizedItems as $entry) {
        if (isLessonSlotInPast($reservationDate, $entry['slot_no'])) {
            $label = $slots[$entry['slot_no']]['label'];
            return [
                'ok'    => false,
                'error' => "Przedział godzinowy {$label} już minął.",
            ];
        }
    }

    $conn->beginTransaction();
    try {
        // 4. Blokada wierszy sprzętu + sprawdzenie statusu naprawy
        $placeholders = implode(',', array_fill(0, count($equipmentIds), '?'));
        $eqSql = "SELECT equipment_id, eq_status
                  FROM equipment
                  WHERE equipment_id IN ({$placeholders})
                  FOR UPDATE";
        $eqStmt = $conn->prepare($eqSql);
        $eqStmt->execute(array_values($equipmentIds));
        $equipmentRows = $eqStmt->fetchAll(PDO::FETCH_ASSOC);

        if (count($equipmentRows) !== count($equipmentIds)) {
            $conn->rollBack();
            return ['ok' => false, 'error' => 'Jeden z wybranych przedmiotów nie istnieje.'];
        }

        foreach ($equipmentRows as $eqRow) {
            if ((int)$eqRow['eq_status'] === 1) {
                $conn->rollBack();
                return ['ok' => false, 'error' => 'Jeden z wybranych przedmiotów jest obecnie w naprawie.'];
            }
        }

        // 5. Sprawdzenie kolizji w bazie dla każdego (equipment_id, slot_no) w danym dniu
        foreach ($normalizedItems as $entry) {
            if (isEquipmentSlotReserved($conn, $entry['equipment_id'], $reservationDate, $entry['slot_no'])) {
                $conn->rollBack();
                $label = $slots[$entry['slot_no']]['label'];
                return [
                    'ok'    => false,
                    'error' => "Sprzęt #{$entry['equipment_id']} jest już zajęty w godzinach {$label}.",
                ];
            }
        }

        // 6. Nagłówek rezerwacji
        $resSql = "INSERT INTO reservations
                       (user_id, created_by_user_id, reservation_date, status, notes)
                   VALUES
                       (:user_id, :created_by_user_id, :reservation_date, 'confirmed', :notes)";
        $resStmt = $conn->prepare($resSql);
        $resStmt->execute([
            ':user_id'            => $targetUserId,
            ':created_by_user_id' => $actorUserId,
            ':reservation_date'   => $reservationDate,
            ':notes'              => $notes !== '' ? $notes : null,
        ]);

        $reservationId = (int)$conn->lastInsertId();

        // 7. Pozycje rezerwacji
        $itemSql = "INSERT INTO reservation_items
                        (reservation_id, equipment_id, slot_no, slot_start, slot_end, item_status)
                    VALUES
                        (:reservation_id, :equipment_id, :slot_no, :slot_start, :slot_end, 'active')";
        $itemStmt = $conn->prepare($itemSql);

        foreach ($normalizedItems as $entry) {
            $itemStmt->execute([
                ':reservation_id' => $reservationId,
                ':equipment_id'   => $entry['equipment_id'],
                ':slot_no'        => $entry['slot_no'],
                ':slot_start'     => $entry['slot_start'],
                ':slot_end'       => $entry['slot_end'],
            ]);
        }

        $conn->commit();
        return ['ok' => true, 'reservation_id' => $reservationId];
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        throw $e;
    }
}

const RESERVATION_CART_KEY = 'reservation_cart';

/**
 * Zwraca znormalizowany koszyk rezerwacji z sesji:
 * ['date' => ?string, 'items' => [ 'eqId:slotNo' => ['equipment_id' => int, 'slot_no' => int] ]]
 */
function getReservationCart(): array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    $cart = $_SESSION[RESERVATION_CART_KEY] ?? null;
    if (!is_array($cart)) {
        return ['date' => null, 'items' => []];
    }

    $date = isset($cart['date']) && is_string($cart['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $cart['date'])
        ? $cart['date']
        : null;

    $items = [];
    if (isset($cart['items']) && is_array($cart['items'])) {
        foreach ($cart['items'] as $item) {
            $eqId   = (int)($item['equipment_id'] ?? 0);
            $slotNo = (int)($item['slot_no'] ?? 0);
            if ($eqId > 0 && getLessonSlot($slotNo) !== null) {
                $items[$eqId . ':' . $slotNo] = [
                    'equipment_id' => $eqId,
                    'slot_no'      => $slotNo,
                ];
            }
        }
    }

    return ['date' => $date, 'items' => $items];
}

function saveReservationCart(array $cart): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    $_SESSION[RESERVATION_CART_KEY] = [
        'date'  => $cart['date'] ?? null,
        'items' => $cart['items'] ?? [],
    ];
}

/**
 * Dodaje sprzęt + slot do koszyka na wybrany dzień.
 * Jeśli zmieniono dzień, koszyk jest czyszczony, aby zachować regułę jednego dnia.
 *
 * @return array{ok: bool, cart: array, error?: string, date_reset?: bool}
 */
function addToReservationCart(string $reservationDate, int $equipmentId, int $slotNo): array
{
    $dateObj = DateTimeImmutable::createFromFormat('Y-m-d', $reservationDate);
    if (!$dateObj || $dateObj->format('Y-m-d') !== $reservationDate) {
        return ['ok' => false, 'cart' => getReservationCart(), 'error' => 'Nieprawidłowy format daty rezerwacji.'];
    }

    if ($equipmentId <= 0 || getLessonSlot($slotNo) === null) {
        return ['ok' => false, 'cart' => getReservationCart(), 'error' => 'Nieprawidłowy sprzęt lub przedział godzinowy.'];
    }

    $cart = getReservationCart();
    $dateReset = false;

    if ($cart['date'] !== null && $cart['date'] !== $reservationDate) {
        $cart['items'] = [];
        $dateReset = true;
    }

    $cart['date'] = $reservationDate;
    $key = $equipmentId . ':' . $slotNo;
    $cart['items'][$key] = [
        'equipment_id' => $equipmentId,
        'slot_no'      => $slotNo,
    ];

    saveReservationCart($cart);
    return ['ok' => true, 'cart' => $cart, 'date_reset' => $dateReset];
}

/**
 * Usuwa pojedynczą pozycję z koszyka (po kluczu "eqId:slotNo" albo po equipment_id + slot_no).
 */
function removeFromReservationCart(string $itemKey = '', int $equipmentId = 0, int $slotNo = 0): array
{
    $cart = getReservationCart();

    if ($itemKey !== '') {
        unset($cart['items'][$itemKey]);
    } elseif ($equipmentId > 0 && $slotNo > 0) {
        unset($cart['items'][$equipmentId . ':' . $slotNo]);
    }

    if (empty($cart['items'])) {
        $cart['date'] = null;
    }

    saveReservationCart($cart);
    return $cart;
}

function clearReservationCart(): void
{
    saveReservationCart(['date' => null, 'items' => []]);
}

function addManyToReservationCart(string $reservationDate, int $equipmentId, array $slotNos): array
{
    $dateObj = DateTimeImmutable::createFromFormat('Y-m-d', $reservationDate);
    if (!$dateObj || $dateObj->format('Y-m-d') !== $reservationDate) {
        return ['ok' => false, 'cart' => getReservationCart(), 'error' => 'Nieprawidłowy format daty rezerwacji.'];
    }

    $slots = getLessonSlots();
    $validSlots = [];
    foreach ($slotNos as $rawSlot) {
        $slotNo = (int)$rawSlot;
        if (isset($slots[$slotNo])) {
            $validSlots[$slotNo] = $slotNo;
        }
    }

    if ($equipmentId <= 0 || empty($validSlots)) {
        return ['ok' => false, 'cart' => getReservationCart(), 'error' => 'Wybierz sprzęt oraz co najmniej jeden slot.'];
    }

    $cart = getReservationCart();
    $dateReset = false;

    if ($cart['date'] !== null && $cart['date'] !== $reservationDate) {
        $cart['items'] = [];
        $dateReset = true;
    }

    $cart['date'] = $reservationDate;
    foreach ($validSlots as $slotNo) {
        $cart['items'][$equipmentId . ':' . $slotNo] = [
            'equipment_id' => $equipmentId,
            'slot_no'      => $slotNo,
        ];
    }

    saveReservationCart($cart);
    return ['ok' => true, 'cart' => $cart, 'date_reset' => $dateReset];
}

function isLessonSlotInPast(string $reservationDate, int $slotNo, ?DateTimeImmutable $now = null): bool
{
    $slot = getLessonSlot($slotNo);
    if ($slot === null) {
        return true;
    }

    $tz = new DateTimeZone('Europe/Warsaw');
    $now = ($now ?? new DateTimeImmutable('now', $tz))->setTimezone($tz);

    $todayStr = $now->format('Y-m-d');
    if ($reservationDate < $todayStr) {
        return true;
    }
    if ($reservationDate > $todayStr) {
        return false;
    }

    $slotEnd = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', "{$reservationDate} {$slot['end']}", $tz);
    return $slotEnd !== false && $now >= $slotEnd;
}