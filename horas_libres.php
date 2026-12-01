<?php
require 'config.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['id_user'])) {
    http_response_code(401);
    echo '[]';
    exit;
}

echo json_encode(horasLibres(
    $pdo,
    $horas,
    (int) ($_GET['id_peluquero'] ?? 0),
    (string) ($_GET['fecha'] ?? ''),
    (int) ($_GET['excluir'] ?? 0)
));
