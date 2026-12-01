<?php
// logout.php
// Cierra la sesión activa y redirige al inicio.

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

cerrarSesionUsuario();
header('Location: ' . BASE_URL . '/index.php');
exit;