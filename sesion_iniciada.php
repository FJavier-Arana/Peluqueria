<?php
require 'config.php';

// Solo pueden entrar usuarios con sesión iniciada
if (!isset($_SESSION['id_user'])) {
    header('Location: login.html');
    exit;
}

$ahora      = new DateTime();
$hoy        = $ahora->format('Y-m-d');
$horaActual = $ahora->format('H:i');

// Si hoy ya no quedan huecos, el primer día elegible es mañana
$quedanHoy = array_filter($horas, fn($h) => $h > $horaActual);
$fechaMin  = $quedanHoy ? $hoy : (new DateTime('tomorrow'))->format('Y-m-d');

$error = '';
$ok = $_SESSION['flash_ok'] ?? '';
unset($_SESSION['flash_ok']);

$peluqueros = $pdo->query("
    SELECT id_peluquero, nombre_peluquero
    FROM peluquero
    ORDER BY nombre_peluquero
")->fetchAll();

// Servicios que ofrece cada peluquero, con su propio precio
$servicios = [];
$filas = $pdo->query("
    SELECT pp.id_peluquero, d.id_pelado, d.nombre_pelado, pp.precio
    FROM peluquero_pelado pp
    JOIN pelado d ON d.id_pelado = pp.id_pelado
    ORDER BY d.nombre_pelado
")->fetchAll();

foreach ($filas as $f) {
    $servicios[(int) $f['id_peluquero']][] = [
        'id'    => (int) $f['id_pelado'],
        'texto' => $f['nombre_pelado'] . ' (' . number_format((float) $f['precio'], 2, ',', '.') . ' €)'
    ];
}

$idPeluquero = 0;
$idPelado = 0;
$fecha = '';
$hora = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $idPeluquero = (int) ($_POST['id_peluquero'] ?? 0);
    $idPelado    = (int) ($_POST['id_pelado'] ?? 0);
    $fecha       = trim($_POST['fecha'] ?? '');
    $hora        = trim($_POST['hora'] ?? '');

    if ($idPeluquero === 0 || $idPelado === 0 || $fecha === '' || $hora === '') {

        $error = 'Rellena todos los campos.';

    } elseif (
        !in_array($idPeluquero, array_column($peluqueros, 'id_peluquero')) ||
        !in_array($idPelado, array_column($servicios[$idPeluquero] ?? [], 'id'))
    ) {

        $error = 'Ese peluquero no ofrece el servicio elegido.';

    } else {

        // Validación real: formato, hora del horario y que sea en el futuro
        [$fechaHora, $error] = validarFechaHora($fecha, $hora, $horas);

        if ($fechaHora) {

            $fechaSQL = $fechaHora->format('Y-m-d H:i:s');

            if (huecoOcupado($pdo, $idPeluquero, $fechaSQL)) {

                $error = 'Ese peluquero ya tiene una cita a esa hora. Elige otra.';

            } else {

                try {

                    $stmt = $pdo->prepare("
                        INSERT INTO cita (fecha_cita, id_pelado, id_peluquero, id_user)
                        VALUES (?, ?, ?, ?)
                    ");

                    $stmt->execute([$fechaSQL, $idPelado, $idPeluquero, $_SESSION['id_user']]);

                    // Evita que al recargar se envíe la cita dos veces
                    $_SESSION['flash_ok'] = '¡Cita reservada para el '
                        . $fechaHora->format('d/m/Y') . ' a las '
                        . $fechaHora->format('H:i') . '!';

                    header('Location: sesion_iniciada.php');
                    exit;

                } catch (PDOException $ex) {

                    $error = 'No se ha podido guardar la cita. Inténtalo de nuevo.';
                }
            }
        }
    }
}

$esAdmin = (bool) peluqueroDeSesion($pdo);
?>
<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Pedir cita</title>

    <link rel="stylesheet" href="estilos.css">

</head>

<body class="auth-page">

    <?php include 'barra.php'; ?>

    <main class="auth-wrap">

        <form method="post" action="sesion_iniciada.php" class="auth-card">

            <h2>Pedir cita</h2>

            <?php if ($error !== ''): ?>
                <p class="form-message error" role="alert"><?= e($error) ?></p>
            <?php endif; ?>

            <?php if ($ok !== ''): ?>
                <p class="form-message success" role="status"><?= e($ok) ?></p>
            <?php endif; ?>

            <label for="id_peluquero">Peluquero</label>
            <select id="id_peluquero" name="id_peluquero" required>
                <option value="">Elige un peluquero</option>
                <?php foreach ($peluqueros as $p): ?>
                    <option
                        value="<?= (int) $p['id_peluquero'] ?>"
                        <?= $idPeluquero == $p['id_peluquero'] ? 'selected' : '' ?>
                    ><?= e($p['nombre_peluquero']) ?></option>
                <?php endforeach; ?>
            </select>

            <label for="id_pelado">Tipo de pelado</label>
            <select id="id_pelado" name="id_pelado" required></select>

            <label for="fecha">Día</label>
            <input
                id="fecha"
                type="date"
                name="fecha"
                min="<?= $fechaMin ?>"
                value="<?= e($fecha) ?>"
                data-hoy="<?= $hoy ?>"
                data-ahora="<?= $horaActual ?>"
                required
            >

            <span class="etiqueta">Hora</span>
            <div id="horas" class="horas" role="radiogroup" aria-label="Horas disponibles"></div>

            <button type="submit">Reservar cita</button>
            <a class="btn btn-sec btn-block" href="mis_citas.php">Ver mis citas</a>

        </form>

        <?php if ($esAdmin): ?>
        <p class="auth-footer"><a href="admin.php">Panel de peluquero</a></p>
        <?php endif; ?>

    </main>

    <script src="horas.js"></script>

    <script>
        const servicios = <?= json_encode($servicios, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        let elegido = <?= $idPelado ?>;

        const selPeluquero = document.getElementById('id_peluquero');
        const selPelado = document.getElementById('id_pelado');
        const fecha = document.getElementById('fecha');

        // Muestra solo los servicios (y precios) del peluquero elegido
        function cargarServicios() {
            const lista = servicios[selPeluquero.value] || [];
            selPelado.innerHTML = '';

            const vacia = document.createElement('option');
            vacia.value = '';
            vacia.textContent = !selPeluquero.value ? 'Elige primero un peluquero'
                : (lista.length ? 'Elige un servicio' : 'Este peluquero aún no tiene servicios');
            selPelado.appendChild(vacia);

            lista.forEach(function (s) {
                const op = document.createElement('option');
                op.value = s.id;
                op.textContent = s.texto;
                op.selected = s.id === elegido;
                selPelado.appendChild(op);
            });
        }

        selPeluquero.addEventListener('change', function () { elegido = 0; cargarServicios(); });
        cargarServicios();

        // Solo se muestran las horas libres del peluquero en el día elegido
        montarHoras({
            cont: document.getElementById('horas'),
            fecha: fecha,
            peluquero: function () { return selPeluquero.value; },
            escuchar: [selPeluquero],
            elegida: <?= json_encode($hora, JSON_HEX_TAG) ?>
        });
    </script>

</body>

</html>
