<?php
require 'config.php';

if (!isset($_SESSION['id_user'])) {
    header('Location: login.html');
    exit;
}

// Solo es admin quien esté vinculado a un peluquero (peluquero.id_user)
$pel = peluqueroDeSesion($pdo);

if (!$pel) {
    header('Location: sesion_iniciada.php');
    exit;
}

$idP = (int) $pel['id_peluquero'];

function volver(string $msg): void
{
    $_SESSION['flash_ok'] = $msg;
    header('Location: admin.php');
    exit;
}

$error = '';
$ok = $_SESSION['flash_ok'] ?? '';
unset($_SESSION['flash_ok']);
$editarId = (int) ($_GET['editar'] ?? 0);

$todos = $pdo->query("SELECT id_pelado, nombre_pelado FROM pelado ORDER BY nombre_pelado")->fetchAll();

$q = $pdo->prepare("SELECT id_pelado, precio FROM peluquero_pelado WHERE id_peluquero = ?");
$q->execute([$idP]);
$precios = $q->fetchAll(PDO::FETCH_KEY_PAIR); // id_pelado => precio

$accion = $_POST['accion'] ?? '';

if ($accion === 'cerrar_dia') {
    $fechaCierre = (string) ($_POST['fecha_cierre'] ?? '');
    $fechaValida = DateTime::createFromFormat('!Y-m-d', $fechaCierre);
    if (!$fechaValida || $fechaValida->format('Y-m-d') !== $fechaCierre || $fechaCierre < date('Y-m-d')) {
        $error = 'Elige una fecha válida de hoy en adelante.';
    } else {
        $reservas = $pdo->prepare('SELECT COUNT(*) FROM cita WHERE id_peluquero = ? AND DATE(fecha_cita) = ? AND fecha_cita >= ?');
        $reservas->execute([$idP, $fechaCierre, date('Y-m-d H:i:s')]);
        if ((int) $reservas->fetchColumn() > 0) {
            $error = 'Ese día tiene citas reservadas. Reprográmalas antes de cerrarlo.';
        } else {
            $pdo->prepare('INSERT INTO cierre_peluquero (id_peluquero, fecha) VALUES (?, ?) ON DUPLICATE KEY UPDATE fecha = VALUES(fecha)')->execute([$idP, $fechaCierre]);
            volver('Día cerrado; no se ofrecerán horas en esa fecha.');
        }
    }
}

if ($accion === 'abrir_dia') {
    $pdo->prepare('DELETE FROM cierre_peluquero WHERE id_peluquero = ? AND fecha = ?')->execute([$idP, (string) ($_POST['fecha_cierre'] ?? '')]);
    volver('Cierre eliminado.');
}

if ($accion === 'guardar_horario') {
    $horariosValidos = [];
    $gruposHorario = ['semana' => ['nombre' => 'lunes a viernes', 'dias' => [1, 2, 3, 4, 5]], 6 => ['nombre' => 'sábado', 'dias' => [6]], 7 => ['nombre' => 'domingo', 'dias' => [7]]];
    foreach ($gruposHorario as $grupo => $definicion) {
        $rangosDia = [];
        foreach (['manana', 'tarde'] as $turno) {
            $desde = trim((string) ($_POST[$turno . '_inicio'][$grupo] ?? ''));
            $hasta = trim((string) ($_POST[$turno . '_fin'][$grupo] ?? ''));
            if ($desde === '' && $hasta === '') continue;
            if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $desde)
                || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $hasta)
                || $desde >= $hasta
                || ((int) substr($hasta, 3, 2)) % INTERVALO_MIN !== 0
                || ((int) substr($desde, 3, 2)) % INTERVALO_MIN !== 0
                || ($turno === 'manana' && $hasta > '14:00')
                || ($turno === 'tarde' && ($desde < '12:00' || ($hasta < $desde && $hasta > '06:00') || $hasta === $desde))) {
                $error = 'Revisa el horario de ' . $definicion['nombre'] . ': la mañana puede acabar hasta las 14:00; la tarde empieza desde las 12:00 y, si cruza medianoche, acaba como máximo a las 06:00. Usa intervalos de 30 minutos.';
                break 2;
            }
            $rangosDia[$turno . '_inicio'] = $desde . ':00';
            $rangosDia[$turno . '_fin'] = $hasta . ':00';
        }
        foreach ($definicion['dias'] as $dia) {
            if ($rangosDia) $horariosValidos[$dia] = $rangosDia;
        }
    }
    if ($error === '') {
        try {
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM disponibilidad_peluquero WHERE id_peluquero = ?')->execute([$idP]);
            $guardar = $pdo->prepare('INSERT INTO disponibilidad_peluquero (id_peluquero, dia_semana, manana_inicio, manana_fin, tarde_inicio, tarde_fin) VALUES (?, ?, ?, ?, ?, ?)');
            foreach ($horariosValidos as $dia => $r) {
                $guardar->execute([$idP, $dia, $r['manana_inicio'] ?? null, $r['manana_fin'] ?? null, $r['tarde_inicio'] ?? null, $r['tarde_fin'] ?? null]);
            }
            $pdo->commit();
            volver('Disponibilidad guardada.');
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = 'No se pudo guardar la disponibilidad.';
        }
    }
}

$horariosActuales = $pdo->prepare('SELECT dia_semana, TIME_FORMAT(manana_inicio, "%H:%i") AS manana_inicio, TIME_FORMAT(manana_fin, "%H:%i") AS manana_fin, TIME_FORMAT(tarde_inicio, "%H:%i") AS tarde_inicio, TIME_FORMAT(tarde_fin, "%H:%i") AS tarde_fin FROM disponibilidad_peluquero WHERE id_peluquero = ?');
$horariosActuales->execute([$idP]);
$horariosActuales = $horariosActuales->fetchAll(PDO::FETCH_UNIQUE);
$horarioSemana = [];
foreach ([1, 2, 3, 4, 5] as $diaLaborable) {
    if (!empty($horariosActuales[$diaLaborable])) {
        $horarioSemana = $horariosActuales[$diaLaborable];
        break;
    }
}
$cierres = $pdo->prepare('SELECT fecha FROM cierre_peluquero WHERE id_peluquero = ? AND fecha >= ? ORDER BY fecha');
$cierres->execute([$idP, date('Y-m-d')]);
$cierres = $cierres->fetchAll(PDO::FETCH_COLUMN);

if ($accion === 'eliminar') {

    $pdo->prepare("DELETE FROM cita WHERE id_cita = ? AND id_peluquero = ?")
        ->execute([(int) ($_POST['id_cita'] ?? 0), $idP]);

    volver('Cita eliminada.');
}

if ($accion === 'guardar_cita') {

    $idCita   = (int) ($_POST['id_cita'] ?? 0);
    $idPelado = (int) ($_POST['id_pelado'] ?? 0);
    $editarId = $idCita;

    if (!isset($precios[$idPelado])) {

        $error = 'Elige un servicio que tenga precio en tu lista.';

    } else {

        [$dt, $error] = validarFechaHora($pdo, $idP, trim($_POST['fecha'] ?? ''), trim($_POST['hora'] ?? ''));

        if ($dt) {

            $fechaSQL = $dt->format('Y-m-d H:i:s');

            if (huecoOcupado($pdo, $idP, $fechaSQL, $idCita)) {

                $error = 'Ya tienes otra cita a esa hora.';

            } else {

                $pdo->prepare("UPDATE cita SET fecha_cita = ?, id_pelado = ? WHERE id_cita = ? AND id_peluquero = ?")
                    ->execute([$fechaSQL, $idPelado, $idCita, $idP]);

                volver('Cita modificada.');
            }
        }
    }
}

if ($accion === 'crear_cita') {

    $idCliente = (int) ($_POST['id_user'] ?? 0);
    $idPelado  = (int) ($_POST['id_pelado'] ?? 0);

    $existe = $pdo->prepare("SELECT 1 FROM usuario WHERE id_user = ?");
    $existe->execute([$idCliente]);

    if (!$existe->fetchColumn()) {

        $error = 'Elige un cliente.';

    } elseif (!isset($precios[$idPelado])) {

        $error = 'Elige un servicio que tenga precio en tu lista.';

    } else {

        [$dt, $error] = validarFechaHora($pdo, $idP, trim($_POST['fecha'] ?? ''), trim($_POST['hora'] ?? ''));

        if ($dt) {

            $fechaSQL = $dt->format('Y-m-d H:i:s');

            if (huecoOcupado($pdo, $idP, $fechaSQL)) {

                $error = 'Ya tienes otra cita a esa hora.';

            } else {

                $pdo->prepare("INSERT INTO cita (fecha_cita, id_pelado, id_peluquero, id_user) VALUES (?, ?, ?, ?)")
                    ->execute([$fechaSQL, $idPelado, $idP, $idCliente]);

                volver('Cita creada para el ' . $dt->format('d/m/Y') . ' a las ' . $dt->format('H:i') . '.');
            }
        }
    }
}

if ($accion === 'guardar_precios') {

    $pdo->beginTransaction();

    foreach ($todos as $d) {

        $v = str_replace(',', '.', trim($_POST['precio'][$d['id_pelado']] ?? ''));

        if ($v === '') {

            // Sin precio = ese peluquero no ofrece el servicio
            $pdo->prepare("DELETE FROM peluquero_pelado WHERE id_peluquero = ? AND id_pelado = ?")
                ->execute([$idP, $d['id_pelado']]);

        } elseif (is_numeric($v) && $v >= 0 && $v < 10000) {

            $pdo->prepare("
                INSERT INTO peluquero_pelado (id_peluquero, id_pelado, precio)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE precio = VALUES(precio)
            ")->execute([$idP, $d['id_pelado'], $v]);

        } else {

            $error = 'Los precios deben ser números positivos.';
            break;
        }
    }

    if ($error === '') {
        $pdo->commit();
        volver('Precios guardados.');
    }

    $pdo->rollBack();
}

// Próximas citas de este peluquero
$stmt = $pdo->prepare("
    SELECT c.id_cita, c.fecha_cita, c.id_pelado,
           u.nombre_user, u.numero_user,
           d.nombre_pelado, pp.precio
    FROM cita c
    JOIN usuario u ON u.id_user = c.id_user
    JOIN pelado d ON d.id_pelado = c.id_pelado
    LEFT JOIN peluquero_pelado pp
           ON pp.id_pelado = c.id_pelado AND pp.id_peluquero = c.id_peluquero
    WHERE c.id_peluquero = ? AND c.fecha_cita >= ?
    ORDER BY c.fecha_cita
");
$stmt->execute([$idP, date('Y-m-d H:i:s')]);
$citas = $stmt->fetchAll();

$citaEdit = null;
foreach ($citas as $c) {
    if ($c['id_cita'] == $editarId) {
        $citaEdit = $c;
    }
}

$vPelado = (int) ($_POST['id_pelado'] ?? $citaEdit['id_pelado'] ?? 0);
$vFecha  = $_POST['fecha'] ?? substr($citaEdit['fecha_cita'] ?? '', 0, 10);
$vHora   = $_POST['hora'] ?? substr($citaEdit['fecha_cita'] ?? '', 11, 5);

// Datos del formulario "Nueva cita" (se conservan si hay un error)
$nuevo    = $accion === 'crear_cita';
$nCliente = $nuevo ? (int) ($_POST['id_user'] ?? 0) : 0;
$nPelado  = $nuevo ? (int) ($_POST['id_pelado'] ?? 0) : 0;
$nFecha   = $nuevo ? trim($_POST['fecha'] ?? '') : '';
$nHora    = $nuevo ? trim($_POST['hora'] ?? '') : '';
$clientes = $pdo->query("SELECT id_user, nombre_user, numero_user FROM usuario ORDER BY nombre_user")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Panel de peluquero</title>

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
        <form method="post" action="admin.php?editar=<?= $editarId ?>" class="auth-card">
            <?php csrfField(); ?>

            <h2>Modificar cita de <?= e($citaEdit['nombre_user']) ?></h2>

            <input type="hidden" name="accion" value="guardar_cita">
            <input type="hidden" name="id_cita" value="<?= $editarId ?>">

            <label for="id_pelado">Tipo de pelado</label>
            <select id="id_pelado" name="id_pelado" required>
                <?php foreach ($todos as $d): if (!isset($precios[$d['id_pelado']])) continue; ?>
                    <option value="<?= (int) $d['id_pelado'] ?>" <?= $vPelado == $d['id_pelado'] ? 'selected' : '' ?>>
                        <?= e($d['nombre_pelado']) ?> (<?= number_format((float) $precios[$d['id_pelado']], 2, ',', '.') ?> €)
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="fecha">Día</label>
            <input id="fecha" type="date" name="fecha" min="<?= date('Y-m-d') ?>" value="<?= e($vFecha) ?>" required>

            <span class="etiqueta">Hora</span>
            <div id="horas-edit" class="horas" role="radiogroup" aria-label="Horas disponibles"></div>

            <div class="acciones">
                <button type="submit">Guardar cambios</button>
                <a class="btn btn-sec" href="admin.php">Cancelar</a>
            </div>

        </form>
        <?php endif; ?>

        <section class="auth-card">

            <h2>Próximas citas de <?= e($pel['nombre_peluquero']) ?></h2>

            <?php if (!$citas): ?>

                <p class="vacio">No tienes citas pendientes.</p>

            <?php else: ?>

                <div class="tabla">
                    <table>
                        <thead>
                            <tr>
                                <th>Fecha</th>
                                <th>Cliente</th>
                                <th>Servicio</th>
                                <th>Precio</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($citas as $c): ?>
                            <tr>
                                <td><?= (new DateTime($c['fecha_cita']))->format('d/m/Y H:i') ?></td>
                                <td>
                                    <?= e($c['nombre_user']) ?><br>
                                    <small><?= e($c['numero_user']) ?></small>
                                </td>
                                <td><?= e($c['nombre_pelado']) ?></td>
                                <td><?= $c['precio'] !== null ? number_format((float) $c['precio'], 2, ',', '.') . ' €' : '—' ?></td>
                                <td>
                                    <div class="acciones">
                                        <a class="btn btn-sec btn-sm" href="admin.php?editar=<?= (int) $c['id_cita'] ?>">Modificar</a>
                                        <form method="post" action="admin.php" onsubmit="return confirm('¿Eliminar esta cita?')">
                                            <?php csrfField(); ?>
                                            <input type="hidden" name="accion" value="eliminar">
                                            <input type="hidden" name="id_cita" value="<?= (int) $c['id_cita'] ?>">
                                            <button type="submit" class="btn-peligro btn-sm">Eliminar</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

            <?php endif; ?>

        </section>

        <form method="post" action="admin.php" class="auth-card">
            <?php csrfField(); ?>

            <h2>Nueva cita</h2>
            <p class="nota">Para clientes que piden cita por teléfono o en el local. El cliente debe estar registrado.</p>

            <input type="hidden" name="accion" value="crear_cita">

            <label for="n_user">Cliente</label>
            <select id="n_user" name="id_user" required>
                <option value="">Elige un cliente</option>
                <?php foreach ($clientes as $cl): ?>
                    <option value="<?= (int) $cl['id_user'] ?>" <?= $nCliente == $cl['id_user'] ? 'selected' : '' ?>>
                        <?= e($cl['nombre_user']) ?> (<?= e($cl['numero_user']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="n_pelado">Tipo de pelado</label>
            <select id="n_pelado" name="id_pelado" required>
                <option value="">Elige un servicio</option>
                <?php foreach ($todos as $d): if (!isset($precios[$d['id_pelado']])) continue; ?>
                    <option value="<?= (int) $d['id_pelado'] ?>" <?= $nPelado == $d['id_pelado'] ? 'selected' : '' ?>>
                        <?= e($d['nombre_pelado']) ?> (<?= number_format((float) $precios[$d['id_pelado']], 2, ',', '.') ?> €)
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="n_fecha">Día</label>
            <input id="n_fecha" type="date" name="fecha" min="<?= date('Y-m-d') ?>" value="<?= e($nFecha) ?>" required>

            <span class="etiqueta">Hora</span>
            <div id="horas-nueva" class="horas" role="radiogroup" aria-label="Horas disponibles"></div>

            <button type="submit">Crear cita</button>

        </form>

        <form method="post" action="admin.php" class="auth-card">
            <?php csrfField(); ?>
            <h2>Mi disponibilidad semanal</h2>
            <p class="nota">Lunes a viernes comparten el mismo horario. El sábado y el domingo se configuran por separado. La mañana puede terminar hasta las 14:00; el turno de tarde puede pasar de medianoche hasta las 06:00. Las citas se ofrecen cada 30 minutos y la hora final no se incluye.</p>
            <input type="hidden" name="accion" value="guardar_horario">
            <div class="disponibilidad-semana">
                <?php foreach ([
                    'semana' => ['nombre' => 'Lunes a viernes', 'horario' => $horarioSemana],
                    6 => ['nombre' => 'Sábado', 'horario' => $horariosActuales[6] ?? []],
                    7 => ['nombre' => 'Domingo', 'horario' => $horariosActuales[7] ?? []],
                ] as $grupo => $definicion): $h = $definicion['horario']; ?>
                    <div class="disponibilidad-dia">
                        <strong><?= e($definicion['nombre']) ?></strong>
                        <label>Mañana
                            <span><input aria-label="Inicio mañana <?= e($definicion['nombre']) ?>" type="time" step="1800" name="manana_inicio[<?= e($grupo) ?>]" value="<?= e($h['manana_inicio'] ?? '') ?>" placeholder="09:00">
                            a
                            <input aria-label="Fin mañana <?= e($definicion['nombre']) ?>" type="time" step="1800" name="manana_fin[<?= e($grupo) ?>]" value="<?= e($h['manana_fin'] ?? '') ?>" placeholder="12:00"></span>
                        </label>
                        <label>Tarde
                            <span><input aria-label="Inicio tarde <?= e($definicion['nombre']) ?>" type="time" step="1800" name="tarde_inicio[<?= e($grupo) ?>]" value="<?= e($h['tarde_inicio'] ?? '') ?>" placeholder="16:00">
                            a
                            <input aria-label="Fin tarde <?= e($definicion['nombre']) ?>" type="time" step="1800" name="tarde_fin[<?= e($grupo) ?>]" value="<?= e($h['tarde_fin'] ?? '') ?>" placeholder="20:00"></span>
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>
            <button type="submit">Guardar disponibilidad</button>
        </form>

        <section class="auth-card">
            <h2>Cierres puntuales</h2>
            <p class="nota">Cierra una fecha concreta aunque normalmente trabajes ese día. No se mostrarán horas disponibles.</p>
            <form method="post" action="admin.php">
                <?php csrfField(); ?>
                <input type="hidden" name="accion" value="cerrar_dia">
                <label for="fecha_cierre">Fecha que no estarás disponible</label>
                <input id="fecha_cierre" type="date" name="fecha_cierre" min="<?= date('Y-m-d') ?>" required>
                <button type="submit">Cerrar día</button>
            </form>
            <?php if ($cierres): ?>
                <ul>
                    <?php foreach ($cierres as $fechaCierre): ?>
                        <li>
                            <?= e((new DateTime($fechaCierre))->format('d/m/Y')) ?>
                            <form method="post" action="admin.php" style="display:inline">
                                <?php csrfField(); ?>
                                <input type="hidden" name="accion" value="abrir_dia">
                                <input type="hidden" name="fecha_cierre" value="<?= e($fechaCierre) ?>">
                                <button type="submit" class="btn-sec btn-sm">Quitar cierre</button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p>No tienes cierres pendientes.</p>
            <?php endif; ?>
        </section>

        <form method="post" action="admin.php" class="auth-card">
            <?php csrfField(); ?>

            <h2>Mis precios</h2>
            <p class="nota">Pon tu precio en euros para cada servicio. Si lo dejas vacío, no lo ofreces.</p>

            <input type="hidden" name="accion" value="guardar_precios">

            <div class="precios">
                <?php foreach ($todos as $d): ?>
                    <label for="precio<?= (int) $d['id_pelado'] ?>"><?= e($d['nombre_pelado']) ?></label>
                    <input
                        id="precio<?= (int) $d['id_pelado'] ?>"
                        type="text"
                        inputmode="decimal"
                        name="precio[<?= (int) $d['id_pelado'] ?>]"
                        value="<?= isset($precios[$d['id_pelado']]) ? number_format((float) $precios[$d['id_pelado']], 2, ',', '') : '' ?>"
                        placeholder="No lo hago"
                    >
                <?php endforeach; ?>
            </div>

            <button type="submit">Guardar precios</button>

        </form>

        <p class="auth-footer">
            <a href="sesion_iniciada.php">Pedir cita</a>
        </p>

    </main>

<script src="horas.js"></script>
    <script>
        <?php if ($citaEdit): ?>
        montarHoras({
            cont: document.getElementById('horas-edit'),
            fecha: document.getElementById('fecha'),
            peluquero: function () { return <?= $idP ?>; },
            excluir: <?= $editarId ?>,
            elegida: <?= json_encode($vHora, JSON_HEX_TAG) ?>
        });
        <?php endif; ?>

        montarHoras({
            cont: document.getElementById('horas-nueva'),
            fecha: document.getElementById('n_fecha'),
            peluquero: function () { return <?= $idP ?>; },
            elegida: <?= json_encode($nHora, JSON_HEX_TAG) ?>
        });
    </script>

</body>

</html>
