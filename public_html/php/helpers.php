<?php
/**
 * php/helpers.php
 * Funciones comunes para Maxitoys.
 *
 * ⚠️ Requiere: php/conexion.php que expone $pdo (PDO).
 * Usa: require_once __DIR__ . '/conexion.php';
 */

declare(strict_types=1);

// 🔧 Habilitar errores solo en desarrollo (comenta en producción)
ini_set('display_errors', '1');
error_reporting(E_ALL);

// Conexión (asegúrate que $pdo exista)
if (!isset($pdo)) {
  require_once __DIR__ . '/conexion.php';
}

/* ============================================================================
   Helpers de entorno y sanitización
   ========================================================================== */

/** Devuelve instancia PDO global */
function db(): PDO {
  // @phpstan-ignore-next-line
  global $pdo;
  return $pdo;
}

/** Escapar HTML seguro */
function esc_html(?string $s): string {
  return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Escapar para atributos HTML */
function esc_attr(?string $s): string {
  return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Sanitiza texto plano (sin tags, recortado) */
function sanitize_text(?string $s): string {
  return trim(strip_tags((string)$s));
}

/** Mantener solo dígitos (útil para teléfonos) */
function only_digits(?string $s): string {
  return preg_replace('/\D+/', '', (string)$s) ?? '';
}

/** Formato de dinero MXN (por defecto sin decimales) */
function money_mx(float|int $amount, int $decimals = 0): string {
  // miles con punto, decimales con coma (coincide con uso en las vistas)
  return number_format((float)$amount, $decimals, ',', '.');
}

/** Base URL del sitio (https + host) */
function base_url(): string {
  $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? null) == 443);
  $scheme  = $isHttps ? 'https' : 'http';
  $host    = $_SERVER['HTTP_HOST'] ?? '';
  return $host ? "{$scheme}://{$host}" : '';
}

/** URL actual (incluye query) */
function current_url(): string {
  $b = base_url();
  $uri = $_SERVER['REQUEST_URI'] ?? '/';
  return $b . $uri;
}

/** IP del cliente (intenta respetar proxies comunes) */
function client_ip(): string {
  foreach (['HTTP_CF_CONNECTING_IP','HTTP_X_FORWARDED_FOR','HTTP_CLIENT_IP','REMOTE_ADDR'] as $k) {
    if (!empty($_SERVER[$k])) {
      $val = $_SERVER[$k];
      // X-Forwarded-For puede traer lista
      if ($k === 'HTTP_X_FORWARDED_FOR') {
        $parts = array_map('trim', explode(',', $val));
        return $parts[0] ?? $val;
      }
      return $val;
    }
  }
  return '0.0.0.0';
}

/** Hash de sesión anónima (cookie + UA + IP) para vistas únicas por día */
function session_hash(): string {
  if (session_status() === PHP_SESSION_NONE) {
    session_start();
  }
  if (empty($_COOKIE['mx_session'])) {
    $rand = bin2hex(random_bytes(16));
    // 365 días
    setcookie('mx_session', $rand, time()+60*60*24*365, "/");
  } else {
    $rand = $_COOKIE['mx_session'];
  }
  $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
  $ip = client_ip();
  return hash('sha256', $rand.'|'.$ua.'|'.$ip);
}

/* ============================================================================
   CSRF
   ========================================================================== */

function csrf_token(): string {
  if (session_status() === PHP_SESSION_NONE) session_start();
  if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
  }
  return $_SESSION['csrf_token'];
}

function csrf_check(string $token): bool {
  if (session_status() === PHP_SESSION_NONE) session_start();
  return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/* ============================================================================
   Settings (clave/valor)
   ========================================================================== */

function get_setting(string $key, ?string $default = null): ?string {
  try {
    $st = db()->prepare("SELECT svalue FROM settings WHERE skey=:k LIMIT 1");
    $st->execute([':k' => $key]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if ($row && array_key_exists('svalue', $row)) return (string)$row['svalue'];
    return $default;
  } catch (Throwable $e) {
    return $default;
  }
}

/** Guarda/actualiza setting (ON DUPLICATE KEY) */
function set_setting(string $key, string $value): bool {
  try {
    $st = db()->prepare("\n      INSERT INTO settings (skey, svalue) VALUES (:k, :v)\n      ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)\n    ");
    return $st->execute([':k' => $key, ':v' => $value]);
  } catch (Throwable $e) {
    return false;
  }
}

/* --------------------------------------------------------------------------
   Versionado / Cache-busting para assets dinámicos (logo)
   ------------------------------------------------------------------------- */

/**
 * Devuelve la URL del logo con un querystring de versión para bustear cache.
 * - Si la ruta es externa (http/https) devuelve la URL tal cual, pero si existe
 *   setting de versión ('{$logo_key}_version') lo añade: ?v=...
 * - Si la ruta es interna (ej. /uploads/logo.png) intenta calcular filemtime() y
 *   usarlo como versión. Si no encuentra el archivo, busca un setting de versión.
 *
 * @param string $logo_key  La clave en settings (p. ej. 'logo_main')
 * @param string $fallback  Ruta por defecto si no hay setting
 * @return string URL lista para usar en <img src="...">
 */
function logo_url(string $logo_key = 'logo_main', string $fallback = '/img/logo.png'): string {
  $logo = get_setting($logo_key, $fallback) ?? $fallback;

  // Si es URL absoluta externa
  if (preg_match('#^https?://#i', $logo)) {
    // Si hay version guardada en settings, termínala
    $ver = get_setting($logo_key . '_version', null);
    return $ver ? $logo . (strpos($logo, '?') === false ? '?' : '&') . 'v=' . intval($ver) : $logo;
  }

  // Normalizar ruta (esperamos rutas como /uploads/logo.png o img/logo.png)
  $path = $logo;
  $docroot = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/');
  $fullpath = $docroot . '/' . ltrim($path, '/');

  if (file_exists($fullpath)) {
    $mtime = @filemtime($fullpath);
    if ($mtime) return $path . '?v=' . intval($mtime);
  }

  // Si no existe archivo o filemtime falló, intenta usar la versión guardada en settings
  $ver = get_setting($logo_key . '_version', null);
  return $ver ? $path . (strpos($path, '?') === false ? '?' : '&') . 'v=' . intval($ver) : $path;
}

/**
 * Bumpea (actualiza) la versión del logo en settings. Llamar desde el handler de upload
 * después de mover el archivo. Deja un timestamp que fuerza cache-bust.
 */
function bump_logo_version(string $logo_key = 'logo_main'): bool {
  return set_setting($logo_key . '_version', (string)time());
}

/* ============================================================================
   Vehículos / Vistas únicas / Popularidad
   ========================================================================== */

/** Registra vista única por día en vehicle_views (según índice UNIQUE) */
function track_vehicle_view(int $vehicle_id): void {
  try {
    $sh = session_hash();
    $ip = client_ip();
    $st = db()->prepare("\n      INSERT INTO vehicle_views (vehicle_id, session_hash, ip, view_date)\n      VALUES (:vid, :sh, INET6_ATON(:ip), CURRENT_DATE)\n    ");
    $st->execute([':vid'=>$vehicle_id, ':sh'=>$sh, ':ip'=>$ip]);
  } catch (Throwable $e) {
    // Silenciar duplicados / errores de carrera
  }
}

/** Obtén un vehículo por id (para armar mensajes de WA, etc.) */
function get_vehicle(int $id): ?array {
  try {
    $st = db()->prepare("\n      SELECT v.*,\n             (SELECT path FROM vehicle_images WHERE vehicle_id=v.id ORDER BY sort_order ASC, id ASC LIMIT 1) AS cover,\n             (SELECT COUNT(*) FROM vehicle_views vw WHERE vw.vehicle_id=v.id AND vw.view_date >= CURDATE() - INTERVAL 30 DAY) AS views_30\n      FROM vehicles v\n      WHERE v.id = :id\n      LIMIT 1\n    ");
    $st->execute([':id' => $id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
  } catch (Throwable $e) {
    return null;
  }
}

/* ============================================================================
   Rotación Round-Robin (ventas / valuadores) + WhatsApp
   ========================================================================== */

/**
 * Elige siguiente empleado en lista (sales|valuator) con transacción y FOR UPDATE.
 * Respeta 'weight' (ponderación simple): replica entradas según peso.
 * Devuelve ['id'=>int, 'phone'=>string] o [] si no hay.
 */
function rr_pick_employee(string $listKey = 'sales'): array {
  try {
    $pdo = db();
    $pdo->beginTransaction();

    // Lista base
    $st = $pdo->prepare("\n      SELECT id, phone, GREATEST(weight,1) AS w\n      FROM employees\n      WHERE role = :role AND active = 1\n      ORDER BY id ASC\n      FOR UPDATE\n    ");
    $st->execute([':role' => ($listKey === 'valuator' ? 'valuator' : 'sales')]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    if (!$rows) {
      $pdo->rollBack();
      return [];
    }

    // Expandir por peso (lista efectiva)
    $expanded = [];
    foreach ($rows as $r) {
      for ($i=0; $i < (int)$r['w']; $i++) {
        $expanded[] = ['id'=>(int)$r['id'], 'phone'=>$r['phone']];
      }
    }
    $n = count($expanded);

    // Cursor
    $stc = $pdo->prepare("SELECT id, cursor_pos FROM rotation_cursors WHERE list_key=:k FOR UPDATE");
    $stc->execute([':k' => $listKey]);
    $cursor = $stc->fetch(PDO::FETCH_ASSOC);

    if (!$cursor) {
      $pdo->prepare("INSERT INTO rotation_cursors (list_key, cursor_pos) VALUES (:k, 0)")
          ->execute([':k'=>$listKey]);
      $cursor = ['id'=>$pdo->lastInsertId(), 'cursor_pos'=>0];
    }

    $pos = (int)$cursor['cursor_pos'];
    $idx = $n > 0 ? ($pos % $n) : 0;
    $chosen = $expanded[$idx];

    // Avanzar cursor
    $pdo->prepare("UPDATE rotation_cursors SET cursor_pos=:p WHERE id=:id")
        ->execute([':p'=>$pos+1, ':id'=>$cursor['id']]);

    $pdo->commit();
    return $chosen;

  } catch (Throwable $e) {
    if (db()->inTransaction()) db()->rollBack();
    return [];
  }
}

/**
 * Determina el teléfono de WhatsApp y empleado asignado según rotación.
 * $listKey: 'sales' para reservar vehículos, 'valuator' para vender tu auto.
 * Lee settings:
 *   - whatsapp_rotation_enabled (0/1)
 *   - whatsapp_default (fallback)
 * Devuelve ['phone'=>string, 'employee_id'=>int|null]
 */
function get_whatsapp_destination(string $listKey = 'sales'): array {
  $rotation = (int)(get_setting('whatsapp_rotation_enabled', '0') ?? '0');
  $phone = '';
  $empId = null;

  if ($rotation === 1) {
    $pick = rr_pick_employee($listKey);
    if ($pick) {
      $phone = only_digits($pick['phone']);
      $empId = (int)$pick['id'];
    }
  }

  if (!$phone) {
    $phone = only_digits(get_setting('whatsapp_default', '') ?? '');
  }

  return ['phone'=>$phone, 'employee_id'=>$empId];
}

/** Construye link de WhatsApp para un vehículo (usa rotación 'sales' por defecto) */
function wa_link_for_vehicle(int $vehicle_id, ?string $forcedPhone = null): string {
  $veh = get_vehicle($vehicle_id);
  $title = $veh['title'] ?? ("Vehículo ID {$vehicle_id}");
  $url   = base_url() . "/vehiculo.php?id=" . $vehicle_id;

  $dest = $forcedPhone ? only_digits($forcedPhone) : get_whatsapp_destination('sales')['phone'];
  $base = $dest ? "https://wa.me/{$dest}?text=" : "https://wa.me/?text=";

  $text = "Hola, me interesa el auto {$title} (ID: {$vehicle_id}) visto en Maxitoys: {$url}";
  return $base . urlencode($text);
}

/** Construye link de WhatsApp para valuación (usa rotación 'valuator') */
function wa_link_for_appraisal(array $data, ?string $forcedPhone = null): string {
  // $data = ['brand','model','version','year','km','color','name','phone']
  $dest = $forcedPhone ? only_digits($forcedPhone) : get_whatsapp_destination('valuator')['phone'];
  $base = $dest ? "https://wa.me/{$dest}?text=" : "https://wa.me/?text=";

  $lines = [
    "Hola, quiero vender mi auto:",
    "Marca: ".($data['brand']   ?? ''),
    "Modelo: ".($data['model']  ?? ''),
    "Versión: ".($data['version'] ?? ''),
    "Año: ".($data['year'] ?? ''),
    "Kilometraje: ".(($data['km'] ?? '')).' km',
    "Color: ".($data['color'] ?? ''),
    "Contacto: ".($data['name'] ?? '').' - '.only_digits($data['phone'] ?? ''),
    "Visto en Maxitoys (".base_url()."/vender.php)"
  ];
  return $base . urlencode(implode("\n", $lines));
}

/* ============================================================================
   Leads
   ========================================================================== */

/**
 * Registra un lead (click o envío), source: 'reserve' | 'appraise'
 * $vehicle_id permite NULL para valuación.
 */
function record_lead(?int $vehicle_id, ?int $employee_id, string $phone_dest, string $source, ?string $customer_name = null, ?string $customer_phone = null): void {
  try {
    $st = db()->prepare("\n      INSERT INTO leads (vehicle_id, employee_id, phone_dest, source, customer_name, customer_phone)\n      VALUES (:v, :e, :p, :s, :cn, :cp)\n    ");
    $st->execute([
      ':v'  => $vehicle_id,
      ':e'  => $employee_id,
      ':p'  => only_digits($phone_dest),
      ':s'  => $source,
      ':cn' => $customer_name,
      ':cp' => only_digits((string)$customer_phone)
    ]);
  } catch (Throwable $e) {
    // Silencioso; no debe romper UX
  }
}

/* ============================================================================
   Query helpers (paginación/URLs)
   ========================================================================== */

/** Construye query manteniendo parámetros actuales, sobreescribiendo con $overrides y excluyendo $exclude */
function build_query(array $overrides = [], array $exclude = []): string {
  $cur = $_GET ?? [];
  foreach ($exclude as $k) unset($cur[$k]);
  $merged = array_merge($cur, $overrides);
  // Quitar vacíos null/'' para URLs limpias
  foreach ($merged as $k=>$v) {
    if ($v === null || $v === '') unset($merged[$k]);
  }
  return http_build_query($merged);
}

/** Devuelve URL absoluta con query preservada */
function url_with_query(string $path, array $overrides = [], array $exclude = []): string {
  $q = build_query($overrides, $exclude);
  $sep = str_contains($path, '?') ? '&' : '?';
  return rtrim($path, '&?') . ($q ? ($sep.$q) : '');
}

/* ============================================================================
   FIN helpers.php
   ========================================================================== */

/*
Ejemplos de uso:

1) En tu navbar (partial) reemplaza:
   $logoMain = get_setting('logo_main', '/img/logo.png');

   por:
   $logoMain = logo_url('logo_main', '/img/logo.png');

2) En el handler de upload (después de mover el archivo):
   bump_logo_version('logo_main');

3) Evita usar ?v=<?= time() ?> en el src del logo: rompe la cache.

4) Recomiendo habilitar Cache-Control con max-age largo en el servidor y usar este versionado
   para invalidar sólo cuando cambies el logo.

*/
