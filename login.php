<?php declare(strict_types=1);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (isset($_SESSION['loggedin']) && $_SESSION['loggedin'] === true) {
    header('Location: index.php');
    exit();
}
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>MyCloud — Logowanie</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="twoj_css.css">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</head>
<body>
    <main class="container mt-5">
        <section class="sekcja1">
            <div class="row justify-content-center">
                <div class="col-md-5 col-lg-4">
                    <h4 class="mb-4 text-center">MyCloud — Logowanie</h4>

                    <?php if (isset($_GET['registered'])): ?>
                        <div class="alert alert-success">Konto oraz katalog macierzysty zostały utworzone. Możesz się zalogować.</div>
                    <?php endif; ?>

                    <?php if (isset($_GET['locked'])): ?>
                        <?php $wait = isset($_GET['wait']) ? max(1, (int)$_GET['wait']) : 60; ?>
                        <div class="alert alert-danger">
                            <strong>Konto zablokowane!</strong> Zbyt wiele nieudanych prób logowania. Spróbuj ponownie za <strong><?php echo $wait; ?> s</strong>.
                        </div>
                    <?php elseif (isset($_GET['error'])): ?>
                        <div class="alert alert-danger">
                            Błędny login lub hasło.
                            <?php if (isset($_GET['left'])): ?>
                                <br><small>Pozostało prób przed blokadą: <?php echo (int)$_GET['left']; ?></small>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <form action="weryfikuj.php" method="POST">
                        <div class="mb-3">
                            <label for="user" class="form-label">Login</label>
                            <input type="text" class="form-control" id="user" name="user" required>
                        </div>
                        <div class="mb-3">
                            <label for="pass" class="form-label">Hasło</label>
                            <input type="password" class="form-control" id="pass" name="pass" required>
                        </div>
                        <button type="submit" class="btn btn-primary w-100 mb-2">Zaloguj się</button>
                    </form>

                    <div class="text-center mt-3">
                        <span class="text-muted">Nie masz konta?</span>
                        <a href="rejestruj.php" class="text-decoration-none">Zarejestruj się</a>
                    </div>
                </div>
            </div>
        </section>
    </main>
    <?php require_once 'footer.php'; ?>
</body>
</html>