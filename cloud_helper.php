<?php declare(strict_types=1);

date_default_timezone_set('Europe/Warsaw');

const CLOUD_MAX_DEPTH = 4;
const CLOUD_RESERVED_NAMES = ['avatars', 'media', 'css', 'js', 'vendor', 'cgi-bin'];

function sanitizeRelPath(string $path): string
{
    $path = str_replace('\\', '/', trim($path));
    $parts = explode('/', $path);
    $clean = [];
    foreach ($parts as $part) {
        if ($part === '' || $part === '.' || $part === '..') {
            continue;
        }
        $clean[] = $part;
    }
    return implode('/', $clean);
}

function isValidFolderName(string $name): bool
{
    $name = trim($name);
    if ($name === '' || mb_strlen($name) > 60) {
        return false;
    }
    if ($name === '.' || $name === '..') {
        return false;
    }
    return preg_match('/^[a-zA-Z0-9ąćęłńóśźżĄĆĘŁŃÓŚŹŻ _-]+$/u', $name) === 1;
}

function getRelDepth(string $relPath): int
{
    $relPath = sanitizeRelPath($relPath);
    if ($relPath === '') {
        return 0;
    }
    return substr_count($relPath, '/') + 1;
}

function getUserBaseDir(string $username): string
{
    return __DIR__ . DIRECTORY_SEPARATOR . $username;
}

function ensureUserHomeDir(string $username): string
{
    $dir = getUserBaseDir($username);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

function resolveSafePath(string $baseDir, string $relPath): ?string
{
    $baseReal = realpath($baseDir);
    if ($baseReal === false) {
        return null;
    }
    $cleanRel = sanitizeRelPath($relPath);
    if ($cleanRel === '') {
        return $baseReal;
    }
    $target = $baseReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cleanRel);
    $targetReal = realpath($target);
    if ($targetReal === false) {
        return null;
    }
    if ($targetReal === $baseReal || strpos($targetReal, $baseReal . DIRECTORY_SEPARATOR) === 0) {
        return $targetReal;
    }
    return null;
}

function deleteRecursive(string $path): bool
{
    if (!file_exists($path) && !is_link($path)) {
        return false;
    }
    if (is_file($path) || is_link($path)) {
        return @unlink($path);
    }
    $items = @scandir($path);
    if ($items === false) {
        return false;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        deleteRecursive($path . DIRECTORY_SEPARATOR . $item);
    }
    return @rmdir($path);
}

function formatFileSize(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    if ($bytes < 1048576) {
        return number_format($bytes / 1024, 1, ',', ' ') . ' KB';
    }
    if ($bytes < 1073741824) {
        return number_format($bytes / 1048576, 2, ',', ' ') . ' MB';
    }
    return number_format($bytes / 1073741824, 2, ',', ' ') . ' GB';
}

function getFileCategory(string $filename): string
{
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'], true)) {
        return 'image';
    }
    if (in_array($ext, ['mp3', 'wav', 'ogg', 'm4a'], true)) {
        return 'audio';
    }
    if (in_array($ext, ['mp4', 'webm', 'ogv'], true)) {
        return 'video';
    }
    return 'other';
}

function hasShareAccess(mysqli $conn, int $viewerId, int $ownerId, string $relPath): bool
{
    $cleanRel = sanitizeRelPath($relPath);
    if ($cleanRel === '') {
        return false;
    }
    $parts = explode('/', $cleanRel);
    $candidates = [];
    $acc = '';
    foreach ($parts as $part) {
        $acc = ($acc === '') ? $part : ($acc . '/' . $part);
        $candidates[] = $acc;
    }
    $placeholders = implode(',', array_fill(0, count($candidates), '?'));
    $types = 'ii' . str_repeat('s', count($candidates));
    $sql = "SELECT id FROM shares WHERE owner_id = ? AND shared_with_id = ? AND rel_path IN ($placeholders) LIMIT 1";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return false;
    }
    $params = array_merge([$ownerId, $viewerId], $candidates);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $allowed = ($res && $res->num_rows > 0);
    $stmt->close();
    return $allowed;
}
?>