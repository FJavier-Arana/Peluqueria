<?php
// Configuración común: sesión, única conexión a la base de datos y utilidades.
date_default_timezone_set('Europe/Madrid');

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
        'path' => '/',
    ]);
    session_start();
}

// En producción define PELUQUERIA_DB_USER y PELUQUERIA_DB_PASSWORD en el entorno.
$dbUsuario = getenv('PELUQUERIA_DB_USER') ?: 'root';
$dbClave = getenv('PELUQUERIA_DB_PASSWORD') ?: '';
$dbHost = getenv('PELUQUERIA_DB_HOST') ?: 'localhost';
$dbNombre = getenv('PELUQUERIA_DB_NAME') ?: 'peluqueria';
try {
    $pdo = new PDO(
        "mysql:host={$dbHost};dbname={$dbNombre};charset=utf8mb4",
        $dbUsuario,
        $dbClave,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $ex) {
    error_log('Error de conexión a la base de datos.');
    http_response_code(500);
    exit('No se pudo conectar con la base de datos.');
}

const INTERVALO_MIN = 30;
const DIAS_SEMANA = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];

function e($texto): string { return htmlspecialchars((string) $texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}

function csrfField(): void { echo '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">'; }

function verificarCsrf(): void
{
    // login.html es estático; el inicio de sesión no cambia datos del usuario.
    $esLogin = basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === 'login2.php';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$esLogin && !hash_equals(csrfToken(), (string) ($_POST['csrf_token'] ?? ''))) {
        http_response_code(400);
        exit('Solicitud no válida. Recarga la página e inténtalo de nuevo.');
    }
}
verificarCsrf();

function peluqueroDeSesion(PDO $pdo)
{
    if (!isset($_SESSION['id_user'])) return false;
    $s = $pdo->prepare('SELECT id_peluquero, nombre_peluquero FROM peluquero WHERE id_user = ?');
    $s->execute([(int) $_SESSION['id_user']]);
    return $s->fetch();
}

function horarioPeluquero(PDO $pdo, int $idPeluquero, string $fecha): array
{
    $dt = DateTime::createFromFormat('!Y-m-d', $fecha);
    if (!$dt || $dt->format('Y-m-d') !== $fecha) return [];
    $cerrado = $pdo->prepare('SELECT 1 FROM cierre_peluquero WHERE id_peluquero = ? AND fecha = ?');
    $cerrado->execute([$idPeluquero, $fecha]);
    if ($cerrado->fetchColumn()) return [];
    $consultarHorario = $pdo->prepare('SELECT manana_inicio, manana_fin, tarde_inicio, tarde_fin FROM disponibilidad_peluquero WHERE id_peluquero = ? AND dia_semana = ?');
    $consultarHorario->execute([$idPeluquero, (int) $dt->format('N')]);
    $rango = $consultarHorario->fetch() ?: [];
    $horas = [];
    if (!empty($rango['manana_inicio']) && !empty($rango['manana_fin'])) {
        $horas = array_merge($horas, horasDeRango($rango['manana_inicio'], $rango['manana_fin']));
    }
    if (!empty($rango['tarde_inicio']) && !empty($rango['tarde_fin']) && $rango['tarde_fin'] > $rango['tarde_inicio']) {
        $horas = array_merge($horas, horasDeRango($rango['tarde_inicio'], $rango['tarde_fin']));
    } elseif (!empty($rango['tarde_inicio']) && !empty($rango['tarde_fin'])) {
        $horas = array_merge($horas, horasDeRango($rango['tarde_inicio'], '23:59'));
    }

    // Las horas después de medianoche pertenecen a la fecha seleccionada,
    // aunque formen parte del turno de tarde del día anterior.
    $diaAnterior = (clone $dt)->modify('-1 day');
    $cierreAnterior = $pdo->prepare('SELECT 1 FROM cierre_peluquero WHERE id_peluquero = ? AND fecha = ?');
    $cierreAnterior->execute([$idPeluquero, $diaAnterior->format('Y-m-d')]);
    if (!$cierreAnterior->fetchColumn()) {
        $consultarHorario->execute([$idPeluquero, (int) $diaAnterior->format('N')]);
        $anterior = $consultarHorario->fetch();
        if ($anterior && !empty($anterior['tarde_inicio']) && !empty($anterior['tarde_fin']) && $anterior['tarde_fin'] < $anterior['tarde_inicio']) {
            foreach (horasDeRango($anterior['tarde_inicio'], $anterior['tarde_fin'], true) as $hora) {
                if ($hora < $anterior['tarde_fin']) $horas[] = $hora;
            }
        }
    }
    $horas = array_values(array_unique($horas));
    sort($horas);
    return $horas;
}

function horasDeRango(string $inicio, string $fin, bool $cruzaMedianoche = false): array
{
    $desde = (int) substr($inicio, 0, 2) * 60 + (int) substr($inicio, 3, 2);
    $hasta = (int) substr($fin, 0, 2) * 60 + (int) substr($fin, 3, 2);
    if ($cruzaMedianoche) $hasta += 24 * 60;
    $horas = [];
    for ($m = $desde; $m < $hasta; $m += INTERVALO_MIN) {
        $minutoDia = $m % (24 * 60);
        $horas[] = sprintf('%02d:%02d', intdiv($minutoDia, 60), $minutoDia % 60);
    }
    return $horas;
}

function validarFechaHora(PDO $pdo, int $idPeluquero, string $fecha, string $hora): array
{
    if (!in_array($hora, horarioPeluquero($pdo, $idPeluquero, $fecha), true)) return [null, 'Ese peluquero no trabaja ese día o a esa hora.'];
    $dt = DateTime::createFromFormat('Y-m-d H:i', "$fecha $hora");
    $f = DateTime::getLastErrors();
    if (!$dt || ($f && ($f['warning_count'] || $f['error_count']))) return [null, 'La fecha no es válida.'];
    if ($dt <= new DateTime()) return [null, 'La cita debe ser en una fecha y hora futuras.'];
    return [$dt, ''];
}

function huecoOcupado(PDO $pdo, int $idPeluquero, string $fechaSQL, int $excluir = 0): bool
{
    $s = $pdo->prepare('SELECT 1 FROM cita WHERE id_peluquero = ? AND fecha_cita = ? AND id_cita <> ?');
    $s->execute([$idPeluquero, $fechaSQL, $excluir]);
    return (bool) $s->fetchColumn();
}

function horasLibres(PDO $pdo, int $idPeluquero, string $fecha, int $excluir = 0): array
{
    $horas = horarioPeluquero($pdo, $idPeluquero, $fecha);
    if (!$horas) return [];
    $s = $pdo->prepare("SELECT DATE_FORMAT(fecha_cita, '%H:%i') FROM cita WHERE id_peluquero = ? AND DATE(fecha_cita) = ? AND id_cita <> ?");
    $s->execute([$idPeluquero, $fecha, $excluir]);
    $ocupadas = $s->fetchAll(PDO::FETCH_COLUMN);
    $ahora = date('Y-m-d H:i');
    return array_values(array_filter($horas, fn($h) => !in_array($h, $ocupadas, true) && "$fecha $h" > $ahora));
}
