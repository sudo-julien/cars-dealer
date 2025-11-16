<?php
/**
 * php/rotation.php
 * API JSON para rotación (round-robin) y WhatsApp.
 *
 * Acciones soportadas (via ?action=...):
 *   GET  action=status
 *   POST action=toggle                enabled=0|1
 *   POST action=set_default_phone     phone=52XXXXXXXXXX
 *   POST action=reset                 list=sales|valuator
 *   POST action=advance               list=sales|valuator
 *   GET  action=peek                  list=sales|valuator
 *   GET  action=simulate              list=sales|valuator&steps=10
 *
 * Requisitos:
 *  - Autenticación: owner/admin (usa session_check).
 *  - CSRF: en POST enviar 'csrf_token' (o header 'X-CSRF-Token').
 */

declare(strict_types=1);

// --- Guard de sesión + roles
$REQUIRED_ROLES = ['owner','admin'];
require_once __DIR__ . '/session_check.php';

// --- Helpers & DB
require_once __DIR__ . '/helpers.php';

header('Content-Type: application/json; charset=utf-8');

// ---- Utilidades JSON
function json_out(int $code, array $payload): void {
  http_response_code($code);
  echo json_encode($payload, JSON_UNESCAPED_UNICODE);
  exit;
}
function bad_request(string $msg, array $extra = []): void {
  json_out(400, array_merge(['ok'=>false, 'error'=>$msg], $extra));
}

// ---- Lectura de input (form-data, x-www-form-urlencoded o JSON body)
$raw = file_get_contents('php://input');
$body = $raw ? (json_decode($raw, true) ?: []) : [];
$params = array_merge($_GET ?? [], $_POST ?? [], $body);
$action = strtolower(trim($params['action'] ?? ''));

// ---- CSRF para POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $token = $params['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
  if (!csrf_check((string)$token)) {
    bad_request('CSRF inválido. Recarga la página.');
  }
}

// ---- Helpers internos
function fetch_employees(string $role): array {
  $st = db()->prepare("SELECT id, name, phone, active, GREATEST(weight,1) AS weight
                       FROM employees WHERE role=:r ORDER BY id ASC");
  $st->execute([':r'=>$role]);
  return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function get_cursor(string $listKey): int {
  $st = db()->prepare("SELECT cursor_pos FROM rotation_cursors WHERE list_key=:k LIMIT 1");
  $st->execute([':k'=>$listKey]);
  $pos = (int)($st->fetchColumn() ?: 0);
  return $pos;
}

function set_cursor(string $listKey, int $pos): void {
  $st = db()->prepare("
    INSERT INTO rotation_cursors (list_key, cursor_pos)
    VALUES (:k, :p)
    ON DUPLICATE KEY UPDATE cursor_pos=VALUES(cursor_pos)
  ");
  $st->execute([':k'=>$listKey, ':p'=>$pos]);
}

/**
 * Construye arreglo expandido por 'weight', sin modificar cursor real.
 * Devuelve ['expanded'=>[ ['id'=>..,'phone'=>..], ... ], 'pos'=>cursorActual, 'n'=>count]
 */
function expanded_pool(string $listKey): array {
  $role = ($listKey === 'valuator') ? 'valuator' : 'sales';
  $rows = fetch_employees($role);
  if (!$rows) return ['expanded'=>[], 'pos'=>0, 'n'=>0];

  $expanded = [];
  foreach ($rows as $r) {
    $w = max(1, (int)$r['weight']);
    for ($i=0; $i<$w; $i++) {
      $expanded[] = ['id'=>(int)$r['id'], 'phone'=>$r['phone']];
    }
  }
  $pos = get_cursor($listKey);
  return ['expanded'=>$expanded, 'pos'=>$pos, 'n'=>count($expanded)];
}

// ---- Acciones
switch ($action) {

  case 'status': {
    $enabled = (int)(get_setting('whatsapp_rotation_enabled', '0') ?? '0');
    $default = only_digits(get_setting('whatsapp_default', '') ?? '');

    $sales   = fetch_employees('sales');
    $val     = fetch_employees('valuator');
    $cSales  = get_cursor('sales');
    $cVal    = get_cursor('valuator');

    json_out(200, [
      'ok' => true,
      'data' => [
        'rotation_enabled' => $enabled,
        'default_phone'    => $default,
        'cursors'          => ['sales'=>$cSales, 'valuator'=>$cVal],
        'employees'        => ['sales'=>$sales, 'valuator'=>$val],
      ]
    ]);
  } break;

  case 'toggle': {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') bad_request('Usa POST');
    $enabled = isset($params['enabled']) ? (int)$params['enabled'] : null;
    if ($enabled !== 0 && $enabled !== 1) bad_request('enabled debe ser 0 o 1');

    $ok = set_setting('whatsapp_rotation_enabled', (string)$enabled);
    if (!$ok) bad_request('No se pudo actualizar la configuración');
    json_out(200, ['ok'=>true, 'rotation_enabled'=>$enabled]);
  } break;

  case 'set_default_phone': {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') bad_request('Usa POST');
    $phone = only_digits($params['phone'] ?? '');
    if ($phone === '') bad_request('phone requerido (solo dígitos, incluye código de país)');

    $ok = set_setting('whatsapp_default', $phone);
    if (!$ok) bad_request('No se pudo guardar el teléfono');
    json_out(200, ['ok'=>true, 'default_phone'=>$phone]);
  } break;

  case 'reset': {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') bad_request('Usa POST');
    $list = ($params['list'] ?? 'sales');
    if (!in_array($list, ['sales','valuator'], true)) bad_request('list inválido');

    set_cursor($list, 0);
    json_out(200, ['ok'=>true, 'list'=>$list, 'cursor'=>0]);
  } break;

  case 'advance': {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') bad_request('Usa POST');
    $list = ($params['list'] ?? 'sales');
    if (!in_array($list, ['sales','valuator'], true)) bad_request('list inválido');

    // rr_pick_employee AVANZA el cursor de verdad
    $pick = rr_pick_employee($list);
    if (!$pick) bad_request('No hay empleados activos para la lista');

    json_out(200, ['ok'=>true, 'list'=>$list, 'picked'=>$pick, 'cursor'=>get_cursor($list)]);
  } break;

  case 'peek': {
    $list = ($params['list'] ?? 'sales');
    if (!in_array($list, ['sales','valuator'], true)) bad_request('list inválido');

    $pool = expanded_pool($list);
    if ($pool['n'] === 0) bad_request('No hay empleados activos para la lista');

    $idx = $pool['pos'] % $pool['n'];
    $next = $pool['expanded'][$idx];

    json_out(200, ['ok'=>true, 'list'=>$list, 'next'=>$next, 'cursor'=>$pool['pos']]);
  } break;

  case 'simulate': {
    $list = ($params['list'] ?? 'sales');
    $steps = max(1, (int)($params['steps'] ?? 10));
    if (!in_array($list, ['sales','valuator'], true)) bad_request('list inválido');

    $pool = expanded_pool($list);
    if ($pool['n'] === 0) bad_request('No hay empleados activos para la lista');

    $seq = [];
    $pos = $pool['pos'];
    for ($i=0; $i<$steps; $i++) {
      $idx = $pos % $pool['n'];
      $seq[] = $pool['expanded'][$idx];
      $pos++;
    }
    json_out(200, ['ok'=>true, 'list'=>$list, 'from_cursor'=>$pool['pos'], 'sequence'=>$seq]);
  } break;

  default:
    // Doc breve si no pasan action
    json_out(200, [
      'ok'=>true,
      'endpoints'=>[
        'GET  ?action=status',
        'POST ?action=toggle&enabled=0|1&csrf_token=...',
        'POST ?action=set_default_phone&phone=52XXXXXXXXXX&csrf_token=...',
        'POST ?action=reset&list=sales|valuator&csrf_token=...',
        'POST ?action=advance&list=sales|valuator&csrf_token=...',
        'GET  ?action=peek&list=sales|valuator',
        'GET  ?action=simulate&list=sales|valuator&steps=10',
      ]
    ]);
}
