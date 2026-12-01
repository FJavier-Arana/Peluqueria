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

        [$dt, $error] = validarFechaHora(trim($_POST['fecha'] ?? ''), trim($_POST['hora'] ?? ''), $horas);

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

        [$dt, $error] = validarFechaHora(trim($_POST['fecha'] ?? ''), trim($_POST['hora'] ?? ''), $horas);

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
