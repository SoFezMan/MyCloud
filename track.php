<?php
require_once 'db.php';

$data = json_decode(file_get_contents('php://input'), true);

if ($data) {
    // Pobranie IP po stronie PHP
    $ipaddress = $_SERVER['REMOTE_ADDR']; 
    
    $przegladarka = $conn->real_escape_string($data['przegladarka']);
    $rozdzielczosc_ekranu = $conn->real_escape_string($data['rozdzielczosc_ekranu']);
    $rozdzielczosc_okna = $conn->real_escape_string($data['rozdzielczosc_okna']);
    $kolory = (int)$data['kolory'];
    $ciasteczka = $conn->real_escape_string($data['ciasteczka']);
    $java = $conn->real_escape_string($data['java']);
    $jezyk = $conn->real_escape_string($data['jezyk']);

    $sql = "INSERT INTO goscieportalu (ipaddress, przegladarka, rozdzielczosc_ekranu, rozdzielczosc_okna, kolory, ciasteczka, java, jezyk) 
            VALUES ('$ipaddress', '$przegladarka', '$rozdzielczosc_ekranu', '$rozdzielczosc_okna', $kolory, '$ciasteczka', '$java', '$jezyk')";
    $conn->query($sql);
}
?>