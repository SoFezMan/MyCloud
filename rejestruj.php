<?php declare(strict_types=1);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>MyCloud — Rejestracja</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="twoj_css.css">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</head>
<body>
    <main class="container mt-5">
        <section class="sekcja1">
            <div class="row justify-content-center">
                <div class="col-md-5 col-lg-4">
                    <h4 class="mb-4 text-center">MyCloud — Rejestracja</h4>

                    <?php if (isset($_GET['error'])): ?>
                        <div class="alert alert-danger"><?php echo htmlspecialchars((string)$_GET['error']); ?></div>
                    <?php endif; ?>

                    <form id="registerForm" action="add.php" method="POST" enctype="multipart/form-data">
                        <div class="mb-3">
                            <label for="user" class="form-label">Login</label>
                            <input type="text" class="form-control" id="user" name="user" pattern="[a-zA-Z0-9_-]{3,30}" title="Dozwolone są wyłącznie litery (bez polskich znaków), cyfry, _ oraz - (3–30 znaków)." required>
                            <div class="form-text">Login będzie nazwą Twojego katalogu na serwerze (litery, cyfry, <code>_</code>, <code>-</code>).</div>
                        </div>
                        <div class="mb-3">
                            <label for="pass" class="form-label">Hasło</label>
                            <input type="password" class="form-control" id="pass" name="pass" required>
                        </div>
                        <div class="mb-3">
                            <label for="pass2" class="form-label">Powtórz hasło</label>
                            <input type="password" class="form-control" id="pass2" name="pass2" required>
                            <div class="invalid-feedback">Podane hasła nie są identyczne.</div>
                        </div>
                        <div class="mb-3">
                            <label for="avatar" class="form-label">Awatar (opcjonalnie)</label>
                            <input type="file" class="form-control" id="avatar" name="avatar" accept="image/*">
                        </div>
                        <button type="submit" class="btn btn-success w-100 mb-2">Zarejestruj konto</button>
                    </form>

                    <div class="text-center mt-3">
                        <span class="text-muted">Masz już konto?</span>
                        <a href="login.php" class="text-decoration-none">Zaloguj się</a>
                    </div>
                </div>
            </div>
        </section>
    </main>
    <?php require_once 'footer.php'; ?>

    <script>
    const form = document.getElementById('registerForm');
    const pass1 = document.getElementById('pass');
    const pass2 = document.getElementById('pass2');

    function validatePasswords() {
        if (pass2.value !== '' && pass1.value !== pass2.value) {
            pass2.classList.add('is-invalid');
            return false;
        }
        pass2.classList.remove('is-invalid');
        return true;
    }

    pass1.addEventListener('input', validatePasswords);
    pass2.addEventListener('input', validatePasswords);

    form.addEventListener('submit', function(e) {
        if (pass1.value !== pass2.value) {
            e.preventDefault();
            pass2.classList.add('is-invalid');
            pass2.focus();
        }
    });
    </script>
</body>
</html>