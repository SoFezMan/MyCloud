<?php declare(strict_types=1);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header('Location: login.php');
    exit();
}

require_once 'cloud_helper.php';

$username = (string)($_SESSION['user'] ?? '');
$baseDir  = ensureUserHomeDir($username);
$reqDir   = isset($_POST['dir']) ? sanitizeRelPath((string)$_POST['dir']) : '';
$redirect = 'index.php' . ($reqDir !== '' ? '?dir=' . urlencode($reqDir) : '');

if (!isset($_FILES['fileToUpload'])) {
    $_SESSION['flash_error'] = 'Nie wybrano pliku lub plik przekroczył limit serwera (post_max_size).';
    header('Location: ' . $redirect);
    exit();
}

$file = $_FILES['fileToUpload'];
if ((int)$file['error'] !== UPLOAD_ERR_OK) {
    $errors = [
        UPLOAD_ERR_INI_SIZE   => 'Plik przekracza limit upload_max_filesize serwera.',
        UPLOAD_ERR_FORM_SIZE  => 'Plik przekracza maksymalny rozmiar formularza.',
        UPLOAD_ERR_PARTIAL    => 'Plik został przesłany tylko częściowo.',
        UPLOAD_ERR_NO_FILE    => 'Nie wybrano żadnego pliku.',
        UPLOAD_ERR_NO_TMP_DIR => 'Brak katalogu tymczasowego na serwerze.',
        UPLOAD_ERR_CANT_WRITE => 'Błąd zapisu pliku na dysku serwera.',
    ];
    $_SESSION['flash_error'] = $errors[(int)$file['error']] ?? 'Wystąpił błąd podczas przesyłania pliku.';
    header('Location: ' . $redirect);
    exit();
}

$targetAbsDir = resolveSafePath($baseDir, $reqDir);
if ($targetAbsDir === null || !is_dir($targetAbsDir)) {
    $_SESSION['flash_error'] = 'Nieprawidłowy katalog docelowy.';
    header('Location: index.php');
    exit();
}

$originalName = basename((string)$file['name']);
$originalName = str_replace(["\0", '/', '\\'], '', $originalName);

if ($originalName === '' || $originalName === '.' || $originalName === '..') {
    $_SESSION['flash_error'] = 'Nieprawidłowa nazwa przesyłanego pliku.';
    header('Location: ' . $redirect);
    exit();
}

$destPath = $targetAbsDir . DIRECTORY_SEPARATOR . $originalName;

if (move_uploaded_file((string)$file['tmp_name'], $destPath)) {
    $_SESSION['flash_success'] = 'Plik „' . $originalName . '” został przesłany.';
} else {
    $_SESSION['flash_error'] = 'Nie udało się zapisać pliku na serwerze.';
}

header('Location: ' . $redirect);
exit();