<?php
session_start();

// Blokada: tylko zalogowany użytkownik z rolą Admin (0) ma tu wstęp
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] != 1) {
    header("Location: index.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="pl-PL">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
 <!--   <link rel="stylesheet" href="./css/darkstyles.css"> -->
    <title>Panel zarządzania użytkownikami</title>  
</head>
<body>
<?php
include 'dbconfig.php';
$lp=1;
try {
    // definiowanie połączenia z bazą danych
    $conn = new PDO("mysql:host=$dbserver;dbname=$dbbasename", $dbuser, $dbpass);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // przygotowanie i wykonanie zapytania SQL
    $sql = "SELECT user_id, surname, name, email, role, created_at FROM users ORDER BY surname ASC";
    // wykonanie zapytania
    $stmt = $conn->prepare($sql);
    $stmt->execute();
    // pobranie wyników zapytania
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    echo "Connection failed: " . $e->getMessage();  
}

?>
<!--    <div class="nav-bar">
            <a href="stronaglowna.php">Przejdź do strony głównej</a>
            <a href="admin_miejsca.php">Przejdź do Panelu Zarządzania Miejscami Parkingowymi</a>
            <a href="admin_rezerwacje.php">Przejdź do Panelu Zarządzania Rezerwacjami</a>
    </div> -->
    <div class="box">
        <h2 class="text-center">Lista użytkowników:</h2> <?php if (count($results) > 0): ?>
            <table>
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
                        <tr>
                            <td><?php echo $lp++; ?></td>
                            <td><span class="user-highlight"><?php echo htmlspecialchars($row['surname']); ?></span></td>
                            <td><?php echo htmlspecialchars($row['name']); ?></td>
                            <td><?php echo htmlspecialchars($row['email']); ?></td>
                            <!-- Tłumaczenie numeru roli na tekst -->
                            <?php
                                $rola_tekst = "Nieznana";
                                switch ($row['role']) {
                                    case 0: $rola_tekst = "Wykładowca"; break;
                                    case 1: $rola_tekst = "Administrator"; break;
                                }
                            ?>
                            <td><?php echo htmlspecialchars($rola_tekst); ?></td>
                            <td><?php echo htmlspecialchars($row['created_at']); ?></td>
                            <td>
                                <?php if ($row['role'] != 1): // Nie wyświetlaj przycisku "Usuń" dla administratorów ?>
                                    <form action="usunuzytkownika.php" method="POST" onsubmit="return confirm('Czy na pewno chcesz usunąć tego użytkownika?')" style="display: inline;">
                                        <input type="hidden" name="id" value="<?php echo htmlspecialchars($row['user_id']); ?>">
                                        <button type="submit" class="action-delete" style="background: none; border: none; padding: 0; color: #ff4d4d; cursor: pointer; font: inherit; text-decoration: underline;">
                                            Usuń
                                        </button>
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
    </div>
    <!-- Formularz dodawania nowego użytkownika -->
    <div class="box" style="max-width: 600px;">
        <h2 class="text-center">Dodaj użytkownika: </h2>
        <form action="dodajuzytkownika.php" method="POST" class="centered-form">
            <input type="email" placeholder="Podaj adres email (służy jako login)" name="email" autocomplete="off" required>
            <input type="text" placeholder="Podaj nazwisko" name="surname" autocomplete="off" required>
            <input type="text" placeholder="Podaj imię" name="name" autocomplete="off" required>
            <input type="password" placeholder="Podaj hasło" name="password" autocomplete="off" required>
            <label for="role">Wybierz rolę:</label>
                <select name="role" id="role" required>
                    <option value="0">Wykładowca</option>
                    <option value="1">Administrator</option>
                </select>
            <button type="submit" class="btn-submit" style="margin-top: 10px;">Dodaj użytkownika</button>
        </form>
    </div>

</body>
</html>

