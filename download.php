<?php declare(strict_types=1);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    http_response_code(403);
    exit('Brak dostępu.');
}

require_once 'db.php';
require_once 'cloud_helper.php';

$viewerUsername = (string)($_SESSION['user'] ?? '');
$viewerId       = (int)($_SESSION['user_id'] ?? 0);
$relFile        = isset($_GET['file']) ? sanitizeRelPath((string)$_GET['file']) : '';
$inline         = isset($_GET['inline']) && $_GET['inline'] === '1';
$ownerIdParam   = isset($_GET['owner_id']) ? (int)$_GET['owner_id'] : 0;

if ($relFile === '') {
    http_response_code(400);
    exit('Nie wskazano pliku.');
}

$targetUsername = $viewerUsername;

// Dostęp do pliku udostępnionego przez innego użytkownika
if ($ownerIdParam > 0 && $ownerIdParam !== $viewerId) {
    if (!hasShareAccess($conn, $viewerId, $ownerIdParam, $relFile)) {
        http_response_code(403);
        exit('Brak uprawnień do tego pliku.');
    }
    $uStmt = $conn->prepare("SELECT username FROM users WHERE id = ? LIMIT 1");
    $uStmt->bind_param("i", $ownerIdParam);
    $uStmt->execute();
    $uRes = $uStmt->get_result();
    $uRow = $uRes ? $uRes->fetch_assoc() : null;
    $uStmt->close();

    if (!$uRow) {
        http_response_code(404);
        exit('Nie znaleziono właściciela pliku.');
    }
    $targetUsername = (string)$uRow['username'];
}

$baseDir  = getUserBaseDir($targetUsername);
$fullPath = resolveSafePath($baseDir, $relFile);

if ($fullPath === null || !is_file($fullPath)) {
    http_response_code(404);
    exit('Plik nie istnieje.');
}

$fileSize = (int)filesize($fullPath);
$fileName = basename($fullPath);

$ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
$mimeMap = [
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'gif'  => 'image/gif',
    'webp' => 'image/webp',
    'svg'  => 'image/svg+xml',
    'mp3'  => 'audio/mpeg',
    'wav'  => 'audio/wav',
    'ogg'  => 'audio/ogg',
    'm4a'  => 'audio/mp4',
    'mp4'  => 'video/mp4',
    'webm' => 'video/webm',
    'pdf'  => 'application/pdf',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
];
$mimeType = $mimeMap[$ext] ?? (function_exists('mime_content_type') ? (string)@mime_content_type($fullPath) : 'application/octet-stream');
if ($mimeType === '') {
    $mimeType = 'application/octet-stream';
}

// Wyczyszczenie buforów wyjściowych, aby plik binarny (np. PDF/DOCX) nie uległ uszkodzeniu
while (ob_get_level() > 0) {
    ob_end_clean();
}

$disposition = $inline ? 'inline' : 'attachment';
$safeAsciiName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $fileName);

header('Content-Type: ' . $mimeType);
header('Accept-Ranges: bytes');
header('Content-Disposition: ' . $disposition . '; filename="' . $safeAsciiName . '"; filename*=UTF-8\'\'' . rawurlencode($fileName));
header('X-Content-Type-Options: nosniff');

// Obsługa nagłówka Range dla płynnego odtwarzania audio/video w HTML5
$start = 0;
$end   = $fileSize - 1;

if ($inline && isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', (string)$_SERVER['HTTP_RANGE'], $matches)) {
    if ($matches[1] !== '') {
        $start = (int)$matches[1];
    }
    if ($matches[2] !== '') {
        $end = min((int)$matches[2], $fileSize - 1);
    }
    if ($start > $end || $start >= $fileSize) {
        http_response_code(416);
        header("Content-Range: bytes */$fileSize");
        exit;
    }
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$fileSize");
    header('Content-Length: ' . ($end - $start + 1));

    $fp = fopen($fullPath, 'rb');
    if ($fp !== false) {
        fseek($fp, $start);
        $remaining = $end - $start + 1;
        while ($remaining > 0 && !feof($fp)) {
            $chunk = fread($fp, min(8192, $remaining));
            if ($chunk === false) {
                break;
            }
            echo $chunk;
            $remaining -= strlen($chunk);
        }
        fclose($fp);
    }
    exit;
}

header('Content-Length: ' . $fileSize);
readfile($fullPath);
exit;