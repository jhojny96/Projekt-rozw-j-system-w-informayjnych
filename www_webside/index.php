<?php
declare(strict_types=1);

session_start();

if (!empty($_SESSION['user_id'])) {
    header('Location: stronaglowna.php');
    exit();
}

if (empty($_SESSION['login_csrf_token'])) {
    $_SESSION['login_csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="pl-PL">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System rezerwacji sprzętu laboratoryjnego</title>
    <link rel="stylesheet" href="./css/styles.css">
</head>
<body>
    <main class="container auth-container" id="login">
        <h1>Logowanie</h1>

        <?php if (!empty($_GET['error'])): ?>
            <p class="msg-error"><?= htmlspecialchars((string)$_GET['error'], ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>

        <form method="post" action="login.php" class="auth-form">
            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars((string)$_SESSION['login_csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
            >

            <label for="loginInput">Login (e-mail)</label>
            <input
                id="loginInput"
                type="text"
                placeholder="Podaj login"
                name="login"
                autocomplete="username"
                required
            >

            <label for="passInput">Hasło</label>
            <input
                id="passInput"
                type="password"
                placeholder="Wpisz hasło"
                name="pass"
                autocomplete="current-password"
                required
            >

            <button type="submit" class="btn-submit">Zaloguj</button>
        </form>
    </main>
</body>
</html>