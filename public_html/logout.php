<?php
// Start: Controller Logout (cerrar sesión segura)
session_start();

// 1) Vaciar los datos de la sesión
$_SESSION = [];

// 2) Borrar la cookie de sesión (si existe)
if (ini_get('session.use_cookies')) {
  $params = session_get_cookie_params();
  setcookie(
    session_name(),
    '',
    time() - 42000,
    $params['path'],
    $params['domain'],
    $params['secure'],   // true si usas HTTPS
    $params['httponly']  // ayuda contra XSS
  );
}

// 3) Destruir la sesión en el servidor
session_destroy();

// 4) Redirigir (ajusta el destino si prefieres ir al inicio)
header('Location: /login.php');
exit;
// End: Controller Logout
