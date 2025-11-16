<?php
/**
 * php/tracking.php
 * Endpoint público para tracking:
 *  - Vistas únicas de vehículos
 *  - Registro de leads (WhatsApp) para reservar/appraise
 *
 * Ejemplos:
 *  GET  /php/tracking.php?action=view_vehicle&vehicle_id=123
 *  POST /php/tracking.php (action=lead_reserve, vehicle_id=123, redirect=1)
 *  POST /php/tracking.php (action=lead_appraise, name=..., phone=..., brand=..., model=..., year=..., km=..., redirect=1)
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

// Helpers / DB (trae $pdo, y utilidades de rotación, leads, etc.)
require_once __DIR__ . '/helpers.php';

/* ------------------------ Utilidades JSON ------------------------ */
function json_out(int $code, array $payload): void {
  http_response_code($code);
  echo json_encode($payload, JSON_UNESCAPED_UNICODE);
  exit;
}
function bad_request(string $msg, array $extra = []): void {
  json_out(400, array_merge(['ok'=>false, 'error'=>$msg], $extra));
}

/* ------------------------ Leer parámetros ------------------------ */
$raw    = file_get_contents('php://input');
$body   = $raw ? (json_decode($raw, true) ?: []) : [];
$params = array_merge($_GET ?? [], $_POST ?? [], $body);

$action   = strtolower(trim($params['action'] ?? ''));
$redirect = (int)($params['redirect'] ?? 0) === 1;

/* ------------------------ Rutas ------------------------ */
switch ($action) {
  case 'view_vehicle': {
    $vehicle_id = (int)($params['vehicle_id'] ?? 0);
    if ($vehicle_id <= 0) bad_request('vehicle_id inválido');

    track_vehicle_view($vehicle_id);

    // (Opcional) puedes devolver el total últimos 30 días
    $st = db()->prepare("
      SELECT COUNT(*) FROM vehicle_views
      WHERE vehicle_id = :vid AND view_date >= CURDATE() - INTERVAL 30 DAY
    ");
    $st->execute([':vid' => $vehicle_id]);
    $views30 = (int)$st->fetchColumn();

    json_out(200, ['ok'=>true, 'data'=>['vehicle_id'=>$vehicle_id, 'views_30'=>$views30]]);
  } break;

  case 'lead_reserve': {
    // Espera: vehicle_id (int). Cliente es anónimo; guardamos destino y empleado asignado
    $vehicle_id = (int)($params['vehicle_id'] ?? 0);
    if ($vehicle_id <= 0) bad_request('vehicle_id inválido');

    // Destino por rotación (sales) o default
    $dest = get_whatsapp_destination('sales'); // ['phone'=>'52...', 'employee_id'=>int|null]
    $wa   = wa_link_for_vehicle($vehicle_id, $dest['phone'] ?: null);

    // Registrar lead (source=reserve). Si tienes nombre/teléfono del cliente, puedes pasarlos.
    $customer_name  = sanitize_text($params['customer_name'] ?? null);
    $customer_phone = only_digits($params['customer_phone'] ?? null);

    record_lead($vehicle_id, $dest['employee_id'], $dest['phone'] ?? '', 'reserve', $customer_name, $customer_phone);

    if ($redirect && $wa) {
      // Redirige a WhatsApp
      header('Location: ' . $wa);
      // Importante: no imprimir JSON si se redirige.
      exit;
    }

    json_out(200, [
      'ok'=>true,
      'data'=>[
        'vehicle_id'=>$vehicle_id,
        'employee_id'=>$dest['employee_id'],
        'phone_dest'=>$dest['phone'],
        'wa_link'=>$wa
      ]
    ]);
  } break;

  case 'lead_appraise': {
    // Espera: name, phone, brand, model, version?, year, km, color?
    $name   = sanitize_text($params['name']   ?? '');
    $phone  = only_digits($params['phone']   ?? '');
    $brand  = sanitize_text($params['brand']  ?? '');
    $model  = sanitize_text($params['model']  ?? '');
    $version= sanitize_text($params['version']?? '');
    $year   = (int)($params['year'] ?? 0);
    $km     = (int)($params['km']   ?? 0);
    $color  = sanitize_text($params['color']  ?? '');

    if ($name==='' || $phone==='' || $brand==='' || $model==='' || $year<=1900) {
      bad_request('Datos incompletos: name, phone, brand, model, year son obligatorios');
    }

    $dest = get_whatsapp_destination('valuator'); // ['phone'=>'52...', 'employee_id'=>int|null]
    $data = compact('brand','model','version','year','km','color','name','phone');
    $wa   = wa_link_for_appraisal($data, $dest['phone'] ?: null);

    // Guardar lead (vehicle_id NULL en valuación)
    record_lead(null, $dest['employee_id'], $dest['phone'] ?? '', 'appraise', $name, $phone);

    if ($redirect && $wa) {
      header('Location: ' . $wa);
      exit;
    }

    json_out(200, [
      'ok'=>true,
      'data'=>[
        'employee_id'=>$dest['employee_id'],
        'phone_dest'=>$dest['phone'],
        'wa_link'=>$wa
      ]
    ]);
  } break;

  case 'health':
  case 'ping': {
    json_out(200, ['ok'=>true, 'data'=>['time'=>date('c'), 'ip'=>client_ip()]]);
  } break;

  default:
    json_out(200, [
      'ok'=>true,
      'help'=>[
        'GET  ?action=view_vehicle&vehicle_id=123',
        'POST action=lead_reserve {vehicle_id, [customer_name], [customer_phone], [redirect=1]}',
        'POST action=lead_appraise {name, phone, brand, model, [version], year, km, [color], [redirect=1]}',
        'GET  ?action=health'
      ]
    ]);
}
