<?php declare(strict_types=1);
require_once 'db.php';
require_once 'cloud_helper.php';

$user  = isset($_POST['user']) ? trim((string)$_POST['user']) : '';
$pass  = isset($_POST['pass']) ? trim((string)$_POST['pass']) : '';
$pass2 = isset($_POST['pass2']) ? trim((string)$_POST['pass2']) : '';

if ($user === '' || $pass === '' || $pass2 === '') {
    header('Location: rejestruj.php?error=' . urlencode('Wszystkie pola są wymagane.'));
    exit();
}

if (!preg_match('/^[a-zA-Z0-9_-]{3,30}$/', $user)) {
    header('Location: rejestruj.php?error=' . urlencode('Login może zawierać tylko litery (a-z), cyfry, _ oraz - (3–30 znaków).'));
    exit();
}

if (in_array(strtolower($user), CLOUD_RESERVED_NAMES, true)) {
    header('Location: rejestruj.php?error=' . urlencode('Ta nazwa loginu jest zarezerwowana przez system.'));
    exit();
}

if ($pass !== $pass2) {
    header('Location: rejestruj.php?error=' . urlencode('Podane hasła nie są identyczne.'));
    exit();
}

$checkStmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
$checkStmt->bind_param("s", $user);
$checkStmt->execute();
$checkStmt->store_result();

if ($checkStmt->num_rows > 0) {
    $checkStmt->close();
    header('Location: rejestruj.php?error=' . urlencode('Login jest już zajęty.'));
    exit();
}
$checkStmt->close();

$avatarName = 'default.png';
if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
    $fileTmpPath = $_FILES['avatar']['tmp_name'];
    $fileName = (string)$_FILES['avatar']['name'];
    $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

    $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'svg', 'webp'];
    if (in_array($fileExtension, $allowedExtensions, true)) {
        $newFileName = md5(time() . $fileName) . '.' . $fileExtension;
        $uploadFileDir = __DIR__ . '/avatars/';
        if (!is_dir($uploadFileDir)) {
            @mkdir($uploadFileDir, 0755, true);
        }
        if (move_uploaded_file($fileTmpPath, $uploadFileDir . $newFileName)) {
            $avatarName = $newFileName;
        }
    }
}

$hashedPass = password_hash($pass, PASSWORD_DEFAULT);

$stmt = $conn->prepare("INSERT INTO users (username, password, avatar) VALUES (?, ?, ?)");
$stmt->bind_param("sss", $user, $hashedPass, $avatarName);

if ($stmt->execute()) {
    $stmt->close();
    ensureUserHomeDir($user);
    header('Location: login.php?registered=1');
    exit();
} else {
    die("Błąd zapisu do bazy danych: " . $stmt->error);
}
?>