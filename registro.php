
<?php
require 'config.php';

$error = '';
$ok = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nombre = trim($_POST['nombre'] ?? '');
    $numero = trim($_POST['numero'] ?? '');
    $usuario = trim($_POST['usuario'] ?? '');
    $clave = $_POST['clave'] ?? '';
    $repetir_clave = $_POST['repetir_clave'] ?? '';

    // Validar longitudes antes de consultar/guardar datos.
    if (strlen($nombre) > 100 || strlen($numero) > 20 || strlen($usuario) > 100) {
        $error = 'Revisa la longitud del nombre, teléfono o usuario.';
    } elseif (
        $nombre === '' ||
        $numero === '' ||
        $usuario === '' ||
        $clave === '' ||
        $repetir_clave === ''
    ) {

        $error = 'Rellena todos los campos.';

    // Comprobar que la contraseña tenga una longitud segura y compatible con bcrypt.
    } elseif (strlen($clave) < 10 || strlen($clave) > 72) {

        $error = 'La contraseña debe tener entre 10 y 72 caracteres.';

    } elseif ($clave !== $repetir_clave) {

        $error = 'Las contraseñas no coinciden.';

    } else {

        // Comprobar si el usuario ya existe
        $existe = $pdo->prepare("
            SELECT 1
            FROM usuario
            WHERE nombre_user = ?
        ");

        $existe->execute([$usuario]);

        if ($existe->fetchColumn()) {

            $error = 'Ese nombre de usuario ya existe.';

        } else {

            // Encriptar contraseña
            $claveHash = password_hash(
                $clave,
                PASSWORD_DEFAULT
            );

            // Insertar usuario
            $stmt = $pdo->prepare("
                INSERT INTO usuario (
                    nombre_user,
                    contraseña_user,
                    numero_user
                )
                VALUES (?, ?, ?)
            ");

            $stmt->execute([
                $usuario,
                $claveHash,
                $numero
            ]);

            $ok = '¡Registro completado correctamente!';
        }
    }
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >

    <title>Registro</title>

    <link rel="stylesheet" href="estilos.css">
    <link rel="stylesheet" href="registro.css">

</head>

<body class="auth-page">

    <main class="auth-wrap">

        <form
            method="post"
            action="registro.php"
            class="auth-card"
        >
            <?php csrfField(); ?>

            <h2>Registro</h2>

            <?php if (!empty($error)): ?>

                <p
                    class="form-message error"
                    role="alert"
                >
                    <?= htmlspecialchars(
                        $error,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>
                </p>

            <?php endif; ?>


            <?php if (!empty($ok)): ?>

                <p
                    class="form-message success"
                    role="status"
                >
                    <?= htmlspecialchars(
                        $ok,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>
                </p>

            <?php endif; ?>


            <label for="nombre">
                Usuario
            </label>

            <input
                id="nombre"
                type="text"
                name="nombre"
                maxlength="100"
                required
            >


            <label for="numero">
                Número de teléfono
            </label>

            <input
                id="numero"
                type="tel"
                name="numero"
                maxlength="20"
                required
            >


            <label for="usuario">
                Nombre de usuario
            </label>

            <input
                id="usuario"
                type="text"
                name="usuario"
                maxlength="100"
                required
            >


            <label for="clave">
                Contraseña
            </label>

            <input
                id="clave"
                type="password"
                name="clave"
                maxlength="72"
                required
            >


            <label for="repetir_clave">
                Repetir contraseña
            </label>

            <input
                id="repetir_clave"
                type="password"
                name="repetir_clave"
                maxlength="72"
                required
            >


            <button type="submit">
                Crear cuenta
            </button>

        </form>


        <p class="auth-footer">

            <a href="login.html">
                Iniciar sesión
            </a>

        </p>

    </main>

</body>

</html>
