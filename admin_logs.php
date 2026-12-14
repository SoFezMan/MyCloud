<?php declare(strict_types=1);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true || (string)($_SESSION['user'] ?? '') !== 'admin') {
    header('Location: index.php');
    exit();
}

require_once 'db.php';

$breakIns = [];
$biRes = $conn->query("SELECT id, username, ipaddress, datetime FROM break_ins ORDER BY datetime DESC LIMIT 100");
while ($biRes && ($row = $biRes->fetch_assoc())) {
    $breakIns[] = $row;
}

$guests = [];
$gRes = $conn->query("SELECT id, datetime, ipaddress, username, login_status, przegladarka FROM goscieportalu ORDER BY id DESC LIMIT 100");
while ($gRes && ($row = $gRes->fetch_assoc())) {
    $guests[] = $row;
}
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>MyCloud — Rejestr włamań i logowań</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" type="text/css" href="twoj_css.css">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.5.1.js"></script>
    <script src="twoj_js.js"></script>
</head>
<body onload="myLoadHeader()">
    <div id="myHeader"></div>

    <main>
        <section class="sekcja1">
            <h4 class="mb-3 text-danger">Rejestr prób włamań (tabela <code>break_ins</code>)</h4>
            <div class="table-responsive mb-4">
                <table class="table table-striped table-bordered align-middle">
                    <thead class="table-danger">
                        <tr>
                            <th>ID</th>
                            <th>Login</th>
                            <th>Adres IP</th>
                            <th>Data i godzina (3. błędna próba)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($breakIns) === 0): ?>
                            <tr><td colspan="4" class="text-center text-muted py-3">Brak zarejestrowanych prób włamań.</td></tr>
                        <?php else: ?>
                            <?php foreach ($breakIns as $bi): ?>
                                <tr>
                                    <td><?php echo (int)$bi['id']; ?></td>
                                    <td><strong><?php echo htmlspecialchars((string)$bi['username'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                    <td><code><?php echo htmlspecialchars((string)$bi['ipaddress'], ENT_QUOTES, 'UTF-8'); ?></code></td>
                                    <td><?php echo htmlspecialchars((string)$bi['datetime'], ENT_QUOTES, 'UTF-8'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <h4 class="mb-3">Historia logowań i wizyt (tabela <code>goscieportalu</code>)</h4>
            <div class="table-responsive">
                <table class="table table-striped table-bordered align-middle mb-0 small">
                    <thead class="table-primary">
                        <tr>
                            <th>ID</th>
                            <th>Data i godzina</th>
                            <th>Adres IP</th>
                            <th>Użytkownik</th>
                            <th>Status logowania</th>
                            <th>Przeglądarka</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($guests) === 0): ?>
                            <tr><td colspan="6" class="text-center text-muted py-3">Brak wpisów w historii.</td></tr>
                        <?php else: ?>
                            <?php foreach ($guests as $g): ?>
                                <tr>
                                    <td><?php echo (int)$g['id']; ?></td>
                                    <td><?php echo htmlspecialchars((string)$g['datetime'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><code><?php echo htmlspecialchars((string)$g['ipaddress'], ENT_QUOTES, 'UTF-8'); ?></code></td>
                                    <td><?php echo htmlspecialchars((string)($g['username'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>
                                        <?php
                                            $status = (string)($g['login_status'] ?? 'Wizyta');
                                            $badge = ($status === 'OK') ? 'bg-success' : (strpos($status, 'BŁĄD') !== false || $status === 'ZABLOKOWANE' ? 'bg-danger' : 'bg-secondary');
                                        ?>
                                        <span class="badge <?php echo $badge; ?>"><?php echo htmlspecialchars($status, ENT_QUOTES, 'UTF-8'); ?></span>
                                    </td>
                                    <td class="text-break"><?php echo htmlspecialchars((string)($g['przegladarka'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <?php require_once 'footer.php'; ?>
</body>
</html>