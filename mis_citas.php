<?php
require 'config.php';

if (!isset($_SESSION['id_user'])) {
    header('Location: login.html');
    exit;
}

$idUser = (int) $_SESSION['id_user'];

function volver(string $msg): void
{
    $_SESSION['flash_ok'] = $msg;
    header('Location: mis_citas.php');
    exit;
}

$error = '';
$ok = $_SESSION['flash_ok'] ?? '';
unset($_SESSION['flash_ok']);
$editarId = (int) ($_GET['editar'] ?? 0);
$accion = $_POST['accion'] ?? '';

// Cancelar: solo citas propias y futuras
if ($accion === 'cancelar') {

    $del = $pdo->prepare("DELETE FROM cita WHERE id_cita = ? AND id_user = ? AND fecha_cita > ?");
    $del->execute([(int) ($_POST['id_cita'] ?? 0), $idUser, date('Y-m-d H:i:s')]);

    volver($del->rowCount() ? 'Cita cancelada.' : 'No se ha podido cancelar esa cita.');
}

// Modificar: servicio, día y hora (el peluquero se mantiene)
if ($accion === 'guardar') {

    $idCita   = (int) ($_POST['id_cita'] ?? 0);
    $idPelado = (int) ($_POST['id_pelado'] ?? 0);
    $editarId = $idCita;

    $s = $pdo->prepare("SELECT id_peluquero FROM cita WHERE id_cita = ? AND id_user = ? AND fecha_cita > ?");
    $s->execute([$idCita, $idUser, date('Y-m-d H:i:s')]);
    $idPeluquero = (int) $s->fetchColumn();

    if (!$idPeluquero) {

        $error = 'No se puede modificar esa cita.';

    } else {

        $v = $pdo->prepare("SELECT 1 FROM peluquero_pelado WHERE id_peluquero = ? AND id_pelado = ?");
        $v->execute([$idPeluquero, $idPelado]);

        if (!$v->fetchColumn()) {

            $error = 'Ese peluquero no ofrece el servicio elegido.';

        } else {

            [$dt, $error] = validarFechaHora($pdo, $idPeluquero, trim($_POST['fecha'] ?? ''), trim($_POST['hora'] ?? ''));

            if ($dt) {

                $fechaSQL = $dt->format('Y-m-d H:i:s');

                if (huecoOcupado($pdo, $idPeluquero, $fechaSQL, $idCita)) {

                    $error = 'Ese peluquero ya tiene una cita a esa hora. Elige otra.';

                } else {

                    $pdo->prepare("UPDATE cita SET fecha_cita = ?, id_pelado = ? WHERE id_cita = ? AND id_user = ?")
                        ->execute([$fechaSQL, $idPelado, $idCita, $idUser]);

                    volver('Cita modificada para el ' . $dt->format('d/m/Y') . ' a las ' . $dt->format('H:i') . '.');
                }
            }
        }
    }
}

$stmt = $pdo->prepare("
    SELECT c.id_cita, c.fecha_cita, c.id_pelado, c.id_peluquero,
           p.nombre_peluquero, d.nombre_pelado, pp.precio
    FROM cita c
    JOIN peluquero p ON p.id_peluquero = c.id_peluquero
    JOIN pelado d ON d.id_pelado = c.id_pelado
    LEFT JOIN peluquero_pelado pp
           ON pp.id_peluquero = c.id_peluquero AND pp.id_pelado = c.id_pelado
    WHERE c.id_user = ?
    ORDER BY c.fecha_cita
");
$stmt->execute([$idUser]);
$todas = $stmt->fetchAll();

$ahora = date('Y-m-d H:i:s');
$proximas = array_values(array_filter($todas, fn($c) => $c['fecha_cita'] >= $ahora));
$pasadas  = array_reverse(array_values(array_filter($todas, fn($c) => $c['fecha_cita'] < $ahora)));

// Cita que se está modificando (solo si es suya y futura) y servicios de su peluquero
$citaEdit = null;
foreach ($proximas as $c) {
    if ($c['id_cita'] == $editarId) {
        $citaEdit = $c;
    }
}

$serviciosEdit = [];
if ($citaEdit) {
    $q = $pdo->prepare("
        SELECT d.id_pelado, d.nombre_pelado, pp.precio
        FROM peluquero_pelado pp
        JOIN pelado d ON d.id_pelado = pp.id_pelado
        WHERE pp.id_peluquero = ?
        ORDER BY d.nombre_pelado
    ");
    $q->execute([$citaEdit['id_peluquero']]);
    $serviciosEdit = $q->fetchAll();
}

$vPelado = (int) ($_POST['id_pelado'] ?? $citaEdit['id_pelado'] ?? 0);
$vFecha  = $_POST['fecha'] ?? substr($citaEdit['fecha_cita'] ?? '', 0, 10);
$vHora   = $_POST['hora'] ?? substr($citaEdit['fecha_cita'] ?? '', 11, 5);

function tablaCitas(array $citas, string $clase = '', bool $acciones = false): void
{ ?>
    <div class="tabla <?= $clase ?>">
        <table>
            <thead>
                <tr>
                    <th>Fecha</th>
                    <th>Peluquero</th>
                    <th>Servicio</th>
                    <th>Precio</th>
                    <?php if ($acciones): ?><th></th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($citas as $c): ?>
                <tr>
                    <td><?= (new DateTime($c['fecha_cita']))->format('d/m/Y H:i') ?></td>
                    <td><?= e($c['nombre_peluquero']) ?></td>
                    <td><?= e($c['nombre_pelado']) ?></td>
                    <td><?= $c['precio'] !== null ? number_format((float) $c['precio'], 2, ',', '.') . ' €' : '—' ?></td>
                    <?php if ($acciones): ?>
                    <td>
                        <div class="acciones">
                            <a class="btn btn-sec btn-sm" href="mis_citas.php?editar=<?= (int) $c['id_cita'] ?>">Modificar</a>
                            <form method="post" action="mis_citas.php" onsubmit="return confirm('¿Cancelar esta cita?')">
                                <?php csrfField(); ?>
                                <input type="hidden" name="accion" value="cancelar">
                                <input type="hidden" name="id_cita" value="<?= (int) $c['id_cita'] ?>">
                                <button type="submit" class="btn-peligro btn-sm">Cancelar</button>
                            </form>
                        </div>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php }
?>
<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Mis citas</title>

    <link rel="stylesheet" href="estilos.css">

</head>

<body class="auth-page">

    <?php include 'barra.php'; ?>

    <main class="auth-wrap ancho">

        <?php if ($error !== ''): ?>
            <p class="form-message error" role="alert"><?= e($error) ?></p>
        <?php endif; ?>

        <?php if ($ok !== ''): ?>
            <p class="form-message success" role="status"><?= e($ok) ?></p>
        <?php endif; ?>

        <?php if ($citaEdit): ?>
        <form method="post" action="mis_citas.php?editar=<?= $editarId ?>" class="auth-card">
            <?php csrfField(); ?>

            <h2>Modificar cita</h2>
            <p class="nota">
                Peluquero: <?= e($citaEdit['nombre_peluquero']) ?>.
                Para cambiar de peluquero, cancela la cita y pide otra.
            </p>

            <input type="hidden" name="accion" value="guardar">
            <input type="hidden" name="id_cita" value="<?= $editarId ?>">

            <label for="id_pelado">Tipo de pelado</label>
            <select id="id_pelado" name="id_pelado" required>
                <?php foreach ($serviciosEdit as $s): ?>
                    <option value="<?= (int) $s['id_pelado'] ?>" <?= $vPelado == $s['id_pelado'] ? 'selected' : '' ?>>
                        <?= e($s['nombre_pelado']) ?> (<?= number_format((float) $s['precio'], 2, ',', '.') ?> €)
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="fecha">Día</label>
            <input id="fecha" type="date" name="fecha" min="<?= date('Y-m-d') ?>" value="<?= e($vFecha) ?>" required>

            <span class="etiqueta">Hora</span>
            <div id="horas-edit" class="horas" role="radiogroup" aria-label="Horas disponibles"></div>

            <div class="acciones">
                <button type="submit">Guardar cambios</button>
                <a class="btn btn-sec" href="mis_citas.php">Cancelar</a>
            </div>

        </form>
        <?php endif; ?>

        <section class="auth-card">

            <h2>Próximas citas</h2>

            <?php if (!$proximas): ?>
                <p class="vacio">No tienes ninguna cita pendiente.</p>
            <?php else: tablaCitas($proximas, '', true); endif; ?>

        </section>

        <?php if ($pasadas): ?>
        <section class="auth-card">

            <h2>Citas anteriores</h2>

            <?php tablaCitas($pasadas, 'pasadas'); ?>

        </section>
        <?php endif; ?>

        <p class="auth-footer">
            <a href="sesion_iniciada.php">Pedir una cita</a>
        </p>

    </main>

    <?php if ($citaEdit): ?>
    <script src="horas.js"></script>
    <script>
        montarHoras({
            cont: document.getElementById('horas-edit'),
            fecha: document.getElementById('fecha'),
            peluquero: function () { return <?= (int) $citaEdit['id_peluquero'] ?>; },
            excluir: <?= $editarId ?>,
            elegida: <?= json_encode($vHora, JSON_HEX_TAG) ?>
        });
    </script>
    <?php endif; ?>

</body>

</html>
