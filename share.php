<?php declare(strict_types=1);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header('Location: login.php');
    exit();
}

require_once 'db.php';
require_once 'cloud_helper.php';

$username  = (string)($_SESSION['user'] ?? '');
$userId    = (int)($_SESSION['user_id'] ?? 0);
$action    = (string)($_POST['action'] ?? '');
$returnDir = isset($_POST['return_dir']) ? sanitizeRelPath((string)$_POST['return_dir']) : '';

if ($action === 'remove') {
    $shareId = isset($_POST['share_id']) ? (int)$_POST['share_id'] : 0;
    if ($shareId > 0) {
        $del = $conn->prepare("DELETE FROM shares WHERE id = ? AND owner_id = ?");
        $del->bind_param("ii", $shareId, $userId);
        $del->execute();
        $del->close();
        $_SESSION['flash_success'] = 'Cofnięto udostępnienie.';
    }
    header('Location: shared.php');
    exit();
}

$redirect = 'index.php' . ($returnDir !== '' ? '?dir=' . urlencode($returnDir) : '');

if ($action === 'add') {
    $relPath      = isset($_POST['rel_path']) ? sanitizeRelPath((string)$_POST['rel_path']) : '';
    $sharedWithId = isset($_POST['shared_with_id']) ? (int)$_POST['shared_with_id'] : 0;

    if ($relPath === '' || $sharedWithId <= 0 || $sharedWithId === $userId) {
        $_SESSION['flash_error'] = 'Nieprawidłowe dane udostępniania.';
        header('Location: ' . $redirect);
        exit();
    }

    $baseDir = ensureUserHomeDir($username);
    $fullAbs = resolveSafePath($baseDir, $relPath);
    if ($fullAbs === null) {
        $_SESSION['flash_error'] = 'Wybrany plik lub folder nie istnieje.';
        header('Location: ' . $redirect);
        exit();
    }

    $isDir = is_dir($fullAbs) ? 1 : 0;
    $stmt = $conn->prepare("INSERT IGNORE INTO shares (owner_id, shared_with_id, rel_path, is_dir) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("iisi", $userId, $sharedWithId, $relPath, $isDir);
    $stmt->execute();
    $stmt->close();

    $_SESSION['flash_success'] = 'Udostępniono zasób: ' . basename($relPath);
}

header('Location: ' . $redirect);
exit();