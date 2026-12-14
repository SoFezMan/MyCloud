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

$userId = (int)($_SESSION['user_id'] ?? 0);
$flashSuccess = $_SESSION['flash_success'] ?? null;
unset($_SESSION['flash_success']);

// Podgląd wnętrza udostępnionego folderu
$browseShareId = isset($_GET['share_id']) ? (int)$_GET['share_id'] : 0;
$browseSub     = isset($_GET['sub']) ? sanitizeRelPath((string)$_GET['sub']) : '';
$activeShare   = null;
$sharedDirs    = [];
$sharedFiles   = [];
$parentSub     = '';

if ($browseShareId > 0) {
    $sStmt = $conn->prepare("SELECT s.id, s.owner_id, s.rel_path, s.is_dir, u.username AS owner_name FROM shares s JOIN users u ON s.owner_id = u.id WHERE s.id = ? AND s.shared_with_id = ? AND s.is_dir = 1 LIMIT 1");
    $sStmt->bind_param("ii", $browseShareId, $userId);
    $sStmt->execute();
    $sRes = $sStmt->get_result();
    $activeShare = $sRes ? $sRes->fetch_assoc() : null;
    $sStmt->close();

    if ($activeShare) {
        $ownerBase   = getUserBaseDir((string)$activeShare['owner_name']);
        $shareRoot   = sanitizeRelPath((string)$activeShare['rel_path']);
        $combinedRel = ($browseSub === '') ? $shareRoot : ($shareRoot . '/' . $browseSub);

        $shareRootAbs = resolveSafePath($ownerBase, $shareRoot);
        $targetAbs    = resolveSafePath($ownerBase, $combinedRel);

        if ($shareRootAbs !== null && $targetAbs !== null && is_dir($targetAbs) &&
            ($targetAbs === $shareRootAbs || strpos($targetAbs, $shareRootAbs . DIRECTORY_SEPARATOR) === 0)) {

            if ($browseSub !== '') {
                $parts = explode('/', $browseSub);
                array_pop($parts);
                $parentSub = implode('/', $parts);
            }

            $entries = @scandir($targetAbs);
            if ($entries !== false) {
                foreach ($entries as $entry) {
                    if ($entry === '.' || $entry === '..') {
                        continue;
                    }
                    $entryAbs = $targetAbs . DIRECTORY_SEPARATOR . $entry;
                    $entrySub = ($browseSub === '') ? $entry : ($browseSub . '/' . $entry);
                    $entryFullRel = $shareRoot . '/' . $entrySub;
                    if (is_dir($entryAbs)) {
                        $sharedDirs[] = [
                            'name'  => $entry,
                            'sub'   => $entrySub,
                            'mtime' => (int)@filemtime($entryAbs),
                        ];
                    } elseif (is_file($entryAbs)) {
                        $sharedFiles[] = [
                            'name'     => $entry,
                            'rel'      => $entryFullRel,
                            'size'     => (int)@filesize($entryAbs),
                            'mtime'    => (int)@filemtime($entryAbs),
                            'category' => getFileCategory($entry),
                        ];
                    }
                }
            }
        } else {
            $activeShare = null;
        }
    }
}

// Zasoby udostępnione dla mnie
$received = [];
$rStmt = $conn->prepare("SELECT s.id, s.owner_id, s.rel_path, s.is_dir, s.created_at, u.username AS owner_name FROM shares s JOIN users u ON s.owner_id = u.id WHERE s.shared_with_id = ? ORDER BY s.created_at DESC");
$rStmt->bind_param("i", $userId);
$rStmt->execute();
$rRes = $rStmt->get_result();
while ($rRes && ($row = $rRes->fetch_assoc())) {
    $received[] = $row;
}
$rStmt->close();

// Zasoby udostępnione przeze mnie
$given = [];
$gStmt = $conn->prepare("SELECT s.id, s.rel_path, s.is_dir, s.created_at, u.username AS target_name FROM shares s JOIN users u ON s.shared_with_id = u.id WHERE s.owner_id = ? ORDER BY s.created_at DESC");
$gStmt->bind_param("i", $userId);
$gStmt->execute();
$gRes = $gStmt->get_result();
while ($gRes && ($row = $gRes->fetch_assoc())) {
    $given[] = $row;
}
$gStmt->close();
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>MyCloud — Udostępnione</title>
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
            <?php if ($flashSuccess !== null): ?>
                <div class="alert alert-success py-2"><?php echo htmlspecialchars((string)$flashSuccess, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>

            <?php if ($activeShare): ?>
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <h4 class="mb-0">Udostępniony katalog: <strong><?php echo htmlspecialchars(basename((string)$activeShare['rel_path']), ENT_QUOTES, 'UTF-8'); ?></strong></h4>
                        <small class="text-muted">Właściciel: <?php echo htmlspecialchars((string)$activeShare['owner_name'], ENT_QUOTES, 'UTF-8'); ?><?php echo $browseSub !== '' ? ' / ' . htmlspecialchars($browseSub, ENT_QUOTES, 'UTF-8') : ''; ?></small>
                    </div>
                    <div class="d-flex gap-2">
                        <?php if ($browseSub !== ''): ?>
                            <a href="shared.php?share_id=<?php echo (int)$activeShare['id']; ?><?php echo $parentSub !== '' ? '&sub=' . urlencode($parentSub) : ''; ?>" class="btn btn-outline-secondary btn-sm">Poziom wyżej</a>
                        <?php endif; ?>
                        <a href="shared.php" class="btn btn-secondary btn-sm">← Lista udostępnionych</a>
                    </div>
                </div>

                <div class="table-responsive mb-4">
                    <table class="table table-hover table-bordered align-middle mb-0">
                        <thead class="table-primary">
                            <tr>
                                <th>Nazwa</th>
                                <th>Podgląd</th>
                                <th>Rozmiar</th>
                                <th>Data</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($sharedDirs) === 0 && count($sharedFiles) === 0): ?>
                                <tr><td colspan="4" class="text-center text-muted py-3">Ten katalog jest pusty.</td></tr>
                            <?php endif; ?>

                            <?php foreach ($sharedDirs as $sd): ?>
                                <tr>
                                    <td>
                                        <a href="shared.php?share_id=<?php echo (int)$activeShare['id']; ?>&sub=<?php echo urlencode($sd['sub']); ?>" class="file-link text-dark">
                                            📁 <?php echo htmlspecialchars($sd['name'], ENT_QUOTES, 'UTF-8'); ?>
                                        </a>
                                    </td>
                                    <td class="text-muted small">Podkatalog</td>
                                    <td>—</td>
                                    <td class="small"><?php echo date('Y-m-d H:i:s', $sd['mtime']); ?></td>
                                </tr>
                            <?php endforeach; ?>

                            <?php foreach ($sharedFiles as $sf): ?>
                                <?php
                                    $dlUrl = 'download.php?owner_id=' . (int)$activeShare['owner_id'] . '&file=' . urlencode($sf['rel']);
                                    $inUrl = $dlUrl . '&inline=1';
                                ?>
                                <tr>
                                    <td><a href="<?php echo htmlspecialchars($dlUrl, ENT_QUOTES, 'UTF-8'); ?>" class="file-link"><?php echo htmlspecialchars($sf['name'], ENT_QUOTES, 'UTF-8'); ?></a></td>
                                    <td>
                                        <?php if ($sf['category'] === 'image'): ?>
                                            <img src="<?php echo htmlspecialchars($inUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="" class="cloud-thumb">
                                        <?php elseif ($sf['category'] === 'audio'): ?>
                                            <audio controls preload="none" class="cloud-media-audio"><source src="<?php echo htmlspecialchars($inUrl, ENT_QUOTES, 'UTF-8'); ?>"></audio>
                                        <?php elseif ($sf['category'] === 'video'): ?>
                                            <video controls preload="none" class="cloud-media-video"><source src="<?php echo htmlspecialchars($inUrl, ENT_QUOTES, 'UTF-8'); ?>"></video>
                                        <?php else: ?>
                                            <span class="text-muted small">Pobierz klikając nazwę</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small"><?php echo formatFileSize($sf['size']); ?></td>
                                    <td class="small"><?php echo date('Y-m-d H:i:s', $sf['mtime']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <h4 class="mb-3">Udostępnione dla mnie</h4>
            <div class="table-responsive mb-4">
                <table class="table table-striped table-bordered align-middle">
                    <thead class="table-primary">
                        <tr>
                            <th>Nazwa zasobu</th>
                            <th>Typ</th>
                            <th>Właściciel</th>
                            <th>Data udostępnienia</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($received) === 0): ?>
                            <tr><td colspan="4" class="text-center text-muted py-3">Nikt jeszcze nie udostępnił Ci żadnych plików ani katalogów.</td></tr>
                        <?php else: ?>
                            <?php foreach ($received as $r): ?>
                                <tr>
                                    <td>
                                        <?php if ((int)$r['is_dir'] === 1): ?>
                                            <a href="shared.php?share_id=<?php echo (int)$r['id']; ?>" class="file-link text-dark">
                                                📁 <?php echo htmlspecialchars(basename((string)$r['rel_path']), ENT_QUOTES, 'UTF-8'); ?>
                                            </a>
                                        <?php else: ?>
                                            <a href="download.php?owner_id=<?php echo (int)$r['owner_id']; ?>&file=<?php echo urlencode((string)$r['rel_path']); ?>" class="file-link">
                                                📄 <?php echo htmlspecialchars(basename((string)$r['rel_path']), ENT_QUOTES, 'UTF-8'); ?>
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo (int)$r['is_dir'] === 1 ? 'Katalog' : 'Plik'; ?></td>
                                    <td><strong><?php echo htmlspecialchars((string)$r['owner_name'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                    <td class="small"><?php echo htmlspecialchars((string)$r['created_at'], ENT_QUOTES, 'UTF-8'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <h4 class="mb-3">Udostępnione przeze mnie</h4>
            <div class="table-responsive">
                <table class="table table-striped table-bordered align-middle mb-0">
                    <thead class="table-secondary">
                        <tr>
                            <th>Ścieżka</th>
                            <th>Typ</th>
                            <th>Udostępniono dla</th>
                            <th>Data</th>
                            <th class="text-center">Akcja</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($given) === 0): ?>
                            <tr><td colspan="5" class="text-center text-muted py-3">Nie udostępniasz obecnie żadnych plików ani katalogów.</td></tr>
                        <?php else: ?>
                            <?php foreach ($given as $g): ?>
                                <tr>
                                    <td><code><?php echo htmlspecialchars((string)$g['rel_path'], ENT_QUOTES, 'UTF-8'); ?></code></td>
                                    <td><?php echo (int)$g['is_dir'] === 1 ? 'Katalog' : 'Plik'; ?></td>
                                    <td><strong><?php echo htmlspecialchars((string)$g['target_name'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                    <td class="small"><?php echo htmlspecialchars((string)$g['created_at'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td class="text-center">
                                        <form action="share.php" method="POST" class="d-inline">
                                            <input type="hidden" name="action" value="remove">
                                            <input type="hidden" name="share_id" value="<?php echo (int)$g['id']; ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-sm">Cofnij</button>
                                        </form>
                                    </td>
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