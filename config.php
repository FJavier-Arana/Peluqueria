<?php
// Configuración común: sesión, base de datos, horario y funciones de apoyo
session_start();
date_default_timezone_set('Europe/Madrid');

$pdo = new PDO(
    'mysql:host=localhost;dbname=peluqueria;charset=utf8mb4',
    'root',
    '',
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]
);

// Horario de la peluquería (cámbialo a tu gusto)
const HORA_APERTURA = 9;   // primera cita: 09:00
const HORA_CIERRE   = 20;  // última cita: 19:30
const INTERVALO_MIN = 30;  // minutos entre citas

$horas = [];
for ($m = HORA_APERTURA * 60; $m < HORA_CIERRE * 60; $m += INTERVALO_MIN) {
    $horas[] = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
}

// Escapa texto para mostrarlo en HTML
function e($texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
}

// Peluquero vinculado al usuario con sesión (false si es un cliente normal)
function peluqueroDeSesion(PDO $pdo)
{
    if (!isset($_SESSION['id_user'])) {
        return false;
    }
    $s = $pdo->prepare("SELECT id_peluquero, nombre_peluquero FROM peluquero WHERE id_user = ?");
    $s->execute([$_SESSION['id_user']]);
    return $s->fetch();
}

// Devuelve [DateTime|null, mensaje de error]. Rechaza fechas pasadas.
function validarFechaHora(string $fecha, string $hora, array $horas): array
{
    if (!in_array($hora, $horas, true)) {
        return [null, 'Elige una hora válida.'];
    }
    $dt = DateTime::createFromFormat('Y-m-d H:i', "$fecha $hora");
    $f = DateTime::getLastErrors();
    if (!$dt || ($f && ($f['warning_count'] || $f['error_count']))) {
        return [null, 'La fecha no es válida.'];
    }
    if ($dt <= new DateTime()) {
        return [null, 'La cita debe ser en una fecha y hora futuras.'];
    }
    return [$dt, ''];
}

// ¿Tiene ese peluquero otra cita a esa hora? ($excluir = cita que se está editando)
function huecoOcupado(PDO $pdo, int $idPeluquero, string $fechaSQL, int $excluir = 0): bool
{
    $s = $pdo->prepare("SELECT 1 FROM cita WHERE id_peluquero = ? AND fecha_cita = ? AND id_cita <> ?");
    $s->execute([$idPeluquero, $fechaSQL, $excluir]);
    return (bool) $s->fetchColumn();
}

// Horas libres de un peluquero en un día: sin cita y en el futuro
function horasLibres(PDO $pdo, array $horas, int $idPeluquero, string $fecha, int $excluir = 0): array
{
    $d = DateTime::createFromFormat('Y-m-d', $fecha);
    if (!$d || $d->format('Y-m-d') !== $fecha) {
        return [];
    }
    $s = $pdo->prepare("
        SELECT DATE_FORMAT(fecha_cita, '%H:%i') FROM cita
        WHERE id_peluquero = ? AND DATE(fecha_cita) = ? AND id_cita <> ?
    ");
    $s->execute([$idPeluquero, $fecha, $excluir]);
    $ocupadas = $s->fetchAll(PDO::FETCH_COLUMN);
    $ahora = date('Y-m-d H:i');
    return array_values(array_filter(
        $horas,
        fn($h) => !in_array($h, $ocupadas, true) && "$fecha $h" > $ahora
    ));
}
