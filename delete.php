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
$baseDir   = ensureUserHomeDir($username);
$targetRel = isset($_POST['target']) ? sanitizeRelPath((string)$_POST['target']) : '';
$returnDir = isset($_POST['return_dir']) ? sanitizeRelPath((string)$_POST['return_dir']) : '';
$redirect  = 'index.php' . ($returnDir !== '' ? '?dir=' . urlencode($returnDir) : '');

if ($targetRel === '') {
    $_SESSION['flash_error'] = 'Nie można usunąć katalogu głównego.';
    header('Location: ' . $redirect);
    exit();
}

$targetAbs = resolveSafePath($baseDir, $targetRel);
if ($targetAbs === null || $targetAbs === realpath($baseDir)) {
    $_SESSION['flash_error'] = 'Wybrany zasób nie istnieje.';
    header('Location: ' . $redirect);
    exit();
}

if (deleteRecursive($targetAbs)) {
    // Usunięcie powiązanych udostępnień z tabeli shares
    $likePrefix = $targetRel . '/%';
    $delStmt = $conn->prepare("DELETE FROM shares WHERE owner_id = ? AND (rel_path = ? OR rel_path LIKE ?)");
    if ($delStmt) {
        $delStmt->bind_param("iss", $userId, $targetRel, $likePrefix);
        $delStmt->execute();
        $delStmt->close();
    }
    $_SESSION['flash_success'] = 'Usunięto: ' . basename($targetRel);
} else {
    $_SESSION['flash_error'] = 'Nie udało się usunąć wybranego zasobu.';
}

header('Location: ' . $redirect);
exit();