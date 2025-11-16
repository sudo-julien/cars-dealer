<?php
// admin/vehicle_edit.php
// Flujo simplificado: un solo formulario (especificaciones + imágenes).
// Al guardar: crea/actualiza el vehículo, sube imágenes y REDIRIGE a /admin/vehicles.php.

declare(strict_types=1);

$REQUIRED_ROLES = ['owner','admin'];
require_once __DIR__ . "/../php/session_check.php";
require_once __DIR__ . "/../php/helpers.php";
$pdo  = db();
$msg  = '';
$err  = [];
$csrf = csrf_token();

function h($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function v_int($v, $min=null, $max=null) {
  if ($v === '' || $v === null) return null;
  $n = (int)$v;
  if ($min !== null && $n < $min) $n = $min;
  if ($max !== null && $n > $max) $n = $max;
  return $n;
}
function v_str($v, int $max=255): string { return mb_substr(trim((string)$v), 0, $max); }
function parse_price($s): float {
  $clean = preg_replace('/[^\d.,]/', '', (string)$s);
  $clean = str_replace(',', '', $clean);
  return (float)$clean;
}
function ensure_vehicle_dir(int $vid): array {
  $abs = __DIR__ . "/../uploads/vehicles/{$vid}";
  $web = "/uploads/vehicles/{$vid}";
  if (!is_dir($abs)) @mkdir($abs, 0775, true);
  return [$abs, $web];
}
function validate_image_upload(array $f): ?string {
  $err = $f['error'] ?? UPLOAD_ERR_NO_FILE;
  if ($err === UPLOAD_ERR_NO_FILE) return null; // no file -> lo ignoramos silencioso
  if ($err !== UPLOAD_ERR_OK) return "Error al subir archivo (código ".$err.").";
  if (($f['size'] ?? 0) > 8*1024*1024) return "Archivo demasiado grande (máx 8MB).";

  $allowed = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
  $mime = null;
  if (class_exists('finfo')) {
    $fi = new finfo(FILEINFO_MIME_TYPE);
    $mime = $fi->file($f['tmp_name']);
  }
  if (!$mime) {
    $info = @getimagesize($f['tmp_name']);
    if ($info && isset($info['mime'])) $mime = $info['mime'];
  }
  if (!$mime || !isset($allowed[$mime])) return "Formato no permitido (JPG/PNG/WEBP).";
  return null;
}
function bust_cache(string $url): string {
  $path = parse_url($url, PHP_URL_PATH) ?: '';
  if ($path && isset($_SERVER['DOCUMENT_ROOT'])) {
    $local = rtrim($_SERVER['DOCUMENT_ROOT'], '/').$path;
    if (@is_file($local)) {
      $ts = @filemtime($local);
      if ($ts) return $url.(str_contains($url,'?') ? '&' : '?').'v='.$ts;
    }
  }
  return $url;
}
function fetch_images(PDO $pdo, int $vid): array {
  $st = $pdo->prepare("SELECT id, path, sort_order FROM vehicle_images WHERE vehicle_id=? ORDER BY sort_order ASC, id ASC");
  $st->execute([$vid]);
  return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}
function get_vehicle_data_from_post(): array {
  return [
    'title'        => v_str($_POST['title'] ?? '', 200),
    'brand'        => v_str($_POST['brand'] ?? '', 100),
    'model'        => v_str($_POST['model'] ?? '', 100),
    'version'      => v_str($_POST['version'] ?? '', 100),
    'year'         => v_int($_POST['year'] ?? '', 1900, (int)date('Y')+1),
    'mileage'      => v_int($_POST['mileage'] ?? '', 0, 10000000),
    'price'        => parse_price($_POST['price'] ?? 0),
    'body_type'    => v_str($_POST['body_type'] ?? '', 40),
    'color'        => v_str($_POST['color'] ?? '', 50),
    'location'     => v_str($_POST['location'] ?? '', 120),
    'is_published' => isset($_POST['is_published']) ? 1 : 0,
    'description'  => mb_substr(trim((string)($_POST['description'] ?? '')),0,4000),
    // Nuevos campos para especificar motor y transmisión
    'engine'       => v_str($_POST['engine'] ?? '', 60),
    'transmission' => v_str($_POST['transmission'] ?? '', 30),
  ];
}
$bodyTypes = [
  'sedan'=>'Sedán','pickup'=>'Pickup','suv'=>'SUV','van_minivan'=>'Van/Minivan',
  'deportivo'=>'Deportivo','hatchback'=>'Hatchback','coupe'=>'Coupé'
];

$id     = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$action = $_GET['action'] ?? ($id>0 ? 'edit' : 'new');

// ========= POST: un solo submit para guardar datos + imágenes =========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'save_all') {
  if (!csrf_check($_POST['csrf_token'] ?? '')) {
    header("Location: /admin/vehicles.php?msg=" . urlencode("CSRF inválido")); exit;
  }
  $id = (int)($_POST['id'] ?? 0);
  try {
    $data = get_vehicle_data_from_post();
    if ($data['title'] === '' || $data['price'] <= 0 || !$data['year']) {
      throw new Exception("Título, precio y año son obligatorios.");
    }

    $created = false;
    if ($id > 0) {
      // update
      $sql = "UPDATE vehicles SET
          title=:title, brand=:brand, model=:model, version=:version,
          year=:year, mileage=:mileage, price=:price, body_type=:body_type,
          color=:color, location=:location, is_published=:is_published, description=:description,
          engine=:engine, transmission=:transmission
          WHERE id=:id";
      $st = $pdo->prepare($sql);
      $ok = $st->execute($data + ['id'=>$id]);
      if (!$ok) throw new Exception("No se pudo actualizar el vehículo.");
    } else {
      // insert primero para obtener id
      $sql = "INSERT INTO vehicles
        (title,brand,model,version,year,mileage,price,body_type,color,location,is_published,description,engine,transmission,created_at)
        VALUES
        (:title,:brand,:model,:version,:year,:mileage,:price,:body_type,:color,:location,:is_published,:description,:engine,:transmission,NOW())";
      $st = $pdo->prepare($sql);
      $ok = $st->execute($data);
      if (!$ok) throw new Exception("No se pudo crear el vehículo.");
      $id = (int)$pdo->lastInsertId();
      $created = true;
    }

    // Subir imágenes (si hay)
    $uploaded = 0;
    if (!empty($_FILES['photos']) && is_array($_FILES['photos']['name'])) {
      [$abs,$web] = ensure_vehicle_dir($id);
      if (!is_dir($abs) || !is_writable($abs)) {
        throw new Exception("No se puede escribir en {$abs}. Revisa permisos (chmod 775 / propietario).");
      }
      $names = $_FILES['photos']['name'];
      $tmp   = $_FILES['photos']['tmp_name'];
      $errs  = $_FILES['photos']['error'];
      $sizes = $_FILES['photos']['size'];

      // sort base
      $maxSort = (int)$pdo->query("SELECT COALESCE(MAX(sort_order),-1) FROM vehicle_images WHERE vehicle_id={$id}")->fetchColumn();

      for ($i=0; $i<count($names); $i++) {
        $file = ['name'=>$names[$i],'tmp_name'=>$tmp[$i],'error'=>$errs[$i],'size'=>$sizes[$i]];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
        $e = validate_image_upload($file);
        if ($e) { $err[] = h($file['name']).": ".$e; continue; }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION) ?: 'jpg');
        $mimeInfo = @getimagesize($file['tmp_name']);
        if ($mimeInfo && isset($mimeInfo['mime'])) {
          if ($mimeInfo['mime']==='image/jpeg') $ext='jpg';
          elseif ($mimeInfo['mime']==='image/png') $ext='png';
          elseif ($mimeInfo['mime']==='image/webp') $ext='webp';
        }
        $safe = uniqid('v_', true) . "." . $ext;
        $dest = $abs . "/" . $safe;
        if (move_uploaded_file($file['tmp_name'], $dest)) {
          @chmod($dest, 0664);
          $webPath = $web . "/" . $safe;
          $maxSort++;
          // si es la primera imagen total, ponla como portada (sort_order = 0)
          if ($maxSort === 0) {
            $sort = 0;
          } else {
            $sort = $maxSort;
          }
          $stI = $pdo->prepare("INSERT INTO vehicle_images (vehicle_id, path, sort_order, created_at) VALUES (?,?,?,NOW())");
          $stI->execute([$id, $webPath, $sort]);
          $uploaded++;
        } else {
          $err[] = "No se pudo mover el archivo subido: ".h($file['name']);
        }
      }
    }

    // Redirigir SIEMPRE al listado tras guardar
    $base = "/admin/vehicles.php";
    $msg = $created ? "Vehículo creado" : "Vehículo actualizado";
    if ($uploaded>0) $msg .= " (+{$uploaded} foto".($uploaded>1?'s':'').")";
    if (!empty($err)) $msg .= " (con advertencias: ".count($err).")";
    header("Location: {$base}?msg=" . urlencode($msg));
    exit;

  } catch (Throwable $e) {
    // En caso de error, vuelve a esta página con mensaje en GET
    header("Location: /admin/vehicle_edit.php?id={$id}&error=" . urlencode($e->getMessage()));
    exit;
  }
}

// ========= Acciones secundarias (solo en edición) =========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') !== 'save_all') {
  if (!csrf_check($_POST['csrf_token'] ?? '')) {
    header("Location: /admin/vehicles.php?msg=" . urlencode('CSRF inválido')); exit;
  }
  $do = $_POST['do'] ?? '';
  $id = (int)($_POST['id'] ?? 0);
  try {
    if ($do === 'delete_vehicle' && $id>0) {
      $pdo->beginTransaction();
      $imgs = $pdo->prepare("SELECT path FROM vehicle_images WHERE vehicle_id=?");
      $imgs->execute([$id]);
      foreach ($imgs->fetchAll(PDO::FETCH_COLUMN) as $path) {
        $abs = __DIR__ . "/../" . ltrim($path, '/');
        if (is_file($abs)) @unlink($abs);
      }
      $pdo->prepare("DELETE FROM vehicle_images WHERE vehicle_id=?")->execute([$id]);
      $pdo->prepare("DELETE FROM vehicles WHERE id=?")->execute([$id]);
      $pdo->commit();
      header("Location: /admin/vehicles.php?msg=" . urlencode('Vehículo eliminado')); exit;
    }
    elseif ($do === 'delete_image' && $id>0) {
      $imgId = (int)($_POST['img_id'] ?? 0);
      $st = $pdo->prepare("SELECT path FROM vehicle_images WHERE id=:i AND vehicle_id=:v");
      $st->execute([':i'=>$imgId, ':v'=>$id]);
      if ($row = $st->fetch(PDO::FETCH_ASSOC)) {
        $abs = __DIR__ . "/../" . ltrim($row['path'],'/');
        if (is_file($abs)) @unlink($abs);
        $pdo->prepare("DELETE FROM vehicle_images WHERE id=?")->execute([$imgId]);
      }
      header("Location: /admin/vehicle_edit.php?id={$id}&msg=" . urlencode('Imagen eliminada')); exit;
    }
    elseif ($do === 'img_move' && $id>0) {
      $imgId = (int)($_POST['img_id'] ?? 0);
      $dir   = $_POST['dir'] ?? 'up';
      $st = $pdo->prepare("SELECT id, sort_order FROM vehicle_images WHERE id=:i AND vehicle_id=:v");
      $st->execute([':i'=>$imgId, ':v'=>$id]);
      if ($cur = $st->fetch(PDO::FETCH_ASSOC)) {
        $curSort = (int)$cur['sort_order'];
        if ($dir==='up') {
          $st2 = $pdo->prepare("SELECT id, sort_order FROM vehicle_images WHERE vehicle_id=:v AND sort_order<:s ORDER BY sort_order DESC LIMIT 1");
        } else {
          $st2 = $pdo->prepare("SELECT id, sort_order FROM vehicle_images WHERE vehicle_id=:v AND sort_order>:s ORDER BY sort_order ASC LIMIT 1");
        }
        $st2->execute([':v'=>$id, ':s'=>$curSort]);
        if ($adj = $st2->fetch(PDO::FETCH_ASSOC)) {
          $pdo->prepare("UPDATE vehicle_images SET sort_order=:s WHERE id=:i")->execute([':s'=>$adj['sort_order'], ':i'=>$cur['id']]);
          $pdo->prepare("UPDATE vehicle_images SET sort_order=:s WHERE id=:i")->execute([':s'=>$curSort,         ':i'=>$adj['id']]);
        }
      }
      header("Location: /admin/vehicle_edit.php?id={$id}&msg=" . urlencode('Orden actualizado')); exit;
    }
    elseif ($do === 'set_cover' && $id>0) {
      $imgId = (int)($_POST['img_id'] ?? 0);
      $pdo->beginTransaction();
      $pdo->prepare("UPDATE vehicle_images SET sort_order = sort_order + 1 WHERE vehicle_id=?")->execute([$id]);
      $pdo->prepare("UPDATE vehicle_images SET sort_order = 0 WHERE id=? AND vehicle_id=?")->execute([$imgId, $id]);
      $pdo->commit();
      header("Location: /admin/vehicle_edit.php?id={$id}&msg=" . urlencode('Portada actualizada')); exit;
    }
  } catch (Throwable $e) {
    header("Location: /admin/vehicle_edit.php?id={$id}&error=" . urlencode($e->getMessage())); exit;
  }
}

// ========= GET: cargar datos =========
$vehicle = null;
if ($id > 0) {
  $st = $pdo->prepare("SELECT * FROM vehicles WHERE id=? LIMIT 1");
  $st->execute([$id]);
  $vehicle = $st->fetch(PDO::FETCH_ASSOC);
  if (!$vehicle) {
    header("Location: /admin/vehicles.php?msg=" . urlencode("Vehículo no encontrado"));
    exit;
  }
}

$DEFAULT_IMG = '/img/default-car.jpg';
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <title><?= ($id ?? 0) > 0 ? 'Editar' : 'Nuevo' ?> vehículo | Admin</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50 text-slate-800 antialiased">
  <?php include __DIR__ . "/../partials/navbar.php"; ?>

  <main class="max-w-6xl mx-auto px-4 lg:px-6 pb-16 pt-8">
    <header class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-slate-200 pb-5">
      <div>
        <h1 class="text-2xl font-bold"><?= ($id ?? 0) > 0 ? 'Editar Vehículo' : 'Nuevo Vehículo' ?></h1>
        <p class="text-slate-500 mt-1"><?= ($id ?? 0) > 0 ? h($vehicle['title'] ?? '') : 'Llena los campos y añade fotos. Se guardará todo con un solo clic.' ?></p>
      </div>
      <a href="/admin/vehicles.php" class="px-4 py-2 rounded-lg text-sm font-semibold bg-white border border-slate-200 hover:bg-slate-50">← Volver al listado</a>
    </header>

    <?php if (!empty($_GET['error'])): ?>
      <div class="mt-4 p-3 rounded bg-red-50 border border-red-200 text-red-700 text-sm"><?= h($_GET['error']) ?></div>
    <?php endif; ?>
    <?php if (!empty($_GET['msg'])): ?>
      <div class="mt-4 p-3 rounded bg-green-50 border border-green-200 text-green-700 text-sm"><?= h($_GET['msg']) ?></div>
    <?php endif; ?>

    <section class="mt-6 bg-white rounded-xl shadow-sm border border-slate-200 p-6">
      <!-- UN SOLO FORMULARIO -->
      <form id="vehicleForm" method="post" action="<?= h($_SERVER['REQUEST_URI'] ?? '') ?>" enctype="multipart/form-data" class="space-y-8">
        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
        <input type="hidden" name="do" value="save_all">
        <?php if (($id ?? 0) > 0): ?><input type="hidden" name="id" value="<?= (int)$id ?>"><?php endif; ?>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
          <div class="space-y-6">
            <div>
              <label class="block text-sm font-semibold mb-1.5 text-slate-600">Título *</label>
              <input name="title" required class="w-full border-slate-200 rounded-lg py-2.5 px-3 bg-slate-50 focus:ring focus:ring-blue-200" value="<?= h($vehicle['title'] ?? '') ?>" placeholder="Ej: Chevrolet Tahoe LT 2017 4x4">
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div><label class="block text-sm font-semibold mb-1.5 text-slate-600">Marca</label><input name="brand" class="w-full border-slate-200 rounded-lg py-2.5 px-3 bg-slate-50" value="<?= h($vehicle['brand'] ?? '') ?>"></div>
              <div><label class="block text-sm font-semibold mb-1.5 text-slate-600">Modelo</label><input name="model" class="w-full border-slate-200 rounded-lg py-2.5 px-3 bg-slate-50" value="<?= h($vehicle['model'] ?? '') ?>"></div>
              <div><label class="block text-sm font-semibold mb-1.5 text-slate-600">Versión</label><input name="version" class="w-full border-slate-200 rounded-lg py-2.5 px-3 bg-slate-50" value="<?= h($vehicle['version'] ?? '') ?>"></div>
              <div><label class="block text-sm font-semibold mb-1.5 text-slate-600">Año *</label><input type="number" name="year" min="1950" max="<?= (int)date('Y')+1 ?>" required class="w-full border-slate-200 rounded-lg py-2.5 px-3 bg-slate-50" value="<?= h($vehicle['year'] ?? '') ?>"></div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div><label class="block text-sm font-semibold mb-1.5 text-slate-600">Precio (MXN) *</label><input type="text" name="price" required class="w-full border-slate-200 rounded-lg py-2.5 px-3 bg-slate-50" value="<?= h($vehicle['price'] ?? '') ?>" placeholder="195,500"></div>
              <div><label class="block text-sm font-semibold mb-1.5 text-slate-600">Kilometraje</label><input type="number" name="mileage" min="0" class="w-full border-slate-200 rounded-lg py-2.5 px-3 bg-slate-50" value="<?= h($vehicle['mileage'] ?? '') ?>"></div>
              <div>
                <label class="block text-sm font-semibold mb-1.5 text-slate-600">Carrocería</label>
                <select name="body_type" class="w-full border-slate-200 rounded-lg py-2.5 px-3 bg-slate-50">
                  <option value="">— No especificado —</option>
                  <?php foreach($bodyTypes as $k=>$label): ?>
                    <option value="<?= h($k) ?>" <?= (($vehicle['body_type'] ?? '') === $k ? 'selected' : '') ?>><?= h($label) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div><label class="block text-sm font-semibold mb-1.5 text-slate-600">Color</label><input name="color" class="w-full border-slate-200 rounded-lg py-2.5 px-3 bg-slate-50" value="<?= h($vehicle['color'] ?? '') ?>"></div>
              <div><label class="block text-sm font-semibold mb-1.5 text-slate-600">Ubicación</label><input name="location" class="w-full border-slate-200 rounded-lg py-2.5 px-3 bg-slate-50" value="<?= h($vehicle['location'] ?? '') ?>"></div>
              <div class="flex items-center gap-2 mt-2">
                <input type="checkbox" name="is_published" value="1" <?= !empty($vehicle['is_published'])?'checked':'' ?> class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                <span class="text-sm font-semibold text-slate-700">Publicado y visible</span>
              </div>
            </div>

            <!-- Motor y transmisión: campos adicionales -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label class="block text-sm font-semibold mb-1.5 text-slate-600">Motor</label>
                <input name="engine" class="w-full border-slate-200 rounded-lg py-2.5 px-3 bg-slate-50" value="<?= h($vehicle['engine'] ?? '') ?>" placeholder="Ej: 2.0L Turbo, V6 3.6L">
              </div>
              <div>
                <label class="block text-sm font-semibold mb-1.5 text-slate-600">Transmisión</label>
                <select name="transmission" class="w-full border-slate-200 rounded-lg py-2.5 px-3 bg-slate-50">
                  <?php
                    // Lista de tipos de transmisión (manual, automática, CVT, DCT, Tiptronic, otra).
                    $tx = strtolower((string)($vehicle['transmission'] ?? ''));
                    $opts = [
                      'manual'     => 'Manual',
                      'automática' => 'Automática',
                      'cvt'        => 'CVT',
                      'dct'        => 'Doble embrague (DCT)',
                      'tiptronic'  => 'Tiptronic',
                      'otra'       => 'Otra'
                    ];
                    foreach ($opts as $val => $txt) {
                      $sel = ($tx === strtolower($val)) ? 'selected' : '';
                      echo "<option value=\"".h($val)."\" {$sel}>".h($txt)."</option>";
                    }
                  ?>
                </select>
              </div>
            </div>
            <div>
              <label class="block text-sm font-semibold mb-1.5 text-slate-600">Descripción</label>
              <textarea name="description" rows="6" class="w-full border-slate-200 rounded-lg py-2.5 px-3 bg-slate-50" placeholder="Especificaciones, mantenimiento, historial..."><?= h($vehicle['description'] ?? '') ?></textarea>
            </div>
          </div>

          <!-- Fotos dentro del mismo formulario -->
          <div class="space-y-3">
            <label class="block text-sm font-semibold text-slate-600">Fotografías del vehículo</label>
            <p class="text-xs text-slate-500">Puedes seleccionar varias (JPG/PNG/WEBP, máx 8MB c/u). La primera (si no hay previas) será la portada.</p>
            <input id="photo-upload" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple class="block w-full rounded-lg border border-slate-200 bg-slate-50 p-2.5">
            <?php if (($id ?? 0) > 0): ?>
              <div class="mt-4 grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3">
                <?php $imgs = fetch_images($pdo, (int)$id); if (empty($imgs)): ?>
                  <div class="col-span-full text-sm text-slate-500 text-center py-6">Aún no hay fotos.</div>
                <?php else: foreach ($imgs as $im):
                    $isCover = (int)($im['sort_order'] ?? 9999) === 0;
                    $imgPath = bust_cache($im['path'] ?? $DEFAULT_IMG);
                ?>
                  <div class="relative group border rounded-lg overflow-hidden <?= $isCover ? 'border-blue-500' : 'border-slate-200' ?>">
                    <?php if($isCover): ?>
                      <span class="absolute top-1.5 left-1.5 z-10 px-2 py-0.5 bg-blue-600 text-white text-[10px] font-bold rounded-full uppercase">Portada</span>
                    <?php endif; ?>
                    <img src="<?= h($imgPath) ?>" class="w-full aspect-[4/3] object-cover" alt="Foto del vehículo" loading="lazy" decoding="async"
                      onerror="this.onerror=null;this.src='<?= h($DEFAULT_IMG) ?>';">
                    <div class="absolute inset-0 bg-black/60 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center p-2">
                      <div class="flex flex-wrap items-center justify-center gap-1.5">
                        <form method="post" action="<?= h($_SERVER['REQUEST_URI'] ?? '') ?>" class="inline">
                          <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                          <input type="hidden" name="do" value="img_move">
                          <input type="hidden" name="id" value="<?= (int)$id ?>">
                          <input type="hidden" name="img_id" value="<?= (int)$im['id'] ?>">
                          <input type="hidden" name="dir" value="up">
                          <button title="Mover ↑" class="h-8 w-8 flex items-center justify-center bg-white/20 rounded-full hover:bg-white/30 text-white">↑</button>
                        </form>
                        <form method="post" action="<?= h($_SERVER['REQUEST_URI'] ?? '') ?>" class="inline">
                          <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                          <input type="hidden" name="do" value="img_move">
                          <input type="hidden" name="id" value="<?= (int)$id ?>">
                          <input type="hidden" name="img_id" value="<?= (int)$im['id'] ?>">
                          <input type="hidden" name="dir" value="down">
                          <button title="Mover ↓" class="h-8 w-8 flex items-center justify-center bg-white/20 rounded-full hover:bg-white/30 text-white">↓</button>
                        </form>
                        <form method="post" action="<?= h($_SERVER['REQUEST_URI'] ?? '') ?>" class="inline">
                          <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                          <input type="hidden" name="do" value="set_cover">
                          <input type="hidden" name="id" value="<?= (int)$id ?>">
                          <input type="hidden" name="img_id" value="<?= (int)$im['id'] ?>">
                          <button title="Portada ★" class="h-8 w-8 flex items-center justify-center bg-white/20 rounded-full hover:bg-white/30 text-white">★</button>
                        </form>
                        <form method="post" action="<?= h($_SERVER['REQUEST_URI'] ?? '') ?>" class="inline" onsubmit="return confirm('¿Eliminar esta imagen?')">
                          <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                          <input type="hidden" name="do" value="delete_image">
                          <input type="hidden" name="id" value="<?= (int)$id ?>">
                          <input type="hidden" name="img_id" value="<?= (int)$im['id'] ?>">
                          <button title="Eliminar" class="h-8 w-8 flex items-center justify-center bg-red-600/80 rounded-full hover:bg-red-600 text-white">🗑</button>
                        </form>
                      </div>
                    </div>
                  </div>
                <?php endforeach; endif; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <div class="pt-2 border-t border-slate-200">
          <button type="submit" class="px-5 py-2.5 rounded-lg bg-blue-600 text-white font-bold hover:bg-blue-700">
            Guardar todo
          </button>
          <?php if (($id ?? 0) > 0): ?>
            <button form="deleteForm" class="ml-2 px-4 py-2 rounded-lg bg-red-600 text-white text-sm hover:bg-red-700" onclick="return confirm('¿Eliminar este vehículo?')">Eliminar</button>
          <?php endif; ?>
        </div>
      </form>

      <?php if (($id ?? 0) > 0): ?>
      <form id="deleteForm" method="post" action="<?= h($_SERVER['REQUEST_URI'] ?? '') ?>">
        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
        <input type="hidden" name="do" value="delete_vehicle">
        <input type="hidden" name="id" value="<?= (int)$id ?>">
      </form>
      <?php endif; ?>
    </section>
  </main>
</body>
</html>
