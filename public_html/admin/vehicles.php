<?php
// admin/vehicles.php
// Listado del inventario con búsqueda, paginación y acciones rápidas.

declare(strict_types=1);

$REQUIRED_ROLES = ['owner','admin'];
require_once __DIR__ . "/../php/session_check.php";
require_once __DIR__ . "/../php/helpers.php";
$pdo = db();
$csrf = csrf_token();
$msg = $_GET['msg'] ?? '';

function h($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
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
function cover_for(PDO $pdo, int $vid, string $fallback='/img/default-car.jpg'): string {
  // Portada = sort_order = 0; si no hay, mínima sort_order
  $st = $pdo->prepare("SELECT path FROM vehicle_images WHERE vehicle_id=? ORDER BY sort_order ASC, id ASC LIMIT 1");
  $st->execute([$vid]);
  $p = $st->fetchColumn();
  return $p ? bust_cache($p) : $fallback;
}

// ---------- POST acciones rápidas ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_check($_POST['csrf_token'] ?? '')) {
    header("Location: /admin/vehicles.php?msg=" . urlencode('CSRF inválido')); exit;
  }
  $do = $_POST['do'] ?? '';
  $id = (int)($_POST['id'] ?? 0);
  if ($id <= 0) { header("Location: /admin/vehicles.php?msg=" . urlencode('ID inválido')); exit; }

  if ($do === 'toggle_publish') {
    $pdo->prepare("UPDATE vehicles SET is_published=1-is_published WHERE id=?")->execute([$id]);
    header("Location: /admin/vehicles.php?msg=" . urlencode('Estado actualizado')); exit;
  } elseif ($do === 'delete_vehicle') {
    // Borrado completo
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
}

// ---------- Filtros / Paginación ----------
$q = trim((string)($_GET['q'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$per  = 12;
$off  = ($page-1)*$per;

$where = "1=1";
$params = [];
if ($q !== '') {
  $where .= " AND (title LIKE :q OR brand LIKE :q OR model LIKE :q OR version LIKE :q OR location LIKE :q)";
  $params[':q'] = "%{$q}%";
}

$total = (int)$pdo->prepare("SELECT COUNT(*) FROM vehicles WHERE {$where}")->execute($params) ?: 0;
$stc = $pdo->prepare("SELECT COUNT(*) FROM vehicles WHERE {$where}");
$stc->execute($params);
$total = (int)$stc->fetchColumn();

$sql = "SELECT id,title,brand,model,year,price,is_published FROM vehicles WHERE {$where} ORDER BY id DESC LIMIT :per OFFSET :off";
$st = $pdo->prepare($sql);
foreach ($params as $k=>$v) $st->bindValue($k,$v,PDO::PARAM_STR);
$st->bindValue(':per',$per,PDO::PARAM_INT);
$st->bindValue(':off',$off,PDO::PARAM_INT);
$st->execute();
$rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

$pages = max(1, (int)ceil($total/$per));
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <title>Inventario | Admin Maxitoys</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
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

  <main class="max-w-7xl mx-auto px-6 lg:px-8 py-10">
    <header class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
      <div>
        <h1 class="text-3xl font-extrabold">Inventario de Vehículos</h1>
        <p class="text-sm text-secondary-text">Administra tu inventario: datos, precios, portada y publicación.</p>
      </div>
      <a href="/admin/vehicle_edit.php" class="px-4 py-2 rounded-lg bg-accent-blue text-white font-semibold hover:bg-opacity-90">+ Nuevo vehículo</a>
    </header>

    <?php if ($msg): ?>
      <div class="mb-4 bg-green-100 border-l-4 border-success-green text-green-800 rounded-r-lg p-3 text-sm"><?= h($msg) ?></div>
    <?php endif; ?>

    <form class="mb-6 bg-white rounded-xl border border-border-light p-4 flex flex-wrap gap-3 items-center" method="get">
      <input type="text" name="q" value="<?= h($q) ?>" placeholder="Buscar por título, marca, modelo, versión o ubicación" class="flex-1 min-w-[240px] border border-border-light rounded-lg px-3 py-2 bg-background-light">
      <button class="px-4 py-2 rounded-lg bg-accent-blue text-white font-semibold hover:bg-opacity-90">Buscar</button>
      <?php if ($q !== ''): ?><a href="/admin/vehicles.php" class="px-4 py-2 rounded-lg bg-white border border-border-light hover:bg-background-light">Limpiar</a><?php endif; ?>
    </form>

    <?php if (!$rows): ?>
      <div class="bg-white rounded-xl border border-border-light p-8 text-center text-secondary-text">No hay vehículos.</div>
    <?php else: ?>
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5">
        <?php foreach ($rows as $r):
          $cover = cover_for($pdo, (int)$r['id']);
          $price = number_format((float)$r['price'], 0, '.', ',');
        ?>
        <div class="bg-white rounded-xl border border-border-light overflow-hidden shadow-sm flex flex-col">
          <a href="/admin/vehicle_edit.php?id=<?= (int)$r['id'] ?>" class="block relative">
            <img src="<?= h($cover) ?>" class="w-full aspect-[4/3] object-cover" alt="Portada">
            <?php if (empty($r['is_published'])): ?>
              <span class="absolute top-2 left-2 bg-warning-yellow/90 text-white text-xs font-bold px-2 py-0.5 rounded">Borrador</span>
            <?php else: ?>
              <span class="absolute top-2 left-2 bg-success-green/90 text-white text-xs font-bold px-2 py-0.5 rounded">Publicado</span>
            <?php endif; ?>
          </a>
          <div class="p-4 flex-1 flex flex-col">
            <div class="font-bold line-clamp-1"><?= h($r['title'] ?: ($r['brand'].' '.$r['model'].' '.$r['year'])) ?></div>
            <div class="text-secondary-text text-sm mt-1">Año <?= (int)$r['year'] ?> • $<?= $price ?></div>
            <div class="mt-4 flex items-center gap-2 flex-wrap">
              <a href="/vehiculo.php?id=<?= (int)$r['id'] ?>" target="_blank" class="text-sm px-3 py-1.5 rounded border border-border-light hover:bg-background-light">Ver en sitio</a>
              <a href="/admin/vehicle_edit.php?id=<?= (int)$r['id'] ?>" class="text-sm px-3 py-1.5 rounded bg-accent-blue text-white hover:bg-opacity-90">Editar</a>
              <form method="post" action="/admin/vehicles.php" class="inline" data-once>
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="do" value="toggle_publish">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button class="text-sm px-3 py-1.5 rounded <?= !empty($r['is_published']) ? 'bg-warning-yellow/20 text-yellow-800 hover:bg-warning-yellow/30' : 'bg-success-green/20 text-green-800 hover:bg-success-green/30' ?>">
                  <?= !empty($r['is_published']) ? 'Despublicar' : 'Publicar' ?>
                </button>
              </form>
              <form method="post" action="/admin/vehicles.php" class="inline ml-auto" onsubmit="return confirm('¿Eliminar este vehículo y sus fotos?')" data-once>
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="do" value="delete_vehicle">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button class="text-sm px-3 py-1.5 rounded bg-danger-red/10 text-danger-red hover:bg-danger-red hover:text-white">Eliminar</button>
              </form>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>

      <!-- Paginación -->
      <div class="mt-8 flex items-center justify-center gap-2">
        <?php for($p=1;$p<=$pages;$p++): $active = $p===$page; $url = '/admin/vehicles.php?page='.$p.($q!==''?'&q='.urlencode($q):''); ?>
          <a href="<?= h($url) ?>" class="px-3 py-1.5 rounded border <?= $active?'bg-accent-blue text-white border-accent-blue':'border-border-light hover:bg-background-light' ?>"><?= $p ?></a>
        <?php endfor; ?>
      </div>
    <?php endif; ?>
  </main>

  <script>
    // Anti-doble envío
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
