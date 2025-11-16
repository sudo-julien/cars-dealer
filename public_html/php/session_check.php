<?php
/**
 * php/session_check.php
 * Guard de sesión para páginas protegidas del panel (admin).
 *
 * Uso básico (solo requiere login):
 *   <?php require_once __DIR__ . "/../php/session_check.php"; ?>
 *
 * Uso con roles requeridos (owner/admin/employee/valuator):
 *   <?php $REQUIRED_ROLES = ['owner','admin']; require_once __DIR__ . "/../php/session_check.php"; ?>
 *
 * Notas:
 * - Envía al usuario a /login.php si no ha iniciado sesión.
 * - Corta sesión tras 45 minutos de inactividad.
 * - Evita caché del navegador en páginas privadas.
 * - Regenera el ID de sesión cada 5 minutos para mitigar fijación de sesión.
 */

// ---------- Configuración de cookie de sesión (antes de session_start)
$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
if (session_status() !== PHP_SESSION_ACTIVE) {
  session_set_cookie_params([
    'lifetime' => 0,        // hasta cerrar el navegador
    'path'     => '/',
    'domain'   => '',
    'secure'   => $secure,  // true si usas HTTPS
    'httponly' => true,     // no accesible por JS
    'samesite' => 'Lax',    // evita CSRF básico en navegaciones cross-site
  ]);
  session_start();
}

// ---------- Anti-caché en páginas privadas
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// ---------- Helpers mínimos
function is_logged_in(): bool {
  return !empty($_SESSION['user']) && !empty($_SESSION['user']['id']);
}
function current_user(): array {
  return $_SESSION['user'] ?? [];
}
function has_role(array $roles): bool {
  if (!is_logged_in()) return false;
  $role = $_SESSION['user']['role'] ?? '';
  return in_array($role, $roles, true);
}

// ---------- Timeout por inactividad (45 minutos)
$INACTIVITY_LIMIT = 60 * 45; // 45 min
$now = time();
if (isset($_SESSION['__last_activity']) && ($now - (int)$_SESSION['__last_activity'] > $INACTIVITY_LIMIT)) {
  // Expirar sesión por inactividad
  $_SESSION = [];
  if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
  }
  session_destroy();
  header('Location: /login.php?timeout=1');
  exit;
}
$_SESSION['__last_activity'] = $now;

// ---------- Regeneración periódica del ID de sesión (cada 5 min)
$REGEN_INTERVAL = 60 * 5;
if (empty($_SESSION['__regen_at']) || ($now - (int)$_SESSION['__regen_at'] >= $REGEN_INTERVAL)) {
  session_regenerate_id(true);
  $_SESSION['__regen_at'] = $now;
}

// ---------- Verificación de login
if (!is_logged_in()) {
  $dest = $_SERVER['REQUEST_URI'] ?? '/admin/index.php';
  header('Location: /login.php?redirect=' . urlencode($dest));
  exit;
}

// ---------- Verificación opcional de roles
if (isset($REQUIRED_ROLES) && is_array($REQUIRED_ROLES) && $REQUIRED_ROLES) {
  if (!has_role($REQUIRED_ROLES)) {
    http_response_code(403);
    exit('No autorizado');
  }
}

// (Opcional) Puedes exponer current_user() al resto de la página:
// $u = current_user(); // ['id'=>..., 'email'=>..., 'role'=>...]
