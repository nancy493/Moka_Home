<?php
// includes/auth.php
// Gestión de sesiones seguras, verificación de roles y redirecciones según sección 5.4.

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    session_start();
}

/**
 * Escapa cadenas para salida segura en HTML.
 */
function e(?string $valor): string
{
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}

/**
 * Genera o devuelve el token CSRF de la sesión actual.
 */
function obtenerTokenCsrf(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Valida el token CSRF recibido por POST.
 */
function verificarCsrf(?string $token): bool
{
    return !empty($token)
        && !empty($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Inicia sesión regenerando el identificador para prevenir fijación de sesión.
 */
function iniciarSesionUsuario(array $usuario): void
{
    session_regenerate_id(true);
    $_SESSION['usuario'] = [
        'id'     => (int)$usuario['id'],
        'nombre' => $usuario['nombre'],
        'correo' => $usuario['correo'],
        'rol'    => $usuario['rol'],
    ];
}

/**
 * Cierra la sesión activa de forma segura.
 */
function cerrarSesionUsuario(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}

/**
 * Devuelve el usuario autenticado o null si es visitante/invitado.
 */
function usuarioActual(): ?array
{
    return $_SESSION['usuario'] ?? null;
}

/**
 * Devuelve la ruta de destino tras iniciar sesión según el rol (sección 5.4).
 */
function rutaPanelPorRol(string $rol): string
{
    return match ($rol) {
        'Administrador' => BASE_URL . '/admin/panel.php',
        'Colaborador'   => BASE_URL . '/tienda/panel.php',
        'Cocinero'      => BASE_URL . '/cocina/cola.php',
        'Repartidor'    => BASE_URL . '/reparto/pedidos.php',
        default         => BASE_URL . '/index.php',
    };
}

/**
 * Exige que el usuario haya iniciado sesión y pertenezca a uno de los roles permitidos.
 */
function exigirRol(array $rolesPermitidos): array
{
    $usuario = usuarioActual();
    if (!$usuario) {
        header('Location: ' . BASE_URL . '/login.php');
        exit;
    }
    if (!in_array($usuario['rol'], $rolesPermitidos, true)) {
        http_response_code(403);
        exit('Acceso denegado: tu rol (' . e($usuario['rol']) . ') no tiene permiso para esta sección.');
    }
    return $usuario;
}