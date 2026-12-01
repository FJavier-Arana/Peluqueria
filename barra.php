<header class="barra">
    <span><?= e($_SESSION['usuario'] ?? '') ?></span>
    <a class="btn-salir" href="logout.php">Cerrar sesión</a>
</header>
