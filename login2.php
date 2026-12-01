<?php
require 'config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: login.html');
    exit;
}

try {

    $usuario = trim($_POST['usuario'] ?? '');
    $clave = $_POST['clave'] ?? '';

    $mensaje = '';

    if ($usuario === '' || $clave === '') {

        $mensaje = 'Introduce el usuario y la contraseña.';

    } else {

        /*
         * Buscamos el usuario en la tabla usuario
         */
        $stmt = $pdo->prepare("
            SELECT 
                id_user,
                nombre_user,
                contraseña_user,
                numero_user
            FROM usuario
            WHERE nombre_user = ?
        ");

        $stmt->execute([$usuario]);

        $usuarioBD = $stmt->fetch();

        if (!$usuarioBD) {

            $mensaje = 'Usuario o contraseña incorrectos.';

        } else {

            $claveGuardada = $usuarioBD['contraseña_user'];

            /*
             * Comprobamos si la contraseña está almacenada
             * mediante password_hash()
             */
            $esHash = password_get_info($claveGuardada)['algo'] !== null;

            if ($esHash) {

                $claveCorrecta = password_verify(
                    $clave,
                    $claveGuardada
                );

            } else {

                /*
                 * Compatibilidad con contraseñas almacenadas
                 * directamente en la BBDD.
                 */
                $claveCorrecta = hash_equals(
                    $claveGuardada,
                    $clave
                );
            }

            if ($claveCorrecta) {
                if (!$esHash) {
                    $upgrade = $pdo->prepare('UPDATE usuario SET contraseña_user = ? WHERE id_user = ?');
                    $upgrade->execute([password_hash($clave, PASSWORD_DEFAULT), $usuarioBD['id_user']]);
                }

                /*
                 * Guardamos los datos necesarios en la sesión.
                 */
                session_regenerate_id(true);
                unset($_SESSION['csrf_token']);
                $_SESSION['id_user'] = (int) $usuarioBD['id_user'];
                $_SESSION['usuario'] = $usuarioBD['nombre_user'];
                $_SESSION['numero_user'] = $usuarioBD['numero_user'];

                header('Location: sesion_iniciada.php');
                exit;

            } else {

                $mensaje = 'Usuario o contraseña incorrectos.';
            }
        }
    }

} catch (PDOException $e) {

    $mensaje = 'Error al conectar con la base de datos.';
}
?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Iniciar sesión</title>

    <link rel="stylesheet" href="estilos.css">
    <link rel="stylesheet" href="login.css">

</head>

<body class="auth-page">

    <main class="auth-wrap">

        <form method="post" action="login2.php" class="auth-card">
            <?php csrfField(); ?>

            <h2>Iniciar sesión</h2>

            <?php if ($mensaje !== ''): ?>

                <p class="form-message error" role="alert">
                    <?= htmlspecialchars(
                        $mensaje,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>
                </p>

            <?php endif; ?>

            <label for="usuario">
                Usuario
            </label>

            <input
                id="usuario"
                type="text"
                name="usuario"
                maxlength="100"
                required
                value="<?= htmlspecialchars(
                    $usuario,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>"
            >

            <label for="clave">
                Contraseña
            </label>

            <input
                id="clave"
                type="password"
                name="clave"
                maxlength="255"
                required
            >

            <button type="submit">
                Iniciar sesión
            </button>

        </form>

        <p class="auth-footer">
            <a href="login.html">
                Volver al inicio de sesión
            </a>
        </p>

    </main>

</body>

</html>
