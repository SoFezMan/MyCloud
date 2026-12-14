<?php declare(strict_types=1);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$isLogged = isset($_SESSION['loggedin']) && $_SESSION['loggedin'] === true;
$isAdmin  = $isLogged && (string)($_SESSION['user'] ?? '') === 'admin';
?>
<header>
<div class="container">
<nav class="navbar navbar-expand-lg navbar-dark bg-primary fixed-top mt-0 mb-0 ms-0 me-0 pt-0 pb-0 ps-0 pe-0">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold ps-2" href="index.php">MyCloud</a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#main_nav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="main_nav">
            <?php if ($isLogged): ?>
                <ul class="navbar-nav me-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="index.php">Mój dysk</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="shared.php">Udostępnione dla mnie</a>
                    </li>
                    <?php if ($isAdmin): ?>
                        <li class="nav-item">
                            <a class="nav-link text-warning fw-semibold" href="admin_logs.php">Włamania i logi</a>
                        </li>
                    <?php endif; ?>
                </ul>
            <?php endif; ?>

            <ul class="navbar-nav ms-auto pe-2 align-items-center">
                <?php if ($isLogged): ?>
                    <li class="nav-item text-white me-3 d-flex align-items-center gap-2">
                        <?php
                            $avatar = !empty($_SESSION['avatar']) ? basename((string)$_SESSION['avatar']) : 'default.png';
                            $avatarPath = 'avatars/' . $avatar;
                            if (!file_exists($avatarPath)) {
                                $avatarPath = 'avatars/default.png';
                            }
                            if (file_exists($avatarPath)) {
                                echo '<img src="' . htmlspecialchars($avatarPath) . '" alt="avatar" width="26" height="26" class="rounded-circle bg-light" style="object-fit: cover;">';
                            }
                        ?>
                        <strong><?php echo htmlspecialchars((string)($_SESSION['user'] ?? '')); ?></strong>
                    </li>
                    <li class="nav-item">
                        <a class="btn btn-outline-light btn-sm" href="logout.php">Wyloguj</a>
                    </li>
                <?php else: ?>
                    <li class="nav-item">
                        <a class="btn btn-outline-light btn-sm me-2" href="login.php">Zaloguj</a>
                    </li>
                    <li class="nav-item">
                        <a class="btn btn-light btn-sm" href="rejestruj.php">Zarejestruj</a>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>
</div>
</header>