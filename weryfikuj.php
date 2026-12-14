<?php declare(strict_types=1);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'db.php';
require_once 'cloud_helper.php';

$user = isset($_POST['user']) ? trim((string)$_POST['user']) : '';
$pass = isset($_POST['pass']) ? trim((string)$_POST['pass']) : '';
$ip   = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
$ua   = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
$now  = date('Y-m-d H:i:s');

function logLoginToGuests(mysqli $conn, string $now, string $ip, string $ua, string $username, string $status): void
{
    $stmt = $conn->prepare("INSERT INTO goscieportalu (datetime, ipaddress, przegladarka, username, login_status) VALUES (?, ?, ?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param("sssss", $now, $ip, $ua, $username, $status);
        $stmt->execute();
        $stmt->close();
    }
}

if ($user === '' || $pass === '') {
    header('Location: login.php?error=1');
    exit();
}

$stmt = $conn->prepare("SELECT id, username, password, avatar, failed_attempts, locked_until, last_breakin_at, last_breakin_ip, breakin_alert FROM users WHERE username = ? LIMIT 1");
$stmt->bind_param("s", $user);
$stmt->execute();
$result = $stmt->get_result();
$row = $result ? $result->fetch_assoc() : null;
$stmt->close();

if (!$row) {
    logLoginToGuests($conn, $now, $ip, $ua, $user, 'BŁĄD (brak konta)');
    header('Location: login.php?error=1');
    exit();
}

// Sprawdzenie aktywnej blokady 1-minutowej
if (!empty($row['locked_until'])) {
    $lockedTs = strtotime((string)$row['locked_until']);
    if ($lockedTs !== false && $lockedTs > time()) {
        $wait = $lockedTs - time();
        logLoginToGuests($conn, $now, $ip, $ua, $row['username'], 'ZABLOKOWANE');
        header('Location: login.php?locked=1&wait=' . $wait);
        exit();
    }
}

// Weryfikacja hasła
if (password_verify($pass, (string)$row['password']) || $pass === (string)$row['password']) {
    $resetStmt = $conn->prepare("UPDATE users SET failed_attempts = 0, locked_until = NULL, breakin_alert = 0 WHERE id = ?");
    $uid = (int)$row['id'];
    $resetStmt->bind_param("i", $uid);
    $resetStmt->execute();
    $resetStmt->close();

    $_SESSION['loggedin'] = true;
    $_SESSION['user']     = (string)$row['username'];
    $_SESSION['user_id']  = $uid;
    $_SESSION['avatar']   = (string)($row['avatar'] ?? 'default.png');
    $_SESSION['home_dir'] = (string)$row['username'];

    // Jeśli wcześniej nastąpiło 3-krotne błędne logowanie, przekaż czerwone ostrzeżenie
    if ((int)$row['breakin_alert'] === 1 && !empty($row['last_breakin_at'])) {
        $_SESSION['breakin_warning'] = [
            'at' => (string)$row['last_breakin_at'],
            'ip' => (string)($row['last_breakin_ip'] ?? 'nieznane'),
        ];
    }

    ensureUserHomeDir((string)$row['username']);
    logLoginToGuests($conn, $now, $ip, $ua, (string)$row['username'], 'OK');

    header('Location: index.php');
    exit();
}

// Błędne hasło
$attempts = (int)$row['failed_attempts'] + 1;
$uid = (int)$row['id'];

if ($attempts >= 3) {
    $lockUntil = date('Y-m-d H:i:s', time() + 60);
    $lockStmt = $conn->prepare("UPDATE users SET failed_attempts = 0, locked_until = ?, last_breakin_at = ?, last_breakin_ip = ?, breakin_alert = 1 WHERE id = ?");
    $lockStmt->bind_param("sssi", $lockUntil, $now, $ip, $uid);
    $lockStmt->execute();
    $lockStmt->close();

    $biStmt = $conn->prepare("INSERT INTO break_ins (username, ipaddress, datetime) VALUES (?, ?, ?)");
    $biStmt->bind_param("sss", $row['username'], $ip, $now);
    $biStmt->execute();
    $biStmt->close();

    logLoginToGuests($conn, $now, $ip, $ua, (string)$row['username'], 'BŁĄD (blokada 60s)');
    header('Location: login.php?locked=1&wait=60');
    exit();
} else {
    $updStmt = $conn->prepare("UPDATE users SET failed_attempts = ? WHERE id = ?");
    $updStmt->bind_param("ii", $attempts, $uid);
    $updStmt->execute();
    $updStmt->close();

    logLoginToGuests($conn, $now, $ip, $ua, (string)$row['username'], 'BŁĄD (' . $attempts . '/3)');
    $left = 3 - $attempts;
    header('Location: login.php?error=1&left=' . $left);
    exit();
}
?>