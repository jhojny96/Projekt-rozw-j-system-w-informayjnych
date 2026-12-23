<?php
session_start();

// Blokada: tylko zalogowany użytkownik z rolą Admin (1) ma tu wstęp
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] != 1) {
    header("Location: index.php");
    exit();
}

include 'dbconfig.php';

$results = [];
$msg = $_GET['msg'] ?? null;
$error = $_GET['error'] ?? null;

try {
    $conn = new PDO("mysql:host=$dbserver;dbname=$dbbasename;charset=utf8mb4", $dbuser, $dbpass);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Obsługa akcji administratora (przed jakimkolwiek HTML!)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['equipment_id'])) {
        $equipment_id = filter_var($_POST['equipment_id'], FILTER_VALIDATE_INT);
        $action = $_POST['action'];

        if ($equipment_id === false || $equipment_id <= 0) {
            header("Location: admin_sprzet.php?error=" . urlencode("Identyfikator sprzętu musi być poprawną liczbą."));
            exit();
        }

        if ($action === 'repair') {
            $sql = "UPDATE equipment SET eq_status = 1 WHERE equipment_id = :equipment_id";
        } elseif ($action === 'restore') {
            $sql = "UPDATE equipment SET eq_status = 0 WHERE equipment_id = :equipment_id";
        } else {
            header("Location: admin_sprzet.php?error=" . urlencode("Nieprawidłowa akcja."));
            exit();
        }

        $stmt = $conn->prepare($sql);
        $stmt->bindParam(':equipment_id', $equipment_id, PDO::PARAM_INT);
        $stmt->execute();

        header("Location: admin_sprzet.php?msg=" . urlencode("Status sprzętu został zaktualizowany."));
        exit();
    }

    $sql = "SELECT equipment_id, eq_name, eq_type, eq_status, eq_reservationstatus FROM equipment ORDER BY equipment_id ASC";
    $stmt = $conn->prepare($sql);
    $stmt->execute();
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "Connection failed: " . $e->getMessage();
}

// Grupowanie sprzętu według typu (eq_type)
$groupedEquipment = [];
foreach ($results as $row) {
    $type = trim((string)($row['eq_type'] ?? ''));
    $typeKey = $type !== '' ? $type : 'Inne';
    $groupedEquipment[$typeKey][] = $row;
}
?>
<!DOCTYPE html>
<html lang="pl-PL">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- <link rel="stylesheet" href="./css/darkstyles.css"> -->
    <title>Panel zarządzania sprzętem</title>
</head>
<body>
    <h1>Panel zarządzania sprzętem</h1>

    <?php if ($msg !== null): ?>
        <p><?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>

    <?php if ($error !== null): ?>
        <p><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>

    <?php if (empty($groupedEquipment)): ?>
        <p>Brak sprzętu w bazie danych.</p>
    <?php else: ?>
        <?php foreach ($groupedEquipment as $typeName => $items): ?>
            <section>
                <h2><?= htmlspecialchars($typeName, ENT_QUOTES, 'UTF-8') ?></h2>
                <ul>
                    <?php foreach ($items as $item): ?>
                        <?php
                        $id = (int)$item['equipment_id'];
                        $name = (string)$item['eq_name'];
                        $status = (int)$item['eq_status'];
                        ?>
                        <li>
                            <span><?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?></span>
                            <span>(<?= $status === 1 ? 'W naprawie' : 'Sprawny' ?>)</span>

                            <form method="post" action="" style="display:inline;">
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
</body>
</html>