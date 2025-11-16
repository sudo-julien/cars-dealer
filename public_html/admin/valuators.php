<?php
// Start: Admin Valuators (CRUD + Rotación valuadores)
// 🔒 Solo owner/admin
$REQUIRED_ROLES = ['owner','admin'];
require_once __DIR__ . "/../php/session_check.php";
require_once __DIR__ . "/../php/helpers.php";

$pdo  = db();
$msg  = '';
$err  = [];
$csrf = csrf_token();

/* -------------------- Helpers locales -------------------- */
function fstr($v, $max=255){ return mb_substr(trim((string)$v), 0, $max); }
function fint($v, $min=null, $max=null){
  if ($v === '' || $v === null) return null;
  $n = (int)$v;
  if ($min!==null && $n < $min) $n = $min;
  if ($max!==null && $n > $max) $n = $max;
  return $n;
}

/* -------------------- Acciones POST -------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_check($_POST['csrf_token'] ?? '')) {
    $err[] = "CSRF inválido. Recarga la página.";
  } else {
    $do = $_POST['do'] ?? '';
    try {
      if ($do === 'save') {
        $id    = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $name  = fstr($_POST['name'] ?? '', 120);
        $phone = only_digits($_POST['phone'] ?? '');
        $weight= fint($_POST['weight'] ?? 1, 1, 100);
        $active= isset($_POST['active']) ? 1 : 0;

        if ($name === '' || $phone === '') throw new Exception("Nombre y teléfono son obligatorios.");
        if (strlen($phone) < 8 || strlen($phone) > 15) throw new Exception("Teléfono inválido. Incluye código de país (ej. 52...).");

        if ($id > 0) {
          $st = $pdo->prepare("UPDATE employees
                               SET name=:name, phone=:phone, weight=:weight, active=:active
                               WHERE id=:id AND role='valuator'");
          $st->execute([':name'=>$name, ':phone'=>$phone, ':weight'=>$weight, ':active'=>$active, ':id'=>$id]);
          $msg = "Valuador actualizado.";
        } else {
          $st = $pdo->prepare("INSERT INTO employees (name, role, phone, weight, active, created_at)
                               VALUES (:name, 'valuator', :phone, :weight, :active, NOW())");
          $st->execute([':name'=>$name, ':phone'=>$phone, ':weight'=>$weight, ':active'=>$active]);
          $msg = "Valuador creado.";
        }

      } elseif ($do === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare("UPDATE employees SET active = 1 - active WHERE id=? AND role='valuator'")->execute([$id]);
        $msg = "Estado actualizado.";

      } elseif ($do === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM employees WHERE id=? AND role='valuator'")->execute([$id]);
        $msg = "Valuador eliminado.";

      } elseif ($do === 'advance') {
        // Avanza cursor real de valuadores
        rr_pick_employee('valuator');
        $msg = "Rotación (valuadores): avanzado 1 paso.";

      } elseif ($do === 'reset_cursor') {
        $pdo->prepare("
          INSERT INTO rotation_cursors (list_key, cursor_pos) VALUES ('valuator',0)
          ON DUPLICATE KEY UPDATE cursor_pos=0
        ")->execute();
        $msg = "Cursor de valuadores reiniciado.";
      }

    } catch (Throwable $e) {
      $err[] = $e->getMessage();
    }
  }
}

/* -------------------- Estado de rotación + default phone -------------------- */
$rotation_enabled = (int)(get_setting('whatsapp_rotation_enabled','0') ?? '0');
$default_phone    = only_digits(get_setting('whatsapp_default','') ?? '');

/* Peek del siguiente sin avanzar cursor */
function rr_peek_valuator(): ?array {
  $pdo = db();
  $st = $pdo->prepare("SELECT id, phone, GREATEST(weight,1) AS w FROM employees WHERE role='valuator' AND active=1 ORDER BY id ASC");
  $st->execute();
  $rows = $st->fetchAll(PDO::FETCH_ASSOC);
  if (!$rows) return null;

  $pool = [];
  foreach ($rows as $r) {
    for ($i=0; $i<(int)$r['w']; $i++) $pool[] = ['id'=>(int)$r['id'], 'phone'=>$r['phone']];
  }
  if (!$pool) return null;

  $pos = (int)db()->query("SELECT COALESCE((SELECT cursor_pos FROM rotation_cursors WHERE list_key='valuator' LIMIT 1),0)")->fetchColumn();
  $idx = $pos % count($pool);
  return $pool[$idx];
}
$peek = rr_peek_valuator();

/* -------------------- Filtros de listado -------------------- */
$q     = fstr($_GET['q'] ?? '', 120);
$actF  = isset($_GET['active']) ? (int)$_GET['active'] : -1; // -1 = todos

$where = ["role='valuator'"];
$args  = [];
if ($q !== '') { $where[]="(name LIKE :q OR phone LIKE :q)"; $args[':q']="%{$q}%"; }
if ($actF === 0 || $actF === 1) { $where[]="active=:a"; $args[':a']=$actF; }

$whereSql = implode(' AND ', $where);
$rows = $pdo->prepare("SELECT id, name, phone, weight, active, created_at
                       FROM employees
                       WHERE {$whereSql}
                       ORDER BY active DESC, weight DESC, id ASC");
$rows->execute($args);
$valuators = $rows->fetchAll(PDO::FETCH_ASSOC);

/* -------------------- Edición si id -------------------- */
$edit = null;
if (isset($_GET['id']) && ctype_digit((string)$_GET['id'])) {
  $sid = (int)$_GET['id'];
  if ($sid>0) {
    $st = $pdo->prepare("SELECT id, name, phone, weight, active FROM employees WHERE id=? AND role='valuator'");
    $st->execute([$sid]);
    $edit = $st->fetch(PDO::FETCH_ASSOC) ?: null;
  }
}
// End PHP header
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title><?= ($id ?? 0) > 0 ? 'Editar' : 'Nuevo' ?> vehículo | Admin Maxitoys</title>
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        // Paleta de colores unificada con el diseño del sitio.
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        'white': '#FFFFFF',
                        'background-light': '#F8FAFC',
                        'primary-text': '#1E293B',
                        'secondary-text': '#475569',
                        'accent-blue': '#3B82F6',
                        'border-light': '#E2E8F0',
                        'success-green': '#16A34A',
                        'danger-red': '#DC2626',
                        'warning-yellow': '#F59E0B'
                    }
                }
            }
        }
    </script>
</head>
<body class="bg-background-light text-primary-text antialiased">
    <?php include __DIR__ . "/../partials/navbar.php"; ?>

    <main class="max-w-7xl mx-auto px-6 lg:px-8 py-12">

        <header class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-border-light pb-6">
            <div>
                <h1 class="text-3xl font-extrabold text-primary-text"><?= ($id ?? 0) > 0 ? 'Editar Vehículo' : 'Nuevo Vehículo' ?></h1>
                <p class="text-secondary-text mt-1"><?= ($id ?? 0) > 0 ? h($vehicle['title'] ?? '') : 'Completa la información y guarda para poder subir las fotos.' ?></p>
            </div>
            <nav class="flex items-center gap-2 flex-wrap">
                <a href="/admin/vehicles.php" class="px-4 py-2 rounded-lg text-sm font-semibold bg-white border border-border-light text-primary-text hover:bg-background-light transition-colors">← Volver al listado</a>
                <?php if (($id ?? 0) > 0): ?>
                    <a href="/vehiculo.php?id=<?= (int)$id ?>" target="_blank" class="px-4 py-2 rounded-lg text-sm font-semibold text-accent-blue bg-accent-blue/10 hover:bg-accent-blue/20 transition-colors">Ver en sitio</a>
                <?php endif; ?>
            </nav>
        </header>

        <div class="py-6 space-y-4">
            <?php if (!empty($_GET['created'])): ?>
                <div class="bg-green-100 border-l-4 border-success-green text-green-800 rounded-r-lg p-4 text-sm font-medium">Vehículo creado. Ahora sube fotos.</div>
            <?php endif; ?>

            <?php if (isset($msg) && $msg): ?>
            <div class="bg-green-100 border-l-4 border-success-green text-green-800 rounded-r-lg p-4 text-sm font-medium flex items-start gap-3">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 flex-shrink-0" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" /></svg>
                <span><?= h($msg) ?></span>
            </div>
            <?php endif; ?>
            <?php if (isset($err) && $err): ?>
            <div class="bg-red-100 border-l-4 border-danger-red text-red-800 rounded-r-lg p-4 text-sm flex items-start gap-3">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 flex-shrink-0" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M8.257 3.099c.636-1.21 2.242-1.21 2.878 0l5.394 10.273c.636 1.21-.213 2.628-1.439 2.628H4.298c-1.226 0-2.075-1.418-1.439-2.628L8.257 3.099zM10 13a1 1 0 110-2 1 1 0 010 2zm-1-4a1 1 0 011-1h.01a1 1 0 110 2H10a1 1 0 01-1-1z" clip-rule="evenodd" /></svg>
                <div><?php foreach($err as $e) echo "<div>".h($e)."</div>"; ?></div>
            </div>
            <?php endif; ?>
        </div>

        <?php
            $v = $vehicle ?? [
                'title'=>'','brand'=>'','model'=>'','version'=>'','year'=>'','mileage'=>'',
                'price'=>'','body_type'=>'','color'=>'','location'=>'','is_published'=>1,'description'=>''
            ];
        ?>
        <section class="bg-white rounded-xl shadow-sm border border-border-light p-6 sm:p-8">
            <form method="post" class="space-y-8" action="<?= h($_SERVER['REQUEST_URI'] ?? '') ?>" data-once>
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="do" value="save_vehicle">
                <?php if (($id ?? 0) > 0): ?>
                    <input type="hidden" name="id" value="<?= (int)$id ?>">
                <?php endif; ?>

                <details open class="group">
                    <summary class="text-xl font-bold cursor-pointer list-none flex items-center justify-between">
                        <span class="flex items-center gap-3">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-accent-blue" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                            Información Principal
                        </span>
                        <div class="transition-transform duration-300 group-open:rotate-180">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                        </div>
                    </summary>
                    <div class="mt-6 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-5 border-t border-border-light pt-6">
                        <div class="md:col-span-2 lg:col-span-4">
                            <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Título del anuncio *</label>
                            <input name="title" required class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" value="<?= h($v['title']) ?>" placeholder="Ej: Chevrolet Tahoe LT 2017 4x4" autocomplete="off">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Marca</label>
                            <input name="brand" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" value="<?= h($v['brand']) ?>">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Modelo</label>
                            <input name="model" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" value="<?= h($v['model']) ?>">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Versión</label>
                            <input name="version" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" value="<?= h($v['version']) ?>">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Año *</label>
                            <input type="number" name="year" min="1950" max="<?= (int)date('Y')+1 ?>" required class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" value="<?= h($v['year']) ?>">
                        </div>
                    </div>
                </details>

                <details open class="group pt-6 border-t border-border-light">
                    <summary class="text-xl font-bold cursor-pointer list-none flex items-center justify-between">
                        <span class="flex items-center gap-3">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-accent-blue" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v.01" /></svg>
                            Detalles y Especificaciones
                        </span>
                        <div class="transition-transform duration-300 group-open:rotate-180">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                        </div>
                    </summary>
                    <div class="mt-6 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-5 border-t border-border-light pt-6">
                        <div>
                            <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Precio (MXN) *</label>
                            <input type="text" inputmode="decimal" name="price" required class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" value="<?= h($v['price']) ?>" placeholder="195,500" autocomplete="off">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Kilometraje</label>
                            <input type="number" name="mileage" min="0" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" value="<?= h($v['mileage']) ?>">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Tipo de carrocería</label>
                            <select name="body_type" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition">
                                <option value="">— No especificado —</option>
                                <?php foreach($bodyTypes as $k=>$label): ?>
                                    <option value="<?= h($k) ?>" <?= (($v['body_type'] ?? '') === $k ? 'selected' : '') ?>><?= h($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Color</label>
                            <input name="color" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" value="<?= h($v['color']) ?>">
                        </div>
                    </div>
                </details>

                <details open class="group pt-6 border-t border-border-light">
                    <summary class="text-xl font-bold cursor-pointer list-none flex items-center justify-between">
                        <span class="flex items-center gap-3">
                           <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-accent-blue" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h7" /></svg>
                           Descripción y Publicación
                        </span>
                         <div class="transition-transform duration-300 group-open:rotate-180">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                        </div>
                    </summary>
                    <div class="mt-6 grid grid-cols-1 md:grid-cols-2 gap-5 border-t border-border-light pt-6">
                        <div class="md:col-span-2">
                            <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Descripción</label>
                            <textarea name="description" rows="8" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Especificaciones, mantenimiento, historial..."><?= h($v['description']) ?></textarea>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Ubicación / Sucursal</label>
                            <input name="location" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" value="<?= h($v['location']) ?>" placeholder="CDMX, GDL, MTY...">
                        </div>
                        <div class="flex items-center self-end pb-2">
                            <div class="flex items-center gap-2">
                                <input type="checkbox" id="pub" name="is_published" value="1" <?= !empty($v['is_published'])?'checked':'' ?> class="h-4 w-4 rounded border-gray-300 text-accent-blue focus:ring-accent-blue">
                                <label for="pub" class="text-sm font-semibold text-primary-text">Publicado y visible en el sitio</label>
                            </div>
                        </div>
                    </div>
                </details>
                
                <div class="lg:col-span-2 flex flex-wrap items-center gap-3 pt-6 border-t border-border-light">
                    <button type="submit" class="px-6 py-3 rounded-lg bg-accent-blue text-white font-bold hover:bg-opacity-90 transition-all shadow-sm">Guardar Cambios</button>
                    <a href="/admin/vehicles.php" class="px-6 py-3 rounded-lg bg-background-light border border-border-light text-primary-text font-bold hover:bg-border-light transition-colors">Volver sin guardar</a>
                    <?php if (($id ?? 0) > 0): ?>
                        <div class="flex flex-wrap gap-3 ml-auto">
                            <form method="post" action="<?= h($_SERVER['REQUEST_URI'] ?? '') ?>" onsubmit="return confirm('¿Cambiar estado de publicación?')" data-once>
                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                <input type="hidden" name="do" value="toggle_publish">
                                <input type="hidden" name="id" value="<?= (int)$id ?>">
                                <button class="px-4 py-2 rounded-lg text-sm font-semibold transition-colors <?= !empty($v['is_published']) ? 'bg-warning-yellow/20 text-yellow-800 hover:bg-warning-yellow/30' : 'bg-success-green/20 text-green-800 hover:bg-success-green/30' ?>">
                                    <?= !empty($v['is_published']) ? 'Despublicar' : 'Publicar' ?>
                                </button>
                            </form>
                            <form method="post" action="<?= h($_SERVER['REQUEST_URI'] ?? '') ?>" onsubmit="return confirm('¿Eliminar este vehículo y sus fotos? Esta acción no se puede deshacer.')" data-once>
                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                <input type="hidden" name="do" value="delete_vehicle">
                                <input type="hidden" name="id" value="<?= (int)$id ?>">
                                <button class="px-4 py-2 rounded-lg bg-danger-red/10 text-danger-red font-semibold hover:bg-danger-red hover:text-white transition-colors text-sm">Eliminar</button>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>
            </form>
        </section>

        <?php if (($id ?? 0) > 0): ?>
        <section class="mt-8 bg-white rounded-xl shadow-sm border border-border-light p-6 sm:p-8">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-b border-border-light pb-6 mb-6">
                <h2 class="text-2xl font-bold">Gestión de Fotografías</h2>
            </div>
            <form method="post" action="<?= h($_SERVER['REQUEST_URI'] ?? '') ?>" enctype="multipart/form-data" class="bg-background-light border-2 border-dashed border-border-light rounded-xl p-6 text-center hover:border-accent-blue transition-colors" data-once>
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="do" value="upload_images">
                <input type="hidden" name="id" value="<?= (int)$id ?>">
                <label for="photo-upload" class="cursor-pointer block">
                    <svg xmlns="http://www.w3.org/2000/svg" class="mx-auto h-12 w-12 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" /></svg>
                    <p class="mt-2 text-sm font-semibold text-accent-blue">Haz clic para seleccionar archivos</p>
                    <p class="text-xs text-secondary-text mt-1">Puedes seleccionar varias imágenes a la vez.</p>
                </label>
                <input type="file" id="photo-upload" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple class="sr-only">
                <div class="text-xs text-secondary-text mt-4">Formatos: JPG/PNG/WEBP · Máx 8MB por archivo.</div>
                <button type="submit" class="mt-4 px-5 py-2 rounded-lg bg-accent-blue text-white font-bold hover:bg-opacity-90 transition-all text-sm shadow-sm">Subir Fotos</button>
            </form>

            <?php $imgs = fetch_images($pdo, (int)$id); ?>
            <div class="mt-8 grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-4">
                <?php if (empty($imgs)): ?>
                    <div class="col-span-full text-sm text-secondary-text text-center py-8">Aún no hay fotos.</div>
                <?php endif; ?>
                <?php foreach ($imgs as $im):
                    $isCover = (int)($im['sort_order'] ?? 1) === 0 || (int)($im['sort_order'] ?? 1) === 1;
                    $imgPath = bust_cache($im['path'] ?? $DEFAULT_IMG);
                ?>
                <div class="relative group border-2 rounded-xl overflow-hidden <?= $isCover ? 'border-accent-blue' : 'border-border-light' ?>">
                    <div class="absolute top-1.5 left-1.5 z-10">
                        <?php if($isCover): ?>
                            <span class="px-2 py-0.5 bg-accent-blue text-white text-[10px] font-bold rounded-full uppercase">Portada</span>
                        <?php endif; ?>
                    </div>
                    <img
                        src="<?= h($imgPath) ?>"
                        class="w-full aspect-[4/3] object-cover"
                        alt="Foto del vehículo"
                        loading="lazy" decoding="async"
                        onerror="this.onerror=null;this.src='<?= h(bust_cache($DEFAULT_IMG)) ?>';">
                    <div class="absolute inset-0 bg-black/70 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center p-2">
                        <div class="flex flex-wrap items-center justify-center gap-1.5">
                            <form method="post" action="<?= h($_SERVER['REQUEST_URI'] ?? '') ?>" data-once>
                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>"><input type="hidden" name="do" value="img_move"><input type="hidden" name="id" value="<?= (int)$id ?>"><input type="hidden" name="img_id" value="<?= (int)$im['id'] ?>"><input type="hidden" name="dir" value="up">
                                <button title="Mover hacia arriba" class="h-8 w-8 flex items-center justify-center bg-white/20 rounded-full hover:bg-white/30 text-white transition-colors">↑</button>
                            </form>
                            <form method="post" action="<?= h($_SERVER['REQUEST_URI'] ?? '') ?>" data-once>
                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>"><input type="hidden" name="do" value="img_move"><input type="hidden" name="id" value="<?= (int)$id ?>"><input type="hidden" name="img_id" value="<?= (int)$im['id'] ?>"><input type="hidden" name="dir" value="down">
                                <button title="Mover hacia abajo" class="h-8 w-8 flex items-center justify-center bg-white/20 rounded-full hover:bg-white/30 text-white transition-colors">↓</button>
                            </form>
                            <form method="post" action="<?= h($_SERVER['REQUEST_URI'] ?? '') ?>" onsubmit="return confirm('¿Usar como portada?')" data-once>
                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>"><input type="hidden" name="do" value="set_cover"><input type="hidden" name="id" value="<?= (int)$id ?>"><input type="hidden" name="img_id" value="<?= (int)$im['id'] ?>">
                                <button title="Establecer como portada" class="h-8 w-8 flex items-center justify-center bg-white/20 rounded-full hover:bg-white/30 text-white transition-colors">★</button>
                            </form>
                            <form method="post" action="<?= h($_SERVER['REQUEST_URI'] ?? '') ?>" onsubmit="return confirm('¿Eliminar esta imagen?')" data-once>
                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>"><input type="hidden" name="do" value="delete_image"><input type="hidden" name="id" value="<?= (int)$id ?>"><input type="hidden" name="img_id" value="<?= (int)$im['id'] ?>">
                                <button title="Eliminar imagen" class="h-8 w-8 flex items-center justify-center bg-danger-red/80 rounded-full hover:bg-danger-red text-white transition-colors">🗑</button>
                            </form>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>
    </main>

    <script>
    // Anti-doble envío para todos los forms [data-once]
    (function(){
        const forms = document.querySelectorAll('form[data-once]');
        forms.forEach(f => {
            f.addEventListener('submit', function(e){
                if (this.dataset.submitted === '1') { e.preventDefault(); return false; }
                this.dataset.submitted = '1';
                const btn = this.querySelector('button[type="submit"], button:not([type])');
                if (btn) { btn.disabled = true; btn.classList.add('opacity-60','cursor-not-allowed'); }
            });
        });
    })();
    </script>
</body>
</html>