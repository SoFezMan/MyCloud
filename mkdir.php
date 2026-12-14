<?php declare(strict_types=1);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header('Location: login.php');
    exit();
}

require_once 'cloud_helper.php';

$username   = (string)($_SESSION['user'] ?? '');
$baseDir    = ensureUserHomeDir($username);
$reqDir     = isset($_POST['dir']) ? sanitizeRelPath((string)$_POST['dir']) : '';
$folderName = isset($_POST['folder_name']) ? trim((string)$_POST['folder_name']) : '';

$redirect = 'index.php' . ($reqDir !== '' ? '?dir=' . urlencode($reqDir) : '');

if (getRelDepth($reqDir) >= CLOUD_MAX_DEPTH) {
    $_SESSION['flash_error'] = 'Osiągnięto maksymalny poziom zagłębienia katalogów (' . CLOUD_MAX_DEPTH . ').';
    header('Location: ' . $redirect);
    exit();
}

if (!isValidFolderName($folderName)) {
    $_SESSION['flash_error'] = 'Nieprawidłowa nazwa podkatalogu. Użyj liter, cyfr, spacji, _ lub -.';
    header('Location: ' . $redirect);
    exit();
}

$parentAbs = resolveSafePath($baseDir, $reqDir);
if ($parentAbs === null || !is_dir($parentAbs)) {
    $_SESSION['flash_error'] = 'Nieprawidłowy katalog docelowy.';
    header('Location: index.php');
    exit();
}

$newDirPath = $parentAbs . DIRECTORY_SEPARATOR . $folderName;
if (file_exists($newDirPath)) {
    $_SESSION['flash_error'] = 'Podkatalog lub plik o tej nazwie już istnieje.';
    header('Location: ' . $redirect);
    exit();
}

if (@mkdir($newDirPath, 0755)) {
    $_SESSION['flash_success'] = 'Utworzono podkatalog: ' . $folderName;
} else {
    $_SESSION['flash_error'] = 'Nie udało się utworzyć podkatalogu.';
}

header('Location: ' . $redirect);
exit();