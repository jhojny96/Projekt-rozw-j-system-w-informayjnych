<?php
declare(strict_types=1);

session_start();

// Wymagane zalogowanie
if (!isset($_SESSION['user_id'], $_SESSION['role'])) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Brak autoryzacji.'], JSON_UNESCAPED_UNICODE);
    exit();
}

require_once __DIR__ . '/../dbconfig.php';
require_once __DIR__ . '/../includes/rezerwacja.php';

$isAjax = (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
    || (isset($_SERVER['HTTP_ACCEPT']) && str_contains((string)$_SERVER['HTTP_ACCEPT'], 'application/json'));

// Bezpieczny powrót dla zwykłego POST (PRG) — tylko lokalne ścieżki
$resolveRedirect = static function (): string {
    $candidates = [];

    if (!empty($_POST['redirect_to']) && is_string($_POST['redirect_to'])) {
        $candidates[] = trim($_POST['redirect_to']);
    }

    if (!empty($_SERVER['HTTP_REFERER']) && is_string($_SERVER['HTTP_REFERER'])) {
        $parts = parse_url(trim($_SERVER['HTTP_REFERER']));
        if (is_array($parts) && !empty($parts['path'])) {
            $hostOk = empty($parts['host'])
                || (isset($_SERVER['HTTP_HOST']) && strcasecmp($parts['host'], (string)$_SERVER['HTTP_HOST']) === 0);

            if ($hostOk) {
                $path = $parts['path'];
                if (!empty($parts['query'])) {
                    $path .= '?' . $parts['query'];
                }
                $candidates[] = $path;
            }
        }
    }

    foreach ($candidates as $candidate) {
        if (
            preg_match('#^(\./|\.\./|/)[a-zA-Z0-9_./?=-]*$#', $candidate)
            && !str_contains($candidate, '//')
            && !str_contains($candidate, "\r")
            && !str_contains($candidate, "\n")
        ) {
            return $candidate;
        }
    }

    return '../stronaglowna.php';
};

$redirectTo = $resolveRedirect();

$respond = static function (int $statusCode, array $payload, string $fallbackUrl) use ($isAjax): void {
    if ($isAjax) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit();
    }

    $sep = str_contains($fallbackUrl, '?') ? '&' : '?';
    $param = !empty($payload['ok'])
        ? 'msg=' . urlencode((string)($payload['message'] ?? 'Operacja zakończona.'))
        : 'error=' . urlencode((string)($payload['error'] ?? 'Wystąpił błąd.'));

    header('Location: ' . $fallbackUrl . $sep . $param);
    exit();
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Niedozwolona metoda żądania.'], JSON_UNESCAPED_UNICODE);
    exit();
}

// 1. Walidacja CSRF
$token = (string)($_POST['csrf_token'] ?? '');
if (empty($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], $token)) {
    $respond(403, ['ok' => false, 'error' => 'Nieprawidłowy token CSRF. Odśwież stronę.'], $redirectTo);
}

$action = (string)($_POST['cart_action'] ?? 'checkout');
$actorUserId = (int)$_SESSION['user_id'];
$actorRole   = (int)$_SESSION['role'];

// 2. Akcje koszyka (bez zapisu do DB)
if ($action === 'add') {
    $reservationDate = trim((string)($_POST['reservation_date'] ?? ''));
    $equipmentId     = (int)filter_var($_POST['equipment_id'] ?? 0, FILTER_VALIDATE_INT);
    $slotNo          = (int)filter_var($_POST['slot_no'] ?? 0, FILTER_VALIDATE_INT);

    if (getLessonSlot($slotNo) !== null && isLessonSlotInPast($reservationDate, $slotNo)) {
        $respond(422, ['ok' => false, 'error' => 'Ten przedział godzinowy już minął.'], $redirectTo);
    }

    $res = addToReservationCart($reservationDate, $equipmentId, $slotNo);
    if (!$res['ok']) {
        $respond(422, ['ok' => false, 'error' => $res['error'] ?? 'Nie udało się dodać do koszyka.'], $redirectTo);
    }

    $msg = !empty($res['date_reset'])
        ? 'Zmieniono dzień rezerwacji — poprzednie pozycje wyczyszczono i dodano nowy sprzęt.'
        : 'Dodano sprzęt do koszyka rezerwacji.';

    $respond(200, [
        'ok'      => true,
        'message' => $msg,
        'cart'    => $res['cart'],
    ], $redirectTo);
}

if ($action === 'remove') {
    $itemKey     = trim((string)($_POST['item_key'] ?? ''));
    $equipmentId = (int)filter_var($_POST['equipment_id'] ?? 0, FILTER_VALIDATE_INT);
    $slotNo      = (int)filter_var($_POST['slot_no'] ?? 0, FILTER_VALIDATE_INT);

    $cart = removeFromReservationCart($itemKey, $equipmentId, $slotNo);
    $respond(200, [
        'ok'      => true,
        'message' => 'Usunięto pozycję z koszyka.',
        'cart'    => $cart,
    ], $redirectTo);
}

if ($action === 'clear') {
    clearReservationCart();
    $respond(200, [
        'ok'      => true,
        'message' => 'Wyczyszczono koszyk rezerwacji.',
        'cart'    => getReservationCart(),
    ], $redirectTo);
}

if ($action !== 'checkout') {
    $respond(422, ['ok' => false, 'error' => 'Nieznana akcja koszyka.'], $redirectTo);
}

// 3. Finalizacja koszyka -> createCartReservation()
$cart = getReservationCart();
$reservationDate = $cart['date'];
$items = array_values($cart['items']);

if ($reservationDate === null || empty($items)) {
    $respond(422, ['ok' => false, 'error' => 'Koszyk rezerwacji jest pusty.'], $redirectTo);
}

// target_user_id wyłącznie dla admina (rola 1)
$requestedUserId = null;
if ($actorRole === 1 && isset($_POST['target_user_id']) && $_POST['target_user_id'] !== '') {
    $parsedTarget = filter_var($_POST['target_user_id'], FILTER_VALIDATE_INT);
    if ($parsedTarget === false || $parsedTarget <= 0) {
        $respond(422, ['ok' => false, 'error' => 'Wybrano nieprawidłowego użytkownika.'], $redirectTo);
    }
    $requestedUserId = $parsedTarget;
}

$notes = isset($_POST['notes']) ? trim((string)$_POST['notes']) : null;
if ($notes !== null && mb_strlen($notes, 'UTF-8') > 500) {
    $notes = mb_substr($notes, 0, 500, 'UTF-8');
}

try {
    $conn = new PDO(
        "mysql:host={$dbserver};dbname={$dbbasename};charset=utf8mb4",
        $dbuser,
        $dbpass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $result = createCartReservation(
        $conn,
        $actorUserId,
        $actorRole,
        $requestedUserId,
        $reservationDate,
        $items,
        $notes
    );

    if (!$result['ok']) {
        $respond(409, ['ok' => false, 'error' => $result['error'] ?? 'Nie udało się utworzyć rezerwacji.'], $redirectTo);
    }

    clearReservationCart();

    $respond(200, [
        'ok'             => true,
        'reservation_id' => $result['reservation_id'] ?? null,
        'message'        => 'Rezerwacja została utworzona.',
    ], $redirectTo);
} catch (Throwable $e) {
    error_log('api/rezerwacja.php checkout error: ' . $e->getMessage());
    $respond(500, ['ok' => false, 'error' => 'Wystąpił błąd serwera podczas finalizacji rezerwacji.'], $redirectTo);
}