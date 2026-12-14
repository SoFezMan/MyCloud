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

$username = (string)($_SESSION['user'] ?? '');
$userId   = (int)($_SESSION['user_id'] ?? 0);

if ($userId === 0 && $username !== '') {
    $uStmt = $conn->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
    $uStmt->bind_param("s", $username);
    $uStmt->execute();
    $uRes = $uStmt->get_result();
    if ($uRow = $uRes->fetch_assoc()) {
        $userId = (int)$uRow['id'];
        $_SESSION['user_id'] = $userId;
    }
    $uStmt->close();
}

$baseDir = ensureUserHomeDir($username);
$_SESSION['home_dir'] = $username;

// Przełącznik trybu wyświetlania: media (miniatury/odtwarzacze) lub list (zwykła lista)
if (isset($_GET['view']) && in_array($_GET['view'], ['list', 'media'], true)) {
    $_SESSION['cloud_view'] = $_GET['view'];
}
$viewMode = (string)($_SESSION['cloud_view'] ?? 'media');

// Bieżący podkatalog
$reqDir = isset($_GET['dir']) ? sanitizeRelPath((string)$_GET['dir']) : '';
$currentAbsDir = resolveSafePath($baseDir, $reqDir);
if ($currentAbsDir === null || !is_dir($currentAbsDir)) {
    $reqDir = '';
    $currentAbsDir = resolveSafePath($baseDir, '');
}

$currentDepth = getRelDepth($reqDir);
$parentDir = '';
if ($reqDir !== '') {
    $parts = explode('/', $reqDir);
    array_pop($parts);
    $parentDir = implode('/', $parts);
}

// Jednorazowe czerwone ostrzeżenie o próbie włamania po wcześniejszej blokadzie
$breakinWarning = $_SESSION['breakin_warning'] ?? null;
unset($_SESSION['breakin_warning']);

// Komunikaty po operacjach
$flashSuccess = $_SESSION['flash_success'] ?? null;
$flashError   = $_SESSION['flash_error'] ?? null;
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

// Odczyt listy katalogów i plików
$dirs  = [];
$files = [];
$rawItems = ($currentAbsDir !== null) ? @scandir($currentAbsDir) : false;

if ($rawItems !== false) {
    foreach ($rawItems as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $fullPath = $currentAbsDir . DIRECTORY_SEPARATOR . $entry;
        $relPath  = ($reqDir === '') ? $entry : ($reqDir . '/' . $entry);
        $mtime    = (int)@filemtime($fullPath);

        if (is_dir($fullPath)) {
            $dirs[] = [
                'name'  => $entry,
                'rel'   => $relPath,
                'mtime' => $mtime,
            ];
        } elseif (is_file($fullPath)) {
            $files[] = [
                'name'     => $entry,
                'rel'      => $relPath,
                'size'     => (int)@filesize($fullPath),
                'mtime'    => $mtime,
                'category' => getFileCategory($entry),
            ];
        }
    }
}

usort($dirs, static fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']));
usort($files, static fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']));

// Lista innych użytkowników do okna udostępniania
$otherUsers = [];
$usersStmt = $conn->prepare("SELECT id, username FROM users WHERE id != ? ORDER BY username ASC");
$usersStmt->bind_param("i", $userId);
$usersStmt->execute();
$usersRes = $usersStmt->get_result();
while ($usersRes && ($u = $usersRes->fetch_assoc())) {
    $otherUsers[] = $u;
}
$usersStmt->close();
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>MyCloud — Mój dysk</title>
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
            <?php if (is_array($breakinWarning)): ?>
                <div class="alert alert-danger border-danger fw-semibold" role="alert">
                    UWAGA! Wykryto wcześniejsze 3-krotne błędne logowanie na Twoje konto:
                    data i godzina: <strong><?php echo htmlspecialchars((string)$breakinWarning['at'], ENT_QUOTES, 'UTF-8'); ?></strong>,
                    adres IP: <strong><?php echo htmlspecialchars((string)$breakinWarning['ip'], ENT_QUOTES, 'UTF-8'); ?></strong>.
                </div>
            <?php endif; ?>

            <?php if ($flashSuccess !== null): ?>
                <div class="alert alert-success alert-dismissible fade show py-2" role="alert">
                    <?php echo htmlspecialchars((string)$flashSuccess, ENT_QUOTES, 'UTF-8'); ?>
                    <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Zamknij"></button>
                </div>
            <?php endif; ?>

            <?php if ($flashError !== null): ?>
                <div class="alert alert-danger alert-dismissible fade show py-2" role="alert">
                    <?php echo htmlspecialchars((string)$flashError, ENT_QUOTES, 'UTF-8'); ?>
                    <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Zamknij"></button>
                </div>
            <?php endif; ?>

            <!-- Pasek narzędzi dysku -->
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h4 class="mb-1">Mój dysk (<code>/<?php echo htmlspecialchars($username, ENT_QUOTES, 'UTF-8'); ?><?php echo $reqDir !== '' ? '/' . htmlspecialchars($reqDir, ENT_QUOTES, 'UTF-8') : ''; ?></code>)</h4>
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb mb-0 small">
                            <li class="breadcrumb-item">
                                <a href="index.php">Katalog główny</a>
                            </li>
                            <?php if ($reqDir !== ''): ?>
                                <?php
                                    $crumbs = explode('/', $reqDir);
                                    $accPath = '';
                                    foreach ($crumbs as $idx => $crumb):
                                        $accPath = ($accPath === '') ? $crumb : ($accPath . '/' . $crumb);
                                        $isLast = ($idx === count($crumbs) - 1);
                                ?>
                                    <li class="breadcrumb-item <?php echo $isLast ? 'active' : ''; ?>">
                                        <?php if ($isLast): ?>
                                            <?php echo htmlspecialchars($crumb, ENT_QUOTES, 'UTF-8'); ?>
                                        <?php else: ?>
                                            <a href="index.php?dir=<?php echo urlencode($accPath); ?>"><?php echo htmlspecialchars($crumb, ENT_QUOTES, 'UTF-8'); ?></a>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </ol>
                    </nav>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2">
                    <!-- Powrót poziom wyżej (tylko w podkatalogu) -->
                    <?php if ($reqDir !== ''): ?>
                        <a href="index.php<?php echo $parentDir !== '' ? '?dir=' . urlencode($parentDir) : ''; ?>" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1" title="Poziom wyżej">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 14 4 9 9 4"></polyline><path d="M20 20v-7a4 4 0 0 0-4-4H4"></path></svg>
                            Poziom wyżej
                        </a>
                    <?php endif; ?>

                    <!-- Tworzenie podkatalogu (ukrywane po osiągnięciu limitu 4 poziomów) -->
                    <?php if ($currentDepth < CLOUD_MAX_DEPTH): ?>
                        <button type="button" class="btn btn-outline-primary btn-sm d-inline-flex align-items-center gap-1" data-bs-toggle="modal" data-bs-target="#mkdirModal" title="Nowy podkatalog">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"></path><line x1="12" y1="11" x2="12" y2="17"></line><line x1="9" y1="14" x2="15" y2="14"></line></svg>
                            Nowy folder
                        </button>
                    <?php endif; ?>

                    <!-- Przesyłanie pliku (upload) -->
                    <button type="button" class="btn btn-primary btn-sm d-inline-flex align-items-center gap-1" data-bs-toggle="modal" data-bs-target="#uploadModal" title="Prześlij plik">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
                        Prześlij plik
                    </button>

                    <!-- Przełącznik widoku: lista vs miniatury/odtwarzacze -->
                    <div class="btn-group btn-group-sm" role="group" aria-label="Tryb widoku">
                        <a href="index.php?<?php echo http_build_query(['dir' => $reqDir, 'view' => 'list']); ?>" class="btn <?php echo $viewMode === 'list' ? 'btn-dark' : 'btn-outline-dark'; ?>">Lista</a>
                        <a href="index.php?<?php echo http_build_query(['dir' => $reqDir, 'view' => 'media']); ?>" class="btn <?php echo $viewMode === 'media' ? 'btn-dark' : 'btn-outline-dark'; ?>">Miniatury / Media</a>
                    </div>
                </div>
            </div>

            <!-- Tabela zawartości katalogu -->
            <div class="table-responsive">
                <table class="table table-hover table-bordered align-middle mb-0">
                    <thead class="table-primary">
                        <tr>
                            <th>Nazwa</th>
                            <?php if ($viewMode === 'media'): ?>
                                <th style="width: 260px;">Podgląd / Odtwarzacz</th>
                            <?php endif; ?>
                            <th style="width: 120px;">Rozmiar</th>
                            <th style="width: 170px;">Data utworzenia</th>
                            <th style="width: 170px;" class="text-center">Akcje</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($dirs) === 0 && count($files) === 0): ?>
                            <tr>
                                <td colspan="<?php echo $viewMode === 'media' ? '5' : '4'; ?>" class="text-center text-muted py-4">
                                    Ten katalog jest pusty. Użyj przycisków <strong>Nowy folder</strong> lub <strong>Prześlij plik</strong>.
                                </td>
                            </tr>
                        <?php endif; ?>

                        <!-- Podkatalogi -->
                        <?php foreach ($dirs as $d): ?>
                            <tr>
                                <td>
                                    <a href="index.php?dir=<?php echo urlencode($d['rel']); ?>" class="file-link d-inline-flex align-items-center gap-2 text-dark">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="#ffc107" stroke="#b8860b" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"></path></svg>
                                        <?php echo htmlspecialchars($d['name'], ENT_QUOTES, 'UTF-8'); ?>
                                    </a>
                                </td>
                                <?php if ($viewMode === 'media'): ?>
                                    <td class="text-muted small">Podkatalog</td>
                                <?php endif; ?>
                                <td class="text-muted">—</td>
                                <td class="small"><?php echo date('Y-m-d H:i:s', $d['mtime']); ?></td>
                                <td class="text-center">
                                    <div class="d-inline-flex gap-1">
                                        <button type="button" class="btn btn-outline-success btn-sm" title="Udostępnij folder"
                                            onclick="openShareModal('<?php echo htmlspecialchars($d['rel'], ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars($d['name'], ENT_QUOTES, 'UTF-8'); ?>', 1)">
                                            Udostępnij
                                        </button>
                                        <form action="delete.php" method="POST" class="d-inline" onsubmit="return confirm('Czy na pewno usunąć katalog „<?php echo htmlspecialchars($d['name'], ENT_QUOTES, 'UTF-8'); ?>” wraz z całą jego zawartością?');">
                                            <input type="hidden" name="target" value="<?php echo htmlspecialchars($d['rel'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <input type="hidden" name="return_dir" value="<?php echo htmlspecialchars($reqDir, ENT_QUOTES, 'UTF-8'); ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-sm" title="Usuń katalog">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"></path><path d="M10 11v6"></path><path d="M14 11v6"></path><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"></path></svg>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>

                        <!-- Pliki -->
                        <?php foreach ($files as $f): ?>
                            <?php
                                $downloadUrl = 'download.php?file=' . urlencode($f['rel']);
                                $inlineUrl   = 'download.php?file=' . urlencode($f['rel']) . '&inline=1';
                            ?>
                            <tr>
                                <td>
                                    <a href="<?php echo htmlspecialchars($downloadUrl, ENT_QUOTES, 'UTF-8'); ?>" class="file-link d-inline-flex align-items-center gap-2">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#0d6efd" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"></path><polyline points="13 2 13 9 20 9"></polyline></svg>
                                        <?php echo htmlspecialchars($f['name'], ENT_QUOTES, 'UTF-8'); ?>
                                    </a>
                                </td>

                                <?php if ($viewMode === 'media'): ?>
                                    <td>
                                        <?php if ($f['category'] === 'image'): ?>
                                            <img src="<?php echo htmlspecialchars($inlineUrl, ENT_QUOTES, 'UTF-8'); ?>"
                                                 alt="<?php echo htmlspecialchars($f['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                                 class="cloud-thumb"
                                                 onclick="openImagePreview('<?php echo htmlspecialchars($inlineUrl, ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars($f['name'], ENT_QUOTES, 'UTF-8'); ?>')">
                                        <?php elseif ($f['category'] === 'audio'): ?>
                                            <audio controls preload="none" class="cloud-media-audio">
                                                <source src="<?php echo htmlspecialchars($inlineUrl, ENT_QUOTES, 'UTF-8'); ?>">
                                            </audio>
                                        <?php elseif ($f['category'] === 'video'): ?>
                                            <video controls preload="none" class="cloud-media-video">
                                                <source src="<?php echo htmlspecialchars($inlineUrl, ENT_QUOTES, 'UTF-8'); ?>">
                                            </video>
                                        <?php else: ?>
                                            <span class="text-muted small">Plik do pobrania</span>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>

                                <td class="small"><?php echo formatFileSize($f['size']); ?></td>
                                <td class="small"><?php echo date('Y-m-d H:i:s', $f['mtime']); ?></td>
                                <td class="text-center">
                                    <div class="d-inline-flex gap-1">
                                        <button type="button" class="btn btn-outline-success btn-sm" title="Udostępnij plik"
                                            onclick="openShareModal('<?php echo htmlspecialchars($f['rel'], ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars($f['name'], ENT_QUOTES, 'UTF-8'); ?>', 0)">
                                            Udostępnij
                                        </button>
                                        <form action="delete.php" method="POST" class="d-inline" onsubmit="return confirm('Czy na pewno usunąć plik „<?php echo htmlspecialchars($f['name'], ENT_QUOTES, 'UTF-8'); ?>”?');">
                                            <input type="hidden" name="target" value="<?php echo htmlspecialchars($f['rel'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <input type="hidden" name="return_dir" value="<?php echo htmlspecialchars($reqDir, ENT_QUOTES, 'UTF-8'); ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-sm" title="Usuń plik">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"></path><path d="M10 11v6"></path><path d="M14 11v6"></path><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"></path></svg>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <!-- Modal: Tworzenie nowego podkatalogu -->
    <div class="modal fade" id="mkdirModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form action="mkdir.php" method="POST" class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Utwórz nowy podkatalog</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zamknij"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="dir" value="<?php echo htmlspecialchars($reqDir, ENT_QUOTES, 'UTF-8'); ?>">
                    <label for="folderName" class="form-label">Nazwa podkatalogu</label>
                    <input type="text" class="form-control" id="folderName" name="folder_name" maxlength="60" required placeholder="np. Dokumenty">
                    <div class="form-text">Poziom zagłębienia: <?php echo $currentDepth + 1; ?> z <?php echo CLOUD_MAX_DEPTH; ?>.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Anuluj</button>
                    <button type="submit" class="btn btn-primary btn-sm">Utwórz</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Przesyłanie pliku (upload) -->
    <div class="modal fade" id="uploadModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form action="upload.php" method="POST" enctype="multipart/form-data" class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Prześlij plik na serwer</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zamknij"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="dir" value="<?php echo htmlspecialchars($reqDir, ENT_QUOTES, 'UTF-8'); ?>">
                    <label for="fileToUpload" class="form-label">Wybierz plik z dysku lokalnego</label>
                    <input type="file" class="form-control" id="fileToUpload" name="fileToUpload" required>
                    <div class="form-text">Obsługiwane są dowolne typy plików (PDF, DOCX, JPG, PNG, MP3, MP4 itd.).</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Anuluj</button>
                    <button type="submit" class="btn btn-primary btn-sm">Prześlij</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Podgląd pełnego obrazu -->
    <div class="modal fade" id="imagePreviewModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title" id="imagePreviewTitle">Podgląd</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zamknij"></button>
                </div>
                <div class="modal-body text-center bg-dark p-2">
                    <img id="imagePreviewImg" src="" alt="" class="img-fluid" style="max-height: 80vh;">
                </div>
            </div>
        </div>
    </div>

    <!-- Modal: Udostępnianie pliku lub katalogu -->
    <div class="modal fade" id="shareModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form action="share.php" method="POST" class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Udostępnij zasób</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zamknij"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="add">
                    <input type="hidden" name="rel_path" id="shareRelPath">
                    <input type="hidden" name="is_dir" id="shareIsDir">
                    <input type="hidden" name="return_dir" value="<?php echo htmlspecialchars($reqDir, ENT_QUOTES, 'UTF-8'); ?>">

                    <p class="mb-2">Wybrany zasób: <strong id="shareItemName"></strong></p>

                    <?php if (count($otherUsers) > 0): ?>
                        <label for="sharedWithId" class="form-label">Wybierz użytkownika</label>
                        <select class="form-select" id="sharedWithId" name="shared_with_id" required>
                            <?php foreach ($otherUsers as $ou): ?>
                                <option value="<?php echo (int)$ou['id']; ?>"><?php echo htmlspecialchars((string)$ou['username'], ENT_QUOTES, 'UTF-8'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <div class="alert alert-warning mb-0">Brak innych użytkowników w bazie. Zarejestruj drugie konto (np. <code>test2</code>), aby udostępniać zasoby.</div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Zamknij</button>
                    <?php if (count($otherUsers) > 0): ?>
                        <button type="submit" class="btn btn-success btn-sm">Udostępnij</button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <?php require_once 'footer.php'; ?>

    <script>
    function openImagePreview(url, title) {
        document.getElementById('imagePreviewTitle').textContent = title;
        document.getElementById('imagePreviewImg').src = url;
        new bootstrap.Modal(document.getElementById('imagePreviewModal')).show();
    }

    function openShareModal(relPath, name, isDir) {
        document.getElementById('shareRelPath').value = relPath;
        document.getElementById('shareItemName').textContent = name;
        document.getElementById('shareIsDir').value = isDir;
        new bootstrap.Modal(document.getElementById('shareModal')).show();
    }
    </script>
</body>
</html>