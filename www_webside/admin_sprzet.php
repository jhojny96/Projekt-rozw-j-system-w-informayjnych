<?php
declare(strict_types=1);

session_start();

// Blokada: tylko zalogowany użytkownik z rolą Admin (1) ma tu wstęp
if (!isset($_SESSION['user_id'], $_SESSION['role']) || (int)$_SESSION['role'] !== 1) {
    header('Location: index.php');
    exit();
}

require_once __DIR__ . '/dbconfig.php';
require_once __DIR__ . '/includes/rezerwacja.php';
require_once __DIR__ . '/includes/widok_sprzetu.php';
require_once __DIR__ . '/includes/rezerwacje_zakoncz.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$self = basename($_SERVER['PHP_SELF']);
$msg = isset($_GET['msg']) ? (string)$_GET['msg'] : null;
$error = isset($_GET['error']) ? (string)$_GET['error'] : null;

$results = [];
$usersList = [];
$defaultImage = './img/sprzet/default.png';
$lessonSlots = getLessonSlots();
$cart = getReservationCart();
$cartCount = count($cart['items']);

$tz = new DateTimeZone('Europe/Warsaw');

try {
    $conn = new PDO(
        "mysql:host={$dbserver};dbname={$dbbasename};charset=utf8mb4",
        $dbuser,
        $dbpass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    syncCompletedReservations($conn, $tz);

    // 1. Akcja administratora: zmiana eq_status (0 = sprawny, 1 = w naprawie)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['equipment_id'])) {
        $token = (string)($_POST['csrf_token'] ?? '');
        if (!hash_equals((string)$_SESSION['csrf_token'], $token)) {
            header("Location: {$self}?error=" . urlencode('Nieprawidłowy token CSRF.'));
            exit();
        }

        $equipmentId = filter_var($_POST['equipment_id'], FILTER_VALIDATE_INT);
        $action = (string)$_POST['action'];

        if ($equipmentId === false || $equipmentId <= 0) {
            header("Location: {$self}?error=" . urlencode('Identyfikator sprzętu musi być poprawną liczbą.'));
            exit();
        }

        if ($action === 'repair') {
            $newStatus = 1;
        } elseif ($action === 'restore') {
            $newStatus = 0;
        } else {
            header("Location: {$self}?error=" . urlencode('Nieprawidłowa akcja.'));
            exit();
        }

        $stmt = $conn->prepare('UPDATE equipment SET eq_status = :status WHERE equipment_id = :id');
        $stmt->execute([
            ':status' => $newStatus,
            ':id'     => $equipmentId,
        ]);

        header("Location: {$self}?msg=" . urlencode('Status sprzętu został zaktualizowany.'));
        exit();
    }

    // 2. Pobranie sprzętu i listy użytkowników (dla modala rezerwacji admina)
    $stmt = $conn->query(
        'SELECT equipment_id, eq_name, eq_type, eq_status
         FROM equipment
         ORDER BY eq_type ASC, eq_name ASC, equipment_id ASC'
    );
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Sprzęt, który ma dziś jeszcze co najmniej jeden aktywny/nadchodzący slot rezerwacji
    $now = new DateTimeImmutable('now', $tz);
    $todayStr = $now->format('Y-m-d');
    $nowTime = $now->format('H:i:s');

    syncCompletedReservations($conn, $tz);

    $reservedTodayIds = [];
    $busyTodaySql = "SELECT DISTINCT ri.equipment_id
                     FROM reservation_items ri
                     INNER JOIN reservations r ON r.reservation_id = ri.reservation_id
                     WHERE r.reservation_date = :today
                       AND ri.slot_end > :now_time
                       AND ri.item_status = 'active'
                       AND r.status = 'active'";
    $busyTodayStmt = $conn->prepare($busyTodaySql);
    $busyTodayStmt->execute([
        ':today'    => $todayStr,
        ':now_time' => $nowTime,
    ]);
    foreach ($busyTodayStmt->fetchAll(PDO::FETCH_COLUMN) as $eqId) {
        $reservedTodayIds[(int)$eqId] = true;
    }

    $usersStmt = $conn->query('SELECT user_id, email FROM users ORDER BY email ASC');
    $usersList = $usersStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = 'Błąd połączenia z bazą danych: ' . $e->getMessage();
}

// Grupowanie sprzętu według typu (eq_type)
$groupedEquipment = [];
foreach ($results as $row) {
    $type = trim((string)($row['eq_type'] ?? ''));
    $typeKey = $type !== '' ? $type : 'Inne';
    $groupedEquipment[$typeKey][] = $row;
}

// Nazwy sprzętu do podsumowania koszyka w sesji
$equipmentNames = [];
foreach ($results as $row) {
    $equipmentNames[(int)$row['equipment_id']] = (string)$row['eq_name'];
}
?>
<!DOCTYPE html>
<html lang="pl-PL">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="./css/styles.css">
    <title>Panel zarządzania sprzętem</title>
</head>
<body>
    <header class="page-header">
        <h1>Panel zarządzania sprzętem</h1>
        <button type="button" id="openCartModalBtn" class="cart-trigger">
            Koszyk rezerwacji (<span id="cartCountBadge"><?= $cartCount ?></span>)
        </button>
    </header>

    <?php if ($msg !== null && $msg !== ''): ?>
        <p class="msg-success"><?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>

    <?php if ($error !== null && $error !== ''): ?>
        <p class="msg-error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>

    <?php if (empty($groupedEquipment)): ?>
        <p>Brak sprzętu w bazie danych.</p>
    <?php else: ?>
        <?php foreach ($groupedEquipment as $typeName => $items): ?>
            <?php $typeImage = resolveEquipmentImage($typeName, $defaultImage); ?>
            <section class="eq-section">
                <h2><?= htmlspecialchars($typeName, ENT_QUOTES, 'UTF-8') ?></h2>
                <ul class="eq-grid">
                    <?php foreach ($items as $item): ?>
                        <?php
                        $id = (int)$item['equipment_id'];
                        $name = (string)$item['eq_name'];
                        $status = (int)$item['eq_status'];
                        $reserved = isset($reservedTodayIds[$id]) ? 1 : 0;
                        $state = getEquipmentTileState($status, $reserved);
                        ?>
                        <li>
                            <button
                                type="button"
                                class="eq-tile <?= $state['class'] ?>"
                                data-eq-id="<?= $id ?>"
                                data-eq-name="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>"
                                data-eq-type="<?= htmlspecialchars($typeName, ENT_QUOTES, 'UTF-8') ?>"
                                data-eq-status="<?= $status ?>"
                                data-eq-reserved="<?= $reserved ?>"
                                data-modal-mode="<?= $state['mode'] ?>"
                            >
                                <img
                                    src="<?= htmlspecialchars($typeImage, ENT_QUOTES, 'UTF-8') ?>"
                                    alt="<?= htmlspecialchars($typeName, ENT_QUOTES, 'UTF-8') ?>"
                                    class="eq-tile-img"
                                    onerror="this.onerror=null;this.src='<?= htmlspecialchars($defaultImage, ENT_QUOTES, 'UTF-8') ?>';"
                                >
                                <span class="eq-tile-label"><?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="eq-tile-status">(<?= $state['label'] ?>)</span>
                            </button>

                            <form method="post" action="" class="eq-admin-form">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)$_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="equipment_id" value="<?= $id ?>">
                                <?php if ($status === 0): ?>
                                    <button type="submit" name="action" value="repair">Odeślij do naprawy</button>
                                <?php else: ?>
                                    <button type="submit" name="action" value="restore">Przywróć do zasobów</button>
                                <?php endif; ?>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>

    <!-- Modal kafelka: naprawa albo dodanie do koszyka rezerwacji -->
    <dialog id="eqModal" class="eq-modal" aria-labelledby="eqModalTitle">
        <div class="eq-modal__box">
            <div class="eq-modal__header">
                <h2 id="eqModalTitle" class="eq-modal__title"></h2>
                <button type="button" id="eqModalClose" class="eq-modal__close" aria-label="Zamknij">×</button>
            </div>

            <p id="eqModalMeta" class="eq-modal__meta"></p>

            <div id="eqRepairView" class="eq-modal__view" hidden>
                <p>Ten egzemplarz jest obecnie w naprawie. Nie można go dodać do rezerwacji.</p>
            </div>

            <div id="eqReserveView" class="eq-modal__view" hidden>
                <p id="eqReserveHint" class="eq-modal__hint" hidden>
                    Uwaga: sprzęt ma aktywną lub przyszłą rezerwację — sprawdź dostępność slotu.
                </p>
                <p id="eqBusySlotsNote" class="eq-modal__hint" hidden></p>                   
                <form id="eqAddToCartForm" method="post" action="./api/rezerwacja.php" class="eq-modal__form">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)$_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="redirect_to" value="<?= htmlspecialchars($self, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="cart_action" value="add">
                    <input type="hidden" id="reserveEquipmentId" name="equipment_id">

                    <label for="reserveDate">Dzień rezerwacji</label>
                    <input
                        type="date"
                        id="reserveDate"
                        name="reservation_date"
                        value="<?= htmlspecialchars((string)($cart['date'] ?? date('Y-m-d')), ENT_QUOTES, 'UTF-8') ?>"
                        required
                    >

                    <fieldset class="slot-picker">
                        <legend>Godziny lekcyjne (możesz wybrać kilka)</legend>
                        <div class="slot-picker__tools">
                            <button type="button" id="clearSlotsBtn">Odznacz</button>
                        </div>
                        <div class="slot-picker__grid">
                            <?php foreach ($lessonSlots as $slotNo => $slot): ?>
                            <label class="slot-chip">
                                <input type="checkbox" name="slot_nos[]" value="<?= $slotNo ?>">
                                <span><?= htmlspecialchars($slot['label'], ENT_QUOTES, 'UTF-8') ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>

                    <button type="submit" id="eqAddToCartSubmit">Dodaj do rezerwacji</button>
                </form>
            </div>

            <div class="eq-modal__footer">
                <button type="button" id="eqModalCancel">Zamknij</button>
            </div>
        </div>
    </dialog>

    <!-- Modal podsumowania i finalizacji koszyka -->
    <dialog id="cartModal" class="eq-modal" aria-labelledby="cartModalTitle">
        <div class="eq-modal__box">
            <div class="eq-modal__header">
                <h2 id="cartModalTitle" class="eq-modal__title">Podsumowanie rezerwacji</h2>
                <button type="button" id="closeCartModalBtn" class="eq-modal__close" aria-label="Zamknij">×</button>
            </div>

            <p id="cartDateInfo" class="eq-modal__meta">
                <?php if ($cart['date'] !== null && $cartCount > 0): ?>
                    Dzień rezerwacji: <strong><?= htmlspecialchars($cart['date'], ENT_QUOTES, 'UTF-8') ?></strong>
                <?php else: ?>
                    Koszyk jest pusty.
                <?php endif; ?>
            </p>

            <div id="cartFeedback" class="eq-modal__feedback" hidden></div>

            <ul id="cartItemsList" class="cart-items">
                <?php foreach ($cart['items'] as $itemKey => $item): ?>
                    <?php
                    $eqId = (int)$item['equipment_id'];
                    $slotNo = (int)$item['slot_no'];
                    $eqName = $equipmentNames[$eqId] ?? "Sprzęt #{$eqId}";
                    $slotLabel = $lessonSlots[$slotNo]['label'] ?? "Slot {$slotNo}";
                    ?>
                    <li class="cart-item" data-item-key="<?= htmlspecialchars($itemKey, ENT_QUOTES, 'UTF-8') ?>">
                        <span class="cart-item__title">
                            <?= htmlspecialchars($eqName, ENT_QUOTES, 'UTF-8') ?>
                            <small>(<?= htmlspecialchars($slotLabel, ENT_QUOTES, 'UTF-8') ?>)</small>
                        </span>
                        <button type="button" class="cart-item__remove" data-remove-key="<?= htmlspecialchars($itemKey, ENT_QUOTES, 'UTF-8') ?>">Usuń</button>
                    </li>
                <?php endforeach; ?>
            </ul>

            <form id="cartCheckoutForm" method="post" action="./api/rezerwacja.php" class="eq-modal__form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)$_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="redirect_to" value="<?= htmlspecialchars($self, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="cart_action" value="checkout">

                <label for="cartTargetUser">Użytkownik (opcjonalnie)</label>
                <select id="cartTargetUser" name="target_user_id">
                    <option value="">— Dla mnie (admin) —</option>
                    <?php foreach ($usersList as $u): ?>
                        <option value="<?= (int)$u['user_id'] ?>">
                            <?= htmlspecialchars((string)$u['email'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label for="cartNotes">Notatka (opcjonalnie)</label>
                <textarea id="cartNotes" name="notes" rows="2" maxlength="500"></textarea>

                <div class="eq-modal__footer cart-actions">
                    <button type="button" id="cartClearBtn" <?= $cartCount === 0 ? 'disabled' : '' ?>>Wyczyść koszyk</button>
                    <button type="submit" id="cartCheckoutBtn" <?= $cartCount === 0 ? 'disabled' : '' ?>>Zarezerwuj / Finalizuj</button>
                </div>
            </form>
        </div>
    </dialog>

    <script>
    (() => {
        const SLOT_LABELS = {
            1: '8:00 - 9:30', 2: '9:45 - 11:15', 3: '11:30 - 13:00',
            4: '13:15 - 14:45', 5: '15:00 - 16:30', 6: '16:45 - 18:15', 7: '18:30 - 20:00',
        };

        const eqModal = document.getElementById('eqModal');
        const titleEl = document.getElementById('eqModalTitle');
        const metaEl = document.getElementById('eqModalMeta');
        const repairView = document.getElementById('eqRepairView');
        const reserveView = document.getElementById('eqReserveView');
        const reserveHint = document.getElementById('eqReserveHint');
        const reserveIdInput = document.getElementById('reserveEquipmentId');
        const addForm = document.getElementById('eqAddToCartForm');
        const eqCloseBtn = document.getElementById('eqModalClose');
        const eqCancelBtn = document.getElementById('eqModalCancel');

        const cartModal = document.getElementById('cartModal');
        const openCartBtn = document.getElementById('openCartModalBtn');
        const closeCartBtn = document.getElementById('closeCartModalBtn');
        const cartList = document.getElementById('cartItemsList');
        const cartDateInfo = document.getElementById('cartDateInfo');
        const cartBadge = document.getElementById('cartCountBadge');
        const cartFeedback = document.getElementById('cartFeedback');
        const cartClearBtn = document.getElementById('cartClearBtn');
        const checkoutForm = document.getElementById('cartCheckoutForm');
        const checkoutBtn = document.getElementById('cartCheckoutBtn');

        if (!eqModal || typeof eqModal.showModal !== 'function') return;

        const csrfToken = checkoutForm?.querySelector('input[name="csrf_token"]')?.value || '';
        const endpointUrl = addForm?.getAttribute('action') || './api/rezerwacja.php';
        const knownNames = {};

        cartList?.querySelectorAll('.cart-item').forEach((li) => {
            const key = li.dataset.itemKey;
            const titleNode = li.querySelector('.cart-item__title');
            if (key && titleNode) {
                const clone = titleNode.cloneNode(true);
                clone.querySelector('small')?.remove();
                knownNames[key] = clone.textContent.trim();
            }
        });

        function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, (ch) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;',
    }[ch]));
}

        function showFeedback(text, isError = false) {
            if (!cartFeedback) return;
            cartFeedback.hidden = false;
            cartFeedback.textContent = text;
            cartFeedback.dataset.state = isError ? 'error' : 'ok';
        }

        async function postCart(payload) {
            const res = await fetch(endpointUrl, {
                method: 'POST',
                body: new URLSearchParams({ csrf_token: csrfToken, ...payload }),
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            });
            const data = await res.json().catch(() => ({ ok: false, error: 'Błąd odpowiedzi serwera.' }));
            if (!res.ok || !data.ok) throw new Error(data.error || 'Operacja nie powiodła się.');
            return data;
        }

        function renderCart(cart) {
            const entries = cart?.items && typeof cart.items === 'object' ? Object.entries(cart.items) : [];
            if (cartBadge) cartBadge.textContent = String(entries.length);
            if (cartDateInfo) {
                cartDateInfo.innerHTML = (cart?.date && entries.length > 0)
                    ? `Dzień rezerwacji: <strong>${escapeHtml(cart.date)}</strong>`
                    : 'Koszyk jest pusty.';
            }
            if (cartList) {
                cartList.innerHTML = '';
                for (const [key, item] of entries) {
                    const eqId = Number(item.equipment_id);
                    const slotNo = Number(item.slot_no);
                    const name = knownNames[key] || knownNames[eqId] || `Sprzęt #${eqId}`;
                    const li = document.createElement('li');
                    li.className = 'cart-item';
                    li.dataset.itemKey = key;
                    li.innerHTML = `
                        <span class="cart-item__title">${escapeHtml(name)} <small>(${escapeHtml(SLOT_LABELS[slotNo] || `Slot ${slotNo}`)})</small></span>
                        <button type="button" class="cart-item__remove" data-remove-key="${escapeHtml(key)}">Usuń</button>
                    `;
                    cartList.appendChild(li);
                }
            }
            if (cartClearBtn) cartClearBtn.disabled = entries.length === 0;
            if (checkoutBtn) checkoutBtn.disabled = entries.length === 0;
        }

        document.addEventListener('click', (event) => {
            const tile = event.target.closest('.eq-tile');
            if (!tile) return;

            const id = tile.dataset.eqId || '';
            const name = tile.dataset.eqName || 'Sprzęt';
            const type = tile.dataset.eqType || '';
            const status = Number(tile.dataset.eqStatus || 0);
            const reserved = Number(tile.dataset.eqReserved || 0);
            const mode = tile.dataset.modalMode || (status === 1 ? 'repair' : 'reserve');

            knownNames[id] = name;
            titleEl.textContent = name;
            metaEl.textContent = type ? `${type}` : '';

            const isRepair = mode === 'repair' || status === 1;
            repairView.hidden = !isRepair;
            reserveView.hidden = isRepair;

            if (!isRepair) {
                reserveIdInput.value = id;
                reserveHint.hidden = reserved !== 1;
                resetSlotPicker();
                eqModal.showModal();
                refreshBusySlots();
                return;
            }

            eqModal.showModal();
        });

        eqCloseBtn?.addEventListener('click', () => eqModal.close());
        eqCancelBtn?.addEventListener('click', () => eqModal.close());
        eqModal.addEventListener('click', (e) => { if (e.target === eqModal) eqModal.close(); });

        openCartBtn?.addEventListener('click', () => {
            if (cartFeedback) cartFeedback.hidden = true;
            cartModal?.showModal();
        });
        closeCartBtn?.addEventListener('click', () => cartModal?.close());
        cartModal?.addEventListener('click', (e) => { if (e.target === cartModal) cartModal.close(); });

        cartList?.addEventListener('click', async (event) => {
            const btn = event.target.closest('[data-remove-key]');
            if (!btn) return;
            btn.disabled = true;
            try {
                const data = await postCart({ cart_action: 'remove', item_key: btn.dataset.removeKey || '' });
                renderCart(data.cart);
                showFeedback(data.message || 'Usunięto pozycję.', false);
            } catch (err) {
                btn.disabled = false;
                showFeedback(err.message, true);
            }
        });

        cartClearBtn?.addEventListener('click', async () => {
            cartClearBtn.disabled = true;
            try {
                const data = await postCart({ cart_action: 'clear' });
                renderCart(data.cart);
                showFeedback(data.message || 'Wyczyszczono koszyk.', false);
            } catch (err) {
                cartClearBtn.disabled = false;
                showFeedback(err.message, true);
            }
        });

        checkoutForm?.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (checkoutBtn) checkoutBtn.disabled = true;
            try {
                const res = await fetch(checkoutForm.action, {
                    method: 'POST',
                    body: new FormData(checkoutForm),
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                });
                const data = await res.json().catch(() => ({ ok: false, error: 'Błąd odpowiedzi serwera.' }));
                if (!res.ok || !data.ok) throw new Error(data.error || 'Nie udało się sfinalizować rezerwacji.');

                renderCart({ date: null, items: {} });
                showFeedback(data.message || 'Rezerwacja została utworzona.', false);
                setTimeout(() => { cartModal?.close(); window.location.reload(); }, 600);
            } catch (err) {
                if (checkoutBtn) checkoutBtn.disabled = false;
                showFeedback(err.message, true);
            }
        });

        const clearSlotsBtn = document.getElementById('clearSlotsBtn');
        clearSlotsBtn?.addEventListener('click', () => {
            addForm?.querySelectorAll('input[name="slot_nos[]"]').forEach((cb) => {
            cb.checked = false;
            });
        });

        const reserveDateInput = document.getElementById('reserveDate');
const addSubmitBtn = document.getElementById('eqAddToCartSubmit');
const busySlotsNote = document.getElementById('eqBusySlotsNote'); // opcjonalny <p> w #eqReserveView
let busySlotsRequestSeq = 0;

function getSlotCheckboxes() {
    return [...(addForm?.querySelectorAll('input[name="slot_nos[]"]') || [])];
}

function resetSlotPicker() {
    getSlotCheckboxes().forEach((cb) => {
        cb.checked = false;
        cb.disabled = false;
        cb.closest('label')?.classList.remove('slot-chip--busy', 'slot-chip--past');
    });
    if (addSubmitBtn) addSubmitBtn.disabled = false;
    if (busySlotsNote) {
        busySlotsNote.hidden = true;
        busySlotsNote.textContent = '';
    }
}

function applyBusySlots(busySlots, inRepair = false, pastSlots = [], pastDate = false) {
    const busySet = new Set((busySlots || []).map(Number));
    const pastSet = new Set((pastSlots || []).map(Number));
    const checkboxes = getSlotCheckboxes();

    checkboxes.forEach((cb) => {
        const slotNo = Number(cb.value);
        const isBusy = busySet.has(slotNo);
        const isPast = pastSet.has(slotNo);
        const isDisabled = inRepair || isBusy || isPast;

        if (isDisabled) {
            cb.checked = false;
        }
        cb.disabled = isDisabled;

        const label = cb.closest('label');
        label?.classList.toggle('slot-chip--busy', isBusy);
        label?.classList.toggle('slot-chip--past', isPast);
    });

    const hasAnyFree = !inRepair && checkboxes.some((cb) => !cb.disabled);
    if (addSubmitBtn) addSubmitBtn.disabled = !hasAnyFree;

    if (busySlotsNote) {
        const parts = [];
        if (inRepair) {
            parts.push('Sprzęt jest w naprawie — brak dostępnych slotów.');
        } else if (pastDate) {
            parts.push('Wybrany dzień już minął.');
        } else if (pastSet.size > 0) {
            const pastLabels = [...pastSet].sort((a, b) => a - b).map((n) => SLOT_LABELS[n] || `Slot ${n}`);
            parts.push(`Minione dzisiaj: ${pastLabels.join(', ')}.`);
        }

        if (!inRepair && busySet.size > 0) {
            const busyLabels = [...busySet].sort((a, b) => a - b).map((n) => SLOT_LABELS[n] || `Slot ${n}`);
            parts.push(`Zajęte w bazie: ${busyLabels.join(', ')}.`);
        }

        busySlotsNote.hidden = parts.length === 0;
        busySlotsNote.textContent = parts.join(' ');
    }
}

async function refreshBusySlots() {
    const eqId = reserveIdInput?.value || '';
    const dateVal = reserveDateInput?.value || '';
    if (!eqId || !dateVal || reserveView?.hidden) return;

    const seq = ++busySlotsRequestSeq;
    getSlotCheckboxes().forEach((cb) => { cb.disabled = true; });
    if (addSubmitBtn) addSubmitBtn.disabled = true;

    try {
        const params = new URLSearchParams({ equipment_id: eqId, reservation_date: dateVal });
        const res = await fetch(`./api/zajete_miejsca.php?${params.toString()}`, {
            headers: { 'Accept': 'application/json' },
        });
        const data = await res.json().catch(() => ({ ok: false, error: 'Błąd odpowiedzi serwera.' }));
        if (!res.ok || !data.ok) throw new Error(data.error || 'Nie udało się pobrać dostępności.');

        if (seq !== busySlotsRequestSeq) return;
        applyBusySlots(
            data.busy_slots,
            Boolean(data.in_repair),
            data.past_slots,
            Boolean(data.past_date)
        );
    } catch (err) {
        if (seq !== busySlotsRequestSeq) return;
        resetSlotPicker();
        if (busySlotsNote) {
            busySlotsNote.hidden = false;
            busySlotsNote.textContent = err.message || 'Nie udało się sprawdzić zajętości.';
        }
    }
}

reserveDateInput?.addEventListener('change', refreshBusySlots);

    addForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const eqId = reserveIdInput.value;
    const dateVal = document.getElementById('reserveDate')?.value || '';
    const checkedSlots = [...addForm.querySelectorAll('input[name="slot_nos[]"]:checked')].map((cb) => cb.value);

    if (!checkedSlots.length) {
        alert('Wybierz przynajmniej jeden przedział godzinowy.');
        return;
    }

    try {
        let lastData = null;
        for (const slotNo of checkedSlots) {
            const body = new URLSearchParams({
                csrf_token: csrfToken,
                cart_action: 'add',
                equipment_id: eqId,
                reservation_date: dateVal,
                slot_no: slotNo,
            });
            const res = await fetch(endpointUrl, {
                method: 'POST',
                body,
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            });
            const data = await res.json().catch(() => ({ ok: false, error: 'Błąd odpowiedzi serwera.' }));
            if (!res.ok || !data.ok) throw new Error(data.error || 'Nie udało się dodać slotu.');
            knownNames[`${eqId}:${slotNo}`] = titleEl.textContent || `Sprzęt #${eqId}`;
            lastData = data;
        }

        if (lastData?.cart) renderCart(lastData.cart);
        eqModal.close();
        alert(`Dodano sloty (${checkedSlots.length}) do koszyka.`);
    } catch (err) {
        alert(err.message);
    }
    });

    })();
    </script>
</body>
</html>