<?php
/**
 * vehiculo.php — Backend completo (solo PHP)
 * - Endpoints AJAX: upload_images, set_cover, reorder_images, delete_image, publish_changes, list_images
 * - Estados: pending / published
 * - Portada única por vehículo (is_cover=1) garantizada en transacción
 * - Variables preparadas para la vista: $veh, $imagesPublished, $imagesAll, $csrf, $isAdmin, $fallbackCover, $mainImage, $waLink
 *
 * Reqs:
 *   - php/conexion.php ($pdo PDO)
 *   - Tabla vehicle_images (ver migraciones)
 *   - Carpeta writable: assets/uploads/vehicles/{vehicle_id}/
 *   - Sesión con $_SESSION['user']['role'] === 'admin' para acciones de escritura
 */

declare(strict_types=1);
ini_set('display_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . "/php/conexion.php";
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

// ---- Helpers -------------------------------------------------------------------
if (is_file(__DIR__ . "/php/helpers.php")) require_once __DIR__ . "/php/helpers.php";

if (!function_exists('h')) {
  function h($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}
if (!function_exists('norm_path')) {
  function norm_path($p): string {
    $p = (string)($p ?? '');
    if ($p === '' || $p === '0') return '';
    if (!preg_match('#^https?://#i', $p) && substr($p,0,1) !== '/') { return '/'.ltrim($p,'/'); }
    return $p;
  }
}
if (!function_exists('get_setting')) {
  function get_setting(string $key, $default='') {
    global $pdo;
    try {
      $st = $pdo->prepare("SELECT svalue FROM settings WHERE skey=? LIMIT 1");
      $st->execute([$key]);
      $v = $st->fetchColumn();
      return ($v !== false && $v !== null && $v !== '') ? $v : $default;
    } catch (Throwable $e) { return $default; }
  }
}
if (!function_exists('wa_link')) {
  function wa_link(string $msg, string $phone): string {
    $msgEnc = urlencode($msg);
    $phone  = preg_replace('/\D+/', '', $phone);
    if ($phone !== '') { return "https://api.whatsapp.com/send/?phone={$phone}&text={$msgEnc}&type=phone_number&app_absent=0"; }
    return "https://api.whatsapp.com/send/?text={$msgEnc}&type=phone_number&app_absent=0";
  }
}

// ---- Sesión / seguridad ---------------------------------------------------------
$isLogged = !empty($_SESSION['user']);
$role     = $isLogged ? (string)($_SESSION['user']['role'] ?? '') : '';
$isAdmin  = ($role === 'admin');

if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
$csrf = $_SESSION['csrf'];

function wants_json(): bool {
  $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
  $xrw    = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
  return stripos($accept, 'application/json') !== false || strtolower($xrw) === 'fetch' || strtolower($xrw) === 'xmlhttprequest';
}
function json_out(int $status, $payload): never {
  header('Content-Type: application/json; charset=utf-8');
  http_response_code($status);
  echo json_encode($payload, JSON_UNESCAPED_UNICODE);
  exit;
}
function guard_admin(bool $isAdmin): void {
  if (!$isAdmin) {
    if (wants_json()) json_out(403, ['ok'=>false,'message'=>'Solo administradores.']);
    http_response_code(403); die('Solo administradores.');
  }
}
function guard_csrf(string $provided, string $session): void {
  if (!$provided || !$session || !hash_equals($session, $provided)) {
    if (wants_json()) json_out(400, ['ok'=>false,'message'=>'CSRF inválido']);
    http_response_code(400); die('CSRF inválido');
  }
}

// ---- Parámetro vehículo ---------------------------------------------------------
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) { http_response_code(404); die("Vehículo no encontrado."); }

// ---- Rutas AJAX (POST) ----------------------------------------------------------
$flashOk = '';
$flashErr = '';

try {
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');

    // Listar imágenes (admin)
    if ($action === 'list_images') {
      guard_admin($isAdmin);
      $st = $pdo->prepare("SELECT id, path, sort_order, is_cover, status
                           FROM vehicle_images
                           WHERE vehicle_id = :vid
                           ORDER BY sort_order ASC, id ASC");
      $st->execute([':vid'=>$id]);
      $rows = $st->fetchAll(PDO::FETCH_ASSOC);

      // normalizar path
      foreach ($rows as &$r) { $r['path'] = norm_path($r['path'] ?? ''); }
      unset($r);

      json_out(200, ['ok'=>true, 'images'=>$rows]);
    }

    // Acciones de escritura requieren admin + CSRF
    if (in_array($action, ['upload_images','set_cover','reorder_images','delete_image','publish_changes'], true)) {
      guard_admin($isAdmin);
      guard_csrf((string)($_POST['csrf'] ?? ''), (string)($_SESSION['csrf'] ?? ''));
    }

    // Subir imágenes (quedan en pending)
    if ($action === 'upload_images') {
      if (empty($_FILES['photos']) || !isset($_FILES['photos']['tmp_name'])) {
        json_out(400, ['ok'=>false,'message'=>'No se seleccionó archivo (photos[])']);
      }

      $root = realpath(__DIR__);
      if ($root === false) json_out(500, ['ok'=>false,'message'=>'No se pudo resolver la raíz']);

      $relDir  = 'assets/uploads/vehicles/' . $id;
      $destDir = $root . DIRECTORY_SEPARATOR . $relDir;
      if (!is_dir($destDir) && !mkdir($destDir, 0775, true) && !is_dir($destDir)) {
        json_out(500, ['ok'=>false,'message'=>'No se pudo crear el directorio de destino']);
      }

      $allowedExt = ['jpg','jpeg','png','webp'];
      $MAX_BYTES  = 20 * 1024 * 1024;

      $names = $_FILES['photos']['name'];
      $tmp   = $_FILES['photos']['tmp_name'];
      $errs  = $_FILES['photos']['error'];
      $sizes = $_FILES['photos']['size'];

      $pdo->beginTransaction();
      $inserted = 0; $newImages = [];

      // último sort_order actual
      $maxSort = (int)$pdo->query("SELECT COALESCE(MAX(sort_order),0) FROM vehicle_images WHERE vehicle_id={$id}")
                          ->fetchColumn();

      for ($i = 0, $n = count($names); $i < $n; $i++) {
        $err = (int)$errs[$i];
        if ($err === UPLOAD_ERR_NO_FILE) continue;
        if ($err !== UPLOAD_ERR_OK) throw new RuntimeException('Error al subir (código: '.$err.')');
        if ((int)$sizes[$i] > $MAX_BYTES) throw new RuntimeException('Una imagen excede 20MB');

        $original = (string)$names[$i];
        $safeBase = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($original));
        $ext      = strtolower(pathinfo($safeBase, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExt, true)) throw new RuntimeException('Extensión no permitida: '.$ext);

        $rand    = bin2hex(random_bytes(6));
        $final   = sprintf('%s_%s.%s', date('Ymd_His'), $rand, $ext);
        $destAbs = $destDir . DIRECTORY_SEPARATOR . $final;
        $destRel = $relDir  . '/' . $final;

        if (!is_uploaded_file($tmp[$i]) || !move_uploaded_file($tmp[$i], $destAbs)) {
          throw new RuntimeException('No se pudo mover el archivo subido');
        }
        @chmod($destAbs, 0664);

        $maxSort++;
        $st = $pdo->prepare("
          INSERT INTO vehicle_images (vehicle_id, path, sort_order, is_cover, status, created_at, updated_at)
          VALUES (?, ?, ?, 0, 'pending', NOW(), NOW())
        ");
        $st->execute([$id, $destRel, $maxSort]);
        $imgId = (int)$pdo->lastInsertId();

        $newImages[] = [
          'id'        => $imgId,
          'path'      => norm_path($destRel),
          'sort_order'=> $maxSort,
          'is_cover'  => 0,
          'status'    => 'pending'
        ];
        $inserted++;
      }

      $pdo->commit();
      json_out(200, ['ok'=>true, 'inserted'=>$inserted, 'images'=>$newImages]);
    }

    // Establecer portada (acepta pending o published)
    if ($action === 'set_cover') {
      $imgId = (int)($_POST['image_id'] ?? 0);
      if ($imgId <= 0) json_out(400, ['ok'=>false,'message'=>'image_id inválido']);

      $st = $pdo->prepare("SELECT id FROM vehicle_images WHERE id=? AND vehicle_id=? LIMIT 1");
      $st->execute([$imgId, $id]);
      if (!$st->fetchColumn()) json_out(404, ['ok'=>false,'message'=>'Imagen no encontrada']);

      $pdo->beginTransaction();
      $pdo->prepare("UPDATE vehicle_images SET is_cover=0 WHERE vehicle_id=?")->execute([$id]);
      $pdo->prepare("UPDATE vehicle_images SET is_cover=1, updated_at=NOW() WHERE id=? AND vehicle_id=?")->execute([$imgId, $id]);
      $pdo->commit();

      json_out(200, ['ok'=>true, 'image_id'=>$imgId]);
    }

    // Reordenar (order[] = image_ids en orden final)
    if ($action === 'reorder_images') {
      $order = $_POST['order'] ?? null;
      if (!is_array($order) || empty($order)) json_out(400, ['ok'=>false,'message'=>'order inválido']);

      $pdo->beginTransaction();
      $sort = 0;
      $up = $pdo->prepare("UPDATE vehicle_images SET sort_order=?, updated_at=NOW() WHERE id=? AND vehicle_id=?");
      foreach ($order as $imgId) {
        $imgId = (int)$imgId;
        if ($imgId <= 0) continue;
        $sort++;
        $up->execute([$sort, $imgId, $id]);
      }
      $pdo->commit();

      json_out(200, ['ok'=>true, 'updated'=>count($order)]);
    }

    // Eliminar imagen
    if ($action === 'delete_image') {
      $imgId = (int)($_POST['image_id'] ?? 0);
      if ($imgId <= 0) json_out(400, ['ok'=>false,'message'=>'image_id inválido']);

      $st = $pdo->prepare("SELECT path, is_cover FROM vehicle_images WHERE id=? AND vehicle_id=? LIMIT 1");
      $st->execute([$imgId, $id]);
      $row = $st->fetch(PDO::FETCH_ASSOC);
      if (!$row) json_out(404, ['ok'=>false,'message'=>'Imagen no encontrada']);

      $abs = realpath(__DIR__ . '/' . ltrim((string)$row['path'],'/'));
      if ($abs && is_file($abs)) @unlink($abs);

      $pdo->beginTransaction();
      $pdo->prepare("DELETE FROM vehicle_images WHERE id=? AND vehicle_id=?")->execute([$imgId, $id]);

      // Si eliminaste la portada, elegir otra automáticamente
      if ((int)$row['is_cover'] === 1) {
        $cand = $pdo->prepare("SELECT id FROM vehicle_images
                               WHERE vehicle_id=? AND status='published'
                               ORDER BY sort_order ASC, id ASC LIMIT 1");
        $cand->execute([$id]);
        $newId = (int)$cand->fetchColumn();
        if ($newId <= 0) {
          $cand = $pdo->prepare("SELECT id FROM vehicle_images
                                 WHERE vehicle_id=? AND status='pending'
                                 ORDER BY sort_order ASC, id ASC LIMIT 1");
          $cand->execute([$id]);
          $newId = (int)$cand->fetchColumn();
        }
        if ($newId > 0) {
          $pdo->prepare("UPDATE vehicle_images SET is_cover=0 WHERE vehicle_id=?")->execute([$id]);
          $pdo->prepare("UPDATE vehicle_images SET is_cover=1, updated_at=NOW() WHERE id=? AND vehicle_id=?")
              ->execute([$newId, $id]);
        }
      }

      $pdo->commit();
      json_out(200, ['ok'=>true, 'deleted'=>$imgId]);
    }

    // Publicar cambios: pending -> published y asegurar portada publicada
    if ($action === 'publish_changes') {
      $pdo->beginTransaction();

      // Promover todas las pending
      $pdo->prepare("UPDATE vehicle_images SET status='published', updated_at=NOW() WHERE vehicle_id=? AND status='pending'")
          ->execute([$id]);

      // ¿Hay una portada publicada?
      $st = $pdo->prepare("SELECT id FROM vehicle_images WHERE vehicle_id=? AND is_cover=1 AND status='published' LIMIT 1");
      $st->execute([$id]);
      $coverOk = (int)$st->fetchColumn();

      if ($coverOk <= 0) {
        // Marcar portada a la primera publicada
        $st = $pdo->prepare("SELECT id FROM vehicle_images WHERE vehicle_id=? AND status='published' ORDER BY sort_order ASC, id ASC LIMIT 1");
        $st->execute([$id]);
        $anyPub = (int)$st->fetchColumn();
        if ($anyPub > 0) {
          $pdo->prepare("UPDATE vehicle_images SET is_cover=0 WHERE vehicle_id=?")->execute([$id]);
          $pdo->prepare("UPDATE vehicle_images SET is_cover=1, updated_at=NOW() WHERE id=? AND vehicle_id=?")
              ->execute([$anyPub, $id]);
        } else {
          // Si no hay publicadas (raro), usar cualquier imagen
          $st = $pdo->prepare("SELECT id FROM vehicle_images WHERE vehicle_id=? ORDER BY sort_order ASC, id ASC LIMIT 1");
          $st->execute([$id]);
          $fallback = (int)$st->fetchColumn();
          if ($fallback > 0) {
            $pdo->prepare("UPDATE vehicle_images SET is_cover=0 WHERE vehicle_id=?")->execute([$id]);
            $pdo->prepare("UPDATE vehicle_images SET is_cover=1, updated_at=NOW() WHERE id=? AND vehicle_id=?")
                ->execute([$fallback, $id]);
          }
        }
      }

      $pdo->commit();
      json_out(200, ['ok'=>true, 'message'=>'Cambios publicados']);
    }

    // Acción inválida
    if ($action !== '') json_out(400, ['ok'=>false,'message'=>'Acción no válida']);
  }
} catch (Throwable $e) {
  if (wants_json()) json_out(500, ['ok'=>false,'message'=>$e->getMessage()]);
  $flashErr = $e->getMessage();
}

// ---- Consultas para render (datos para la vista) --------------------------------
$sqlV = "SELECT v.*,
        (SELECT path FROM vehicle_images WHERE vehicle_id=v.id AND status='published' AND is_cover=1 ORDER BY sort_order ASC, id ASC LIMIT 1) AS cover
        FROM vehicles v
        WHERE v.id = :id AND v.is_published = 1";
$stV = $pdo->prepare($sqlV);
$stV->execute([':id'=>$id]);
$veh = $stV->fetch(PDO::FETCH_ASSOC);
if (!$veh) { http_response_code(404); die("Vehículo no disponible."); }

// Imágenes disponibles para galería (no filtramos por status para que siempre aparezcan)
// Traemos sort_order e is_cover para poder marcar la portada correctamente.  Si la
// tabla no tiene imágenes publicadas aún, igualmente mostraremos las que existan.
$stPub = $pdo->prepare(
    "SELECT id, path, sort_order, is_cover, status
     FROM vehicle_images
     WHERE vehicle_id=:id
     ORDER BY COALESCE(sort_order, 9999) ASC, id ASC"
);
$stPub->execute([':id' => $id]);
$imagesPublished = $stPub->fetchAll(PDO::FETCH_ASSOC);
// Normalizar las rutas para todas las imágenes
foreach ($imagesPublished as &$ip) {
  $ip['path'] = norm_path($ip['path'] ?? '');
}
unset($ip);

// Si admin, cargar todas para panel (incluye pending)
$imagesAll = [];
if ($isAdmin) {
  $stAll = $pdo->prepare("SELECT id, path, sort_order, is_cover, status FROM vehicle_images WHERE vehicle_id=:id ORDER BY sort_order ASC, id ASC");
  $stAll->execute([':id'=>$id]);
  $imagesAll = $stAll->fetchAll(PDO::FETCH_ASSOC);
  foreach ($imagesAll as &$ia) { $ia['path'] = norm_path($ia['path'] ?? ''); }
  unset($ia);
}

// ---- Métrica de vistas únicas por día ------------------------------------------
if (empty($_COOKIE['mx_session'])) { $rand = bin2hex(random_bytes(16)); setcookie('mx_session', $rand, time()+60*60*24*365, "/"); }
else { $rand = (string)$_COOKIE['mx_session']; }
$userAgent = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
$ip        = (string)($_SERVER['REMOTE_ADDR'] ?? '');
$session_hash = hash('sha256', $rand.'|'.$userAgent.'|'.$ip);
try {
  $ins = $pdo->prepare("INSERT INTO vehicle_views (vehicle_id, session_hash, ip, view_date) VALUES (:vid, :sh, INET6_ATON(:ip), CURRENT_DATE)");
  $ins->execute([':vid'=>$id, ':sh'=>$session_hash, ':ip'=>$ip]);
} catch (Throwable $e) { /* duplicado del día: OK */ }

// ---- WhatsApp -------------------------------------------------------------------
$waPhone = preg_replace('/\D+/', '', (string)get_setting('whatsapp_default', ''));
$host = isset($_SERVER['HTTP_HOST'])
  ? ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https://' : 'http://') . $_SERVER['HTTP_HOST']
  : '';
$waMsg  = "Hola, me interesa el auto ".($veh['title'] ?? 'Auto')." (ID: ".$veh['id'].") visto en Maxitoys: {$host}/vehiculo.php?id={$id}";
$waLink = wa_link($waMsg, $waPhone);

// ---- Fallback / imagen principal pública ---------------------------------------
$fallbackCover = '/img/default-car.jpg';
if (!is_file(__DIR__ . $fallbackCover)) {
  $fallbackCover = 'data:image/svg+xml;utf8,' .
    rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 300"><rect width="100%" height="100%" fill="#f3f4f6"/><text x="50%" y="50%" dominant-baseline="middle" text-anchor="middle" font-family="Arial" font-size="18" fill="#9ca3af">Sin foto</text></svg>');
}
// Elegimos la imagen principal: buscamos una marcada como portada (is_cover=1) o con sort_order=0.
// Si ninguna cumple, usamos la primera disponible. Si no hay imágenes, caemos a la portada guardada en $veh['cover'] o al fallback.
$mainImage = $fallbackCover;
if (!empty($imagesPublished)) {
  $coverCandidate = null;
  foreach ($imagesPublished as $im) {
    // is_cover puede venir como string/int; sort_order puede ser null
    $isCover = isset($im['is_cover']) ? (int)$im['is_cover'] : 0;
    $sortOrder = isset($im['sort_order']) ? (int)$im['sort_order'] : null;
    if ($isCover === 1 || $sortOrder === 0) {
      $coverCandidate = $im;
      break;
    }
  }
  $chosen = $coverCandidate ?: $imagesPublished[0];
  $candidate = norm_path($chosen['path'] ?? '');
  if ($candidate !== '') $mainImage = $candidate;
} elseif (!empty($veh['cover'])) {
  $candidate = norm_path($veh['cover']);
  if ($candidate !== '') $mainImage = $candidate;
}

// === Aquí termina SOLO el backend PHP. A partir de aquí va el HTML/JS ===
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8" />
  <title><?= h($veh['title']) ?> | Maxitoys</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <meta name="robots" content="index,follow" />
  <script src="https://cdn.tailwindcss.com?plugins=line-clamp"></script>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          colors: {
            white: '#FFFFFF',
            'background-light': '#F8FAFC',
            'primary-text': '#1E293B',
            'secondary-text': '#475569',
            'accent-blue': '#3B82F6',
            'border-light': '#E2E8F0',
            ok: '#16A34A',
            bad: '#DC2626',
            warn: '#F59E0B'
          },
          boxShadow: {
            'xl-soft': '0 25px 40px -20px rgba(0,0,0,.15)',
            'inner-soft': 'inset 0 1px 3px rgba(0,0,0,.06)'
          },
          borderRadius: { '2xl': '1rem' }
        }
      }
    };
  </script>
  <style>
    .dz-hover{ border-color:#3B82F6!important; background:rgba(59,130,246,.05)!important; }
    .drag-ghost{ opacity:.45; }
    .scrollbar-none::-webkit-scrollbar{ display:none; } .scrollbar-none{ -ms-overflow-style:none; scrollbar-width:none; }
    .glass { background: rgba(255,255,255,0.75); backdrop-filter: saturate(160%) blur(6px); }
  </style>
</head>

<body class="bg-background-light text-primary-text antialiased">
  <?php include __DIR__ . "/partials/navbar.php"; ?>

  <!-- HERO / ENCABEZADO -->
  <header class="relative">
    <div class="absolute inset-0 bg-gradient-to-b from-white/0 to-white/70 pointer-events-none"></div>
    <div class="max-w-7xl mx-auto px-6 lg:px-8 pt-6">
      <nav class="text-sm text-secondary-text">
        <a href="/" class="hover:text-primary-text">Inicio</a>
        <span class="mx-2">/</span>
        <a href="/vehiculos.php" class="hover:text-primary-text">Vehículos</a>
        <span class="mx-2">/</span>
        <span class="text-primary-text font-medium line-clamp-1"><?= h($veh['title']) ?></span>
      </nav>

      <div class="mt-4 flex flex-col md:flex-row md:items-end md:justify-between gap-3">
        <div>
          <h1 class="text-3xl md:text-4xl font-extrabold tracking-tight"><?= h($veh['title']) ?></h1>
          <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
            <span class="px-2.5 py-1 rounded-full bg-white border border-border-light text-secondary-text shadow-inner-soft">
              <?= number_format((int)($veh['mileage'] ?? 0)) ?> km
            </span>
            <span class="px-2.5 py-1 rounded-full bg-white border border-border-light text-secondary-text shadow-inner-soft">
              Año <?= (int)($veh['year'] ?? 0) ?>
            </span>
            <?php if (!empty($veh['location'])): ?>
              <span class="px-2.5 py-1 rounded-full bg-white border border-border-light text-secondary-text shadow-inner-soft">
                <?= h($veh['location']) ?>
              </span>
            <?php endif; ?>
          </div>
        </div>

        <div class="flex items-center gap-3">
          <div class="text-3xl md:text-4xl font-extrabold text-accent-blue">
            $<?= number_format((float)($veh['price'] ?? 0), 0, '.', ',') ?>
          </div>
          <a href="<?= h($waLink) ?>" target="_blank" rel="noopener"
             class="inline-flex items-center gap-2 bg-accent-blue text-white rounded-xl px-4 py-3 font-semibold hover:bg-opacity-90 transition-all shadow-sm hover:shadow-xl hover:shadow-accent-blue/30">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor"><path d="M2 3a1 1 0 011-1h2.153a1 1 0 01.986.836l.74 4.435a1 1 0 01-.54 1.06l-1.548.773a11.037 11.037 0 006.105 6.105l.774-1.548a1 1 0 011.059-.54l4.435.74a1 1 0 01.836.986V17a1 1 0 01-1 1h-2C7.82 18 2 12.18 2 5V3z" /></svg>
            WhatsApp
          </a>
        </div>
      </div>
    </div>
  </header>

  <!-- CONTENIDO PRINCIPAL -->
  <main class="max-w-7xl mx-auto px-6 lg:px-8 py-8 lg:py-12">
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12">

      <!-- GALERÍA / Cliente -->
      <section class="lg:col-span-7">
        <!-- Contenedor principal de imagen -->
        <div id="mainImageContainer"
             class="group relative rounded-2xl border border-border-light overflow-hidden bg-white shadow-sm">
          <img id="mainImage"
               src="<?= h($mainImage) ?>"
               onerror="this.onerror=null;this.src='<?= h($fallbackCover) ?>';"
               class="w-full aspect-[4/3] object-cover transition-opacity duration-300 cursor-zoom-in"
               alt="Foto principal del vehículo">
          <div class="pointer-events-none absolute inset-x-0 bottom-0 p-3">
            <div class="glass rounded-lg px-3 py-2 text-[13px] text-secondary-text flex items-center justify-between gap-2">
              <span>Haz clic para ampliar</span>
              <span class="inline-flex items-center gap-1">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 opacity-80" viewBox="0 0 24 24" fill="currentColor"><path d="M10 4a6 6 0 014.472 9.928l3.8 3.8a1 1 0 01-1.415 1.415l-3.8-3.8A6 6 0 1110 4z"/></svg>
                Ver en grande
              </span>
            </div>
          </div>
        </div>

        <!-- Thumbs responsivas -->
        <div class="mt-4">
          <div class="md:hidden mb-2 text-xs text-secondary-text">Desliza para ver todas las fotos</div>
          <div id="thumbs" class="overflow-x-auto">
            <div class="flex gap-2">
            <?php foreach ($imagesPublished as $im):
                $src = norm_path($im['path'] ?? '');
                if ($src === '') $src = $fallbackCover;
                $isCover = (int)($im['is_cover'] ?? 0) === 1;
            ?>
              <button
                class="thumb shrink-0 w-24 h-24 group rounded-lg overflow-hidden ring-offset-2 transition-all duration-200 <?= $isCover ? 'ring-2 ring-accent-blue' : 'ring-1 ring-transparent hover:ring-2 hover:ring-accent-blue/50' ?>"
                data-src="<?= h($src) ?>"
                data-imgid="<?= (int)$im['id'] ?>"
                aria-label="Miniatura">
                <img src="<?= h($src) ?>"
                     class="w-full h-full object-cover group-hover:scale-[1.02] transition-transform"
                     alt="Miniatura"
                     onerror="this.onerror=null;this.src='<?= h($fallbackCover) ?>';">
              </button>
            <?php endforeach; ?>
            </div>
          </div>
        </div>

        <!-- Lightbox -->
        <div id="lightbox" class="fixed inset-0 bg-black/80 z-50 hidden items-center justify-center p-4 backdrop-blur-sm">
          <button id="lightbox-close" class="absolute top-4 right-4 text-white/80 hover:text-white text-5xl transition" aria-label="Cerrar vista">&times;</button>
          <img id="lightbox-image" src="" alt="Vista ampliada" class="max-w-[90vw] max-h-[90vh] rounded-2xl shadow-2xl">
        </div>

        <!-- Beneficios / Highlights -->
        <div class="mt-6 grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div class="flex items-center gap-3 rounded-xl bg-white border border-border-light p-3">
            <div class="h-10 w-10 rounded-lg bg-accent-blue/10 flex items-center justify-center">
              <svg class="h-5 w-5 text-accent-blue" viewBox="0 0 24 24" fill="currentColor"><path d="M9 12l2 2 4-4-1.4-1.4L11 11.2 10.4 10.6z"/><path d="M12 22C6.5 22 2 17.5 2 12S6.5 2 12 2s10 4.5 10 10-4.5 10-10 10zM12 4C7.6 4 4 7.6 4 12s3.6 8 8 8 8-3.6 8-8-3.6-8-8-8z"/></svg>
            </div>
            <div>
              <div class="text-sm font-semibold">Documentación en regla</div>
              <div class="text-xs text-secondary-text">Lista para revisar</div>
            </div>
          </div>
          <div class="flex items-center gap-3 rounded-xl bg-white border border-border-light p-3">
            <div class="h-10 w-10 rounded-lg bg-accent-blue/10 flex items-center justify-center">
              <svg class="h-5 w-5 text-accent-blue" viewBox="0 0 24 24" fill="currentColor"><path d="M13 11h6v2h-6v6h-2v-6H5v-2h6V5h2z"/></svg>
            </div>
            <div>
              <div class="text-sm font-semibold">Financiamiento disponible</div>
              <div class="text-xs text-secondary-text">Consulta requisitos</div>
            </div>
          </div>
        </div>
      </section>

      <!-- ASIDE / Datos + Panel Admin -->
      <aside class="lg:col-span-5 space-y-8">

        <!-- Ficha -->
        <div class="bg-white rounded-2xl border border-border-light shadow-sm p-6 sticky top-6">
          <h3 class="text-xl font-bold mb-4 border-b border-border-light pb-3">Ficha técnica</h3>
          <dl class="text-sm">
            <?php
              $specs = [
                'Kilometraje'    => number_format((int)($veh['mileage'] ?? 0)).' km',
                'Año'            => (int)($veh['year'] ?? 0),
                'Transmisión'    => !empty($veh['transmission']) ? ucfirst($veh['transmission']) : '-',
                'Motor'          => !empty($veh['engine']) ? $veh['engine'] : '-',
                'Tipo'           => ['sedan'=>'Sedán','pickup'=>'Pickup','suv'=>'SUV','van_minivan'=>'Van/Minivan','deportivo'=>'Deportivo','hatchback'=>'Hatchback','coupe'=>'Coupé'][$veh['body_type'] ?? ''] ?? '-',
                'Color exterior' => !empty($veh['color']) ? $veh['color'] : '-',
              ];
              foreach ($specs as $k=>$v):
            ?>
              <div class="flex items-center justify-between py-2.5 border-b border-border-light last:border-b-0">
                <dt class="text-secondary-text"><?= h($k) ?></dt>
                <dd class="font-semibold text-right"><?= h((string)$v) ?></dd>
              </div>
            <?php endforeach; ?>
          </dl>
        </div>

        <!-- Panel Admin (solo admins) -->
        <?php if ($isAdmin): ?>
        <?php
          $pubCount  = 0; $pendCount = 0;
          foreach ($imagesAll as $ia) { if (($ia['status'] ?? '') === 'published') $pubCount++; else $pendCount++; }
          $totalCount = count($imagesAll);
        ?>
        <section class="bg-white rounded-2xl border border-border-light p-6 shadow-sm">
          <div class="flex items-start justify-between gap-3">
            <div>
              <h2 class="text-xl font-bold">Gestión de imágenes</h2>
              <p class="text-sm text-secondary-text">Selecciona archivos; verás miniaturas y barras de progreso. Se suben al dar <strong>Guardar cambios</strong>.</p>
            </div>
            <div class="text-right space-y-1">
              <div class="text-xs text-secondary-text">Estado</div>
              <div class="flex items-center gap-2">
                <span class="inline-flex items-center gap-1 text-xs px-2 py-1 rounded bg-emerald-100 text-emerald-700">Publicadas: <?= $pubCount ?></span>
                <span class="inline-flex items-center gap-1 text-xs px-2 py-1 rounded bg-yellow-100 text-yellow-800">Pendientes: <?= $pendCount ?></span>
                <span class="inline-flex items-center gap-1 text-xs px-2 py-1 rounded bg-slate-100 text-slate-700">Total: <?= $totalCount ?></span>
              </div>
            </div>
          </div>

          <!-- Paso 1: Dropzone -->
          <div id="dropzone"
               class="mt-5 border-2 border-dashed border-border-light rounded-2xl p-6 flex flex-col items-center justify-center gap-3 text-center bg-white transition">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-12 w-12 opacity-70" viewBox="0 0 24 24" fill="currentColor"><path d="M7 16a4 4 0 01-.88-7.903A5.002 5.002 0 0115.9 6.1a4.5 4.5 0 11.9 8.9H7z"/></svg>
            <div class="text-base font-semibold">Arrastra y suelta imágenes</div>
            <div class="text-sm text-secondary-text">o <span id="dzBrowse" class="text-accent-blue underline cursor-pointer">haz clic para elegir</span></div>
            <div class="text-xs text-secondary-text">JPG, JPEG, PNG, WEBP · máx. 20MB c/u</div>
            <input id="photos" name="photos[]" type="file" accept="image/*" multiple class="hidden">
          </div>

          <!-- Paso 2: Cola / progreso -->
          <div class="mt-4">
            <h3 class="text-sm font-semibold text-secondary-text mb-2">Cola de subida</h3>
            <div id="queue" class="space-y-3">
              <!-- filas dinámicas (JS) -->
            </div>
          </div>

          <!-- Paso 3: Guardar / publicar -->
          <div class="mt-5 flex flex-wrap items-center gap-3">
            <button id="btnSave"
                    class="px-4 py-2 rounded-lg bg-ok text-white font-semibold disabled:opacity-50 disabled:cursor-not-allowed shadow-sm hover:shadow">
              Guardar cambios
            </button>
            <div class="text-xs text-secondary-text">
              Se sube, se publica y se refresca la galería automáticamente.
            </div>
          </div>

          <!-- Lista actual -->
          <div class="mt-8">
            <div class="flex items-center justify-between mb-3">
              <h3 class="font-semibold">Tus imágenes</h3>
              <div class="text-xs text-secondary-text flex items-center gap-2">
                <span class="inline-flex items-center gap-1"><svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="12" r="10"/></svg> Arrastra para reordenar</span>
              </div>
            </div>

            <ul id="imageList" class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
              <?php if (!empty($imagesAll)): foreach ($imagesAll as $img):
                    $src = norm_path($img['path'] ?? '');
                    if ($src === '') $src = $fallbackCover;
                    $isCover = (int)($img['is_cover'] ?? 0) === 1;
                    $status  = (string)($img['status'] ?? 'pending');
              ?>
                <li class="admin-card group rounded-xl border border-border-light overflow-hidden bg-white relative"
                    data-imgid="<?= (int)$img['id'] ?>" draggable="true">
                  <div class="relative">
                    <img src="<?= h($src) ?>" class="w-full aspect-square object-cover" alt=""
                         onerror="this.onerror=null;this.src='<?= h($fallbackCover) ?>';">
                    <?php if ($isCover): ?>
                      <div class="portada-badge absolute top-2 left-2 text-xs bg-accent-blue text-white px-2 py-1 rounded">Portada</div>
                      <div class="portada-ring absolute inset-0 ring-2 ring-accent-blue pointer-events-none"></div>
                    <?php endif; ?>
                    <div class="absolute top-2 right-2 text-xs <?= $status==='published'?'bg-emerald-100 text-emerald-700':'bg-yellow-100 text-yellow-800' ?> px-2 py-1 rounded capitalize">
                      <?= h($status) ?>
                    </div>
                  </div>
                  <div class="p-2 flex items-center justify-between gap-2 border-t border-border-light">
                    <button class="set-cover text-xs px-2 py-1 bg-accent-blue/10 text-accent-blue rounded hover:bg-accent-blue/20">Hacer portada</button>
                    <button class="del-img text-xs px-2 py-1 bg-red-50 text-red-700 rounded hover:bg-red-100">Eliminar</button>
                  </div>
                </li>
              <?php endforeach; else: ?>
                <li class="text-sm text-secondary-text">No hay imágenes aún.</li>
              <?php endif; ?>
            </ul>

            <!-- Leyenda -->
            <div class="mt-4 flex flex-wrap items-center gap-2 text-xs text-secondary-text">
              <span class="inline-flex items-center gap-2 px-2 py-1 rounded bg-accent-blue/10 text-accent-blue">
                <span class="h-2.5 w-2.5 rounded-full bg-accent-blue"></span> Portada
              </span>
              <span class="inline-flex items-center gap-2 px-2 py-1 rounded bg-emerald-100 text-emerald-700">
                <span class="h-2.5 w-2.5 rounded-full bg-emerald-600"></span> Publicada
              </span>
              <span class="inline-flex items-center gap-2 px-2 py-1 rounded bg-yellow-100 text-yellow-800">
                <span class="h-2.5 w-2.5 rounded-full bg-yellow-500"></span> Pendiente
              </span>
            </div>
          </div>
        </section>
        <?php endif; ?>

      </aside>
    </div>

    <!-- DESCRIPCIÓN -->
    <section class="mt-12 max-w-7xl mx-auto">
      <div class="bg-white rounded-2xl border border-border-light p-6 md:p-8 shadow-sm">
        <h2 class="text-2xl font-bold mb-4">Descripción</h2>
        <div class="prose prose-lg max-w-none text-secondary-text leading-relaxed">
          <?= nl2br(h($veh['description'] ?? 'No hay descripción disponible para este vehículo.')) ?>
        </div>
      </div>
    </section>
  </main>

  <!-- TOASTS -->
  <div id="toastWrap" class="fixed top-4 right-4 z-[9999] space-y-2"></div>

  <!-- Lightbox ya incluido arriba. Tu JS funcional puede ir aquí abajo, sin cambios. -->

<script>
document.addEventListener('DOMContentLoaded', () => {
  /* ======================= GALERÍA PÚBLICA ======================= */
  const mainImage = document.getElementById('mainImage');
  const mainImageContainer = document.getElementById('mainImageContainer');
  const thumbsWrap = document.getElementById('thumbs');
  const lightbox = document.getElementById('lightbox');
  const lightboxImg = document.getElementById('lightbox-image');
  const closeLb = document.getElementById('lightbox-close');

  function selectMain(src, btn) {
    if (!src || !mainImage) return;
    document.querySelectorAll('.thumb').forEach(b=>{
      b.classList.remove('ring-2','ring-accent-blue');
      b.classList.add('ring-1','ring-transparent');
    });
    if (btn) {
      btn.classList.add('ring-2','ring-accent-blue');
      btn.classList.remove('ring-1','ring-transparent');
    }
    mainImage.style.opacity = '0';
    setTimeout(()=>{ mainImage.src = src; mainImage.style.opacity = '1'; }, 140);
  }

  function bindThumbClicks() {
    thumbsWrap?.querySelectorAll('.thumb').forEach(btn => {
      btn.addEventListener('click', () => selectMain(btn.getAttribute('data-src'), btn));
    });
  }
  bindThumbClicks();

  function openLb(){
    if (!lightbox || !lightboxImg || !mainImage) return;
    lightboxImg.src = mainImage.src;
    lightbox.classList.remove('hidden'); lightbox.classList.add('flex');
  }
  function hideLb(){
    lightbox.classList.add('hidden'); lightbox.classList.remove('flex');
  }
  mainImageContainer?.addEventListener('click', openLb);
  closeLb?.addEventListener('click', hideLb);
  lightbox?.addEventListener('click', (e)=>{ if (e.target === lightbox) hideLb(); });

  /* ======================= ADMIN (pendiente -> subir al guardar) ======================= */
  const isAdmin = <?= $isAdmin ? 'true' : 'false' ?>;
  const csrf    = "<?= h($csrf) ?>";
  if (!isAdmin) return;

  const dz        = document.getElementById('dropzone');
  const dzBrowse  = document.getElementById('dzBrowse');
  const input     = document.getElementById('photos');
  const queue     = document.getElementById('queue');
  const imageList = document.getElementById('imageList');
  const btnSave   = document.getElementById('btnSave');

  // Estado local
  let pendingFiles = [];        // [{file, rowEl, cardEl, localIdx}]
  let nextLocalIdx = 1;
  let stagedCoverLocalIdx = 0;  // si marcan portada en una imagen pendiente

  // ---------- Utilidades ----------
  function toast(msg, ok=true) {
    const w = document.getElementById('toastWrap');
    const el = document.createElement('div');
    el.className = `rounded-lg px-4 py-2 shadow-xl ${ok?'bg-green-600 text-white':'bg-red-600 text-white'}`;
    el.textContent = msg;
    w.appendChild(el);
    setTimeout(()=>el.remove(), 2800);
  }
  function postForm(action, extraFormData={}) {
    const form = new FormData();
    form.append('action', action);
    if (action !== 'list_images') form.append('csrf', csrf);
    for (const [k,v] of Object.entries(extraFormData)) form.append(k, v);
    return fetch(window.location.href, {
      method:'POST',
      headers:{ 'X-Requested-With':'fetch', 'Accept':'application/json' },
      body: form
    }).then(r=>r.json());
  }
  function makeQueueRow(name, sizeBytes) {
    const size = (sizeBytes/1024/1024).toFixed(2)+' MB';
    const el = document.createElement('div');
    el.className = 'w-full rounded-lg border border-border-light p-3 bg-white';
    el.innerHTML = `
      <div class="text-sm font-medium truncate">${name} <span class="text-xs text-secondary-text">(${size})</span></div>
      <div class="h-2 bg-gray-100 rounded mt-2 overflow-hidden">
        <div class="h-full w-0" data-role="bar" style="background:#3B82F6"></div>
      </div>
      <div class="text-xs text-secondary-text mt-1" data-role="state">Listo para subir…</div>
    `;
    return el;
  }
  function ensureNoPlaceholder() {
    const placeholder = imageList?.querySelector('li.text-sm.text-secondary-text');
    if (placeholder) placeholder.remove();
  }
  function createStagedCard(localIdx, objUrl) {
    ensureNoPlaceholder();
    const li = document.createElement('li');
    li.className = 'admin-card group rounded-lg border border-dashed border-border-light overflow-hidden bg-white relative';
    li.setAttribute('data-localidx', String(localIdx));
    li.innerHTML = `
      <div class="relative">
        <img src="${objUrl}" class="w-full aspect-square object-cover" alt="">
        <div class="absolute top-2 right-2 text-xs bg-yellow-100 text-yellow-800 px-2 py-1 rounded">pendiente</div>
      </div>
      <div class="p-2 flex items-center justify-between gap-2 border-t border-border-light">
        <button class="set-cover text-xs px-2 py-1 bg-accent-blue/10 text-accent-blue rounded hover:bg-accent-blue/20">Hacer portada</button>
        <button class="del-img text-xs px-2 py-1 bg-red-50 text-red-700 rounded hover:bg-red-100">Quitar</button>
      </div>
    `;
    // Quitar de la cola local
    li.querySelector('.del-img')?.addEventListener('click', ()=>{
      pendingFiles = pendingFiles.filter(p => p.localIdx !== localIdx);
      li.remove();
      toast('Imagen retirada de la cola');
    });
    // Marcar portada “intención”
    li.querySelector('.set-cover')?.addEventListener('click', ()=>{
      stagedCoverLocalIdx = localIdx;
      updateCoverUI(null, localIdx);
      toast('Se marcará como portada al guardar cambios');
    });
    imageList.prepend(li);
    return li;
  }
  function updateCoverUI(serverImgId=null, localIdx=null) {
    // Limpiar admin
    imageList.querySelectorAll('.admin-card .portada-badge').forEach(n=>n.remove());
    imageList.querySelectorAll('.admin-card .portada-ring').forEach(n=>n.remove());
    // Limpiar thumbs públicas
    thumbsWrap?.querySelectorAll('.thumb').forEach(b=>{
      b.classList.remove('ring-2','ring-accent-blue');
      b.classList.add('ring-1','ring-transparent');
    });

    let targetCard = null;
    if (serverImgId) {
      targetCard = imageList.querySelector(`.admin-card[data-imgid="${serverImgId}"]`);
    } else if (localIdx) {
      targetCard = imageList.querySelector(`.admin-card[data-localidx="${localIdx}"]`);
    }

    if (targetCard) {
      const rel = targetCard.querySelector('div.relative');
      const badge = document.createElement('div');
      badge.className = 'portada-badge absolute top-2 left-2 text-xs bg-accent-blue text-white px-2 py-1 rounded';
      badge.textContent = 'Portada';
      rel.appendChild(badge);
      const ring = document.createElement('div');
      ring.className = 'portada-ring absolute inset-0 ring-2 ring-accent-blue pointer-events-none';
      rel.appendChild(ring);
    }

    if (serverImgId) {
      const t = thumbsWrap?.querySelector(`.thumb[data-imgid="${serverImgId}"]`);
      if (t) {
        t.classList.add('ring-2','ring-accent-blue');
        t.classList.remove('ring-1','ring-transparent');
        const src = t.getAttribute('data-src');
        if (src) selectMain(src, t);
      }
    }
  }
  function bindUploadedCardEvents(li) {
    const imgId = li.getAttribute('data-imgid');
    // Portada
    li.querySelector('.set-cover')?.addEventListener('click', ()=>{
      postForm('set_cover', { image_id: imgId }).then(res=>{
        if (res.ok) { updateCoverUI(imgId, null); toast('Portada actualizada'); }
        else toast(res.message||'No se pudo marcar portada', false);
      }).catch(()=>toast('Fallo de red', false));
    });
    // Eliminar
    li.querySelector('.del-img')?.addEventListener('click', ()=>{
      if (!confirm('¿Eliminar esta imagen?')) return;
      postForm('delete_image', { image_id: imgId }).then(res=>{
        if (res.ok) {
          // quitar card
          li.remove();
          // quitar thumb si existe
          thumbsWrap?.querySelector(`.thumb[data-imgid="${imgId}"]`)?.remove();
          toast('Imagen eliminada');
        } else toast(res.message||'No se pudo eliminar', false);
      }).catch(()=>toast('Fallo de red', false));
    });
    // DnD reordenar
    li.setAttribute('draggable','true');
    li.addEventListener('dragstart', (e)=>{
      li.classList.add('drag-ghost');
      e.dataTransfer.setData('text/plain', imgId);
    });
    li.addEventListener('dragend', ()=> li.classList.remove('drag-ghost'));
    imageList.addEventListener('dragover', (e)=> e.preventDefault());
    imageList.addEventListener('drop', (e)=>{
      e.preventDefault();
      const draggedId = e.dataTransfer.getData('text/plain');
      const target = e.target.closest('.admin-card[data-imgid]');
      if (!draggedId || !target) return;
      const draggedEl = imageList.querySelector(`.admin-card[data-imgid="${draggedId}"]`);
      if (draggedEl && draggedEl !== target) {
        const cards = [...imageList.children];
        const targetIdx = cards.indexOf(target);
        const draggedIdx = cards.indexOf(draggedEl);
        if (draggedIdx < targetIdx) target.after(draggedEl);
        else target.before(draggedEl);
        saveOrder();
      }
    });
  }
  function saveOrder() {
    const order = [...imageList.querySelectorAll('.admin-card[data-imgid]')].map(el => el.getAttribute('data-imgid'));
    postForm('reorder_images', { 'order[]': order }).then(res=>{
      if (res.ok) toast('Orden actualizado');
      else toast(res.message || 'No se pudo guardar orden', false);
    }).catch(()=>toast('Fallo de red', false));
  }

  // ---------- Reconstruir lista admin + thumbs públicas desde servidor ----------
  function rebuildFromServer(images) {
    // ADMIN
    imageList.innerHTML = '';
    if (!images.length) {
      imageList.innerHTML = `<li class="text-sm text-secondary-text">No hay imágenes aún.</li>`;
    } else {
      images.forEach(row=>{
        const li = document.createElement('li');
        li.className = 'admin-card group rounded-lg border border-border-light overflow-hidden bg-white relative';
        li.setAttribute('data-imgid', String(row.id));
        const path = row.path?.startsWith('/') ? row.path : ('/'+row.path);
        li.innerHTML = `
          <div class="relative">
            <img src="${path}" class="w-full aspect-square object-cover" alt="">
            ${String(row.is_cover)==='1' ? '<div class="portada-badge absolute top-2 left-2 text-xs bg-accent-blue text-white px-2 py-1 rounded">Portada</div><div class="portada-ring absolute inset-0 ring-2 ring-accent-blue pointer-events-none"></div>' : ''}
            <div class="absolute top-2 right-2 text-xs ${row.status==='published'?'bg-emerald-100 text-emerald-700':'bg-yellow-100 text-yellow-800'} px-2 py-1 rounded capitalize">${row.status}</div>
          </div>
          <div class="p-2 flex items-center justify-between gap-2 border-t border-border-light">
            <button class="set-cover text-xs px-2 py-1 bg-accent-blue/10 text-accent-blue rounded hover:bg-accent-blue/20">Hacer portada</button>
            <button class="del-img text-xs px-2 py-1 bg-red-50 text-red-700 rounded hover:bg-red-100">Eliminar</button>
          </div>
        `;
        imageList.appendChild(li);
        bindUploadedCardEvents(li);
      });
    }

    // PÚBLICO (solo published)
    if (thumbsWrap) {
      const published = images.filter(i => i.status === 'published');
      thumbsWrap.innerHTML = '';
      published.forEach(im=>{
        const path = im.path?.startsWith('/') ? im.path : ('/'+im.path);
        const isCover = String(im.is_cover) === '1';
        const btn = document.createElement('button');
        btn.className = `thumb group rounded-lg overflow-hidden ring-offset-2 transition-all duration-200 ${isCover?'ring-2 ring-accent-blue':'ring-1 ring-transparent hover:ring-2 hover:ring-accent-blue/50'}`;
        btn.setAttribute('data-src', path);
        btn.setAttribute('data-imgid', String(im.id));
        btn.innerHTML = `<img src="${path}" class="w-full aspect-square object-cover group-hover:scale-[1.02] transition-transform" alt="Miniatura">`;
        btn.addEventListener('click', ()=> selectMain(path, btn));
        thumbsWrap.appendChild(btn);
        if (isCover) selectMain(path, btn);
      });
      bindThumbClicks();
    }
  }

  // ---------- Stagear archivos (NO subir aún) ----------
  function stageFiles(files) {
    if (!files || !files.length) return;
    [...files].forEach(file=>{
      const row = makeQueueRow(file.name, file.size);
      queue.prepend(row);
      const objUrl = URL.createObjectURL(file);
      const localIdx = nextLocalIdx++;
      const cardEl = createStagedCard(localIdx, objUrl);
      pendingFiles.push({ file, rowEl: row, cardEl, localIdx });
    });
    btnSave?.removeAttribute('disabled');
  }

  // ---------- Eventos Dropzone ----------
  ['dragenter','dragover'].forEach(ev => dz.addEventListener(ev, e => { e.preventDefault(); e.stopPropagation(); dz.classList.add('dz-hover'); }));
  ['dragleave','drop'].forEach(ev => dz.addEventListener(ev, e => { e.preventDefault(); e.stopPropagation(); dz.classList.remove('dz-hover'); }));
  dz.addEventListener('drop', e => { if (e.dataTransfer?.files) stageFiles(e.dataTransfer.files); });

  dzBrowse.addEventListener('click', ()=> input.click());
  // Evitar que hacer click dentro de botones del panel dispare el file picker
  dz.addEventListener('click', (e)=>{ if (e.target === dz) input.click(); });
  input.addEventListener('change', ()=> stageFiles(input.files));

  // ---------- Bindear cards ya subidas al cargar ----------
  imageList?.querySelectorAll('.admin-card[data-imgid]').forEach(bindUploadedCardEvents);

  // ---------- Guardar cambios: SUBIR pendientes -> MARCAR portada -> PUBLICAR -> refrescar ----------
  btnSave?.addEventListener('click', async ()=>{
    btnSave.setAttribute('disabled','disabled');

    try {
      // 1) Subir cada pendiente con barra de progreso
      const uploadedMap = new Map(); // localIdx -> image_id del servidor
      for (const item of pendingFiles) {
        const { file, rowEl, localIdx, cardEl } = item;
        const bar = rowEl.querySelector('[data-role="bar"]');
        const state = rowEl.querySelector('[data-role="state"]');

        const form = new FormData();
        form.append('action','upload_images');
        form.append('csrf', csrf);
        form.append('photos[]', file, file.name);

        const xhr = new XMLHttpRequest();
        const p = new Promise((resolve)=> {
          xhr.open('POST', window.location.href, true);
          xhr.setRequestHeader('X-Requested-With','fetch');
          xhr.setRequestHeader('Accept','application/json');
          xhr.upload.onprogress = (e)=>{
            if (e.lengthComputable) {
              const pct = Math.round((e.loaded/e.total)*100);
              bar.style.width = pct+'%';
              state.textContent = `Subiendo… ${pct}%`;
            }
          };
          xhr.onload = ()=>{
            let ok = false, res = {};
            try { res = JSON.parse(xhr.responseText||'{}'); } catch {}
            if (xhr.status>=200 && xhr.status<300 && res.ok && Array.isArray(res.images) && res.images[0]) {
              const img = res.images[0];
              ok = true;
              bar.style.width = '100%';
              state.textContent = 'Completado';
              // Convertir card staged a card subida (status pending hasta publicar)
              cardEl.removeAttribute('data-localidx');
              cardEl.setAttribute('data-imgid', String(img.id));
              const chip = cardEl.querySelector('.absolute.top-2.right-2');
              if (chip) { chip.className = 'absolute top-2 right-2 text-xs bg-yellow-100 text-yellow-800 px-2 py-1 rounded'; chip.textContent = 'pending'; }
              bindUploadedCardEvents(cardEl);
              uploadedMap.set(localIdx, img.id);
            } else {
              state.textContent = res.message || 'Error';
              cardEl.classList.add('bg-red-50','border-red-200');
              toast(res.message || 'Error al subir', false);
            }
            resolve(ok);
          };
          xhr.onerror = ()=>{
            state.textContent = 'Fallo de red';
            cardEl.classList.add('bg-red-50','border-red-200');
            toast('Fallo de red', false);
            resolve(false);
          };
        });
        xhr.send(form);
        await p;
      }

      // 2) Si la portada se marcó en una imagen “pendiente”, ahora que ya tiene id, fijarla
      if (stagedCoverLocalIdx) {
        const serverId = uploadedMap.get(stagedCoverLocalIdx);
        if (serverId) {
          const res = await postForm('set_cover', { image_id: serverId });
          if (res.ok) updateCoverUI(serverId, null);
        }
        stagedCoverLocalIdx = 0;
      }

      // 3) Publicar todos los pending -> published
      const resPub = await postForm('publish_changes');
      if (!resPub.ok) throw new Error(resPub.message || 'No se pudo publicar');

      // 4) Refrescar lista desde el servidor y re-marcar portada + thumbs
      const resList = await postForm('list_images');
      if (resList.ok && Array.isArray(resList.images)) {
        rebuildFromServer(resList.images);
        const portada = resList.images.find(i => String(i.is_cover)==='1');
        if (portada) updateCoverUI(portada.id, null);
      }

      // 5) Limpiar cola y estado local
      pendingFiles = [];
      queue.innerHTML = '';
      toast('Cambios guardados y publicados');

    } catch (err) {
      toast(err.message || 'Error al guardar cambios', false);
    } finally {
      btnSave.removeAttribute('disabled');
    }
  });
});
</script>

</body>
</html>
