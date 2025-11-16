<?php
// Start: Admin Dashboard
// 🔒 Solo owner/admin
$REQUIRED_ROLES = ['owner','admin'];
require_once __DIR__ . "/../php/session_check.php";

require_once __DIR__ . "/../php/helpers.php"; // trae db(), csrf_*, get_setting, rr_pick_employee, etc.

// --- Acciones POST (toggle rotación, advance y reset) con CSRF
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $token = $_POST['csrf_token'] ?? '';
  if (!csrf_check($token)) {
    $msg = "CSRF inválido. Recarga la página.";
  } else {
    $do = $_POST['do'] ?? '';
    try {
      if ($do === 'toggle_rotation') {
        $enabled = (int)($_POST['enabled'] ?? 0);
        set_setting('whatsapp_rotation_enabled', (string)$enabled);
        $msg = $enabled ? "Rotación activada." : "Rotación desactivada.";
      } elseif ($do === 'advance_sales') {
        // Avanza cursor realmente
        rr_pick_employee('sales');
        $msg = "Rotación (ventas): avanzado 1 paso.";
      } elseif ($do === 'advance_valuator') {
        rr_pick_employee('valuator');
        $msg = "Rotación (valuadores): avanzado 1 paso.";
      } elseif ($do === 'reset_sales') {
        $st = db()->prepare("
          INSERT INTO rotation_cursors (list_key, cursor_pos) VALUES ('sales',0)
          ON DUPLICATE KEY UPDATE cursor_pos=0
        ");
        $st->execute();
        $msg = "Cursor de ventas reiniciado.";
      } elseif ($do === 'reset_valuator') {
        $st = db()->prepare("
          INSERT INTO rotation_cursors (list_key, cursor_pos) VALUES ('valuator',0)
          ON DUPLICATE KEY UPDATE cursor_pos=0
        ");
        $st->execute();
        $msg = "Cursor de valuadores reiniciado.";
      } elseif ($do === 'save_default_phone') {
        $phone = only_digits($_POST['phone'] ?? '');
        if ($phone === '') throw new Exception("Teléfono inválido.");
        set_setting('whatsapp_default', $phone);
        $msg = "Teléfono por defecto actualizado.";
      }
    } catch (Throwable $e) {
      $msg = "Error: " . $e->getMessage();
    }
  }
}

// --- KPIs
$pdo = db();

// total autos publicados
$vehicles_published = (int)$pdo->query("SELECT COUNT(*) FROM vehicles WHERE is_published=1")->fetchColumn();

// vistas últimos 7 días
$views_7d = (int)$pdo->query("
  SELECT COUNT(*) FROM vehicle_views
  WHERE view_date >= CURDATE() - INTERVAL 7 DAY
")->fetchColumn();

// leads hoy
$leads_today = (int)$pdo->query("
  SELECT COUNT(*) FROM leads
  WHERE DATE(created_at) = CURDATE()
")->fetchColumn();

// leads 7d (opcional, para mostrar en tabla)
$leads_7d = (int)$pdo->query("
  SELECT COUNT(*) FROM leads
  WHERE created_at >= NOW() - INTERVAL 7 DAY
")->fetchColumn();

// Top 5 más vistos (30 días)
$stTop = $pdo->query("
  SELECT v.id, v.title, v.price,
         (SELECT path FROM vehicle_images WHERE vehicle_id=v.id ORDER BY sort_order ASC, id ASC LIMIT 1) AS image,
         COALESCE((
           SELECT COUNT(*) FROM vehicle_views vw 
           WHERE vw.vehicle_id=v.id AND vw.view_date >= CURDATE() - INTERVAL 30 DAY
         ),0) AS views_30
  FROM vehicles v
  WHERE v.is_published=1
  ORDER BY views_30 DESC, v.created_at DESC
  LIMIT 5
");
$top = $stTop->fetchAll(PDO::FETCH_ASSOC);

// Leads recientes (8)
$stLeads = $pdo->query("
  SELECT l.id, l.source, l.phone_dest, l.customer_name, l.customer_phone, l.created_at,
         l.vehicle_id, (SELECT title FROM vehicles WHERE id=l.vehicle_id) AS vehicle_title
  FROM leads l
  ORDER BY l.id DESC
  LIMIT 8
");
$leads = $stLeads->fetchAll(PDO::FETCH_ASSOC);

// --- Estado rotación
$rotation_enabled = (int)(get_setting('whatsapp_rotation_enabled','0') ?? '0');
$default_phone    = only_digits(get_setting('whatsapp_default','') ?? '');

// Peek del siguiente sin avanzar cursor
function rr_peek_next(string $listKey='sales'): ?array {
  $pdo = db();
  $role = ($listKey === 'valuator') ? 'valuator' : 'sales';
  // empleados activos con peso
  $st = $pdo->prepare("SELECT id, phone, GREATEST(weight,1) AS w FROM employees WHERE role=:r AND active=1 ORDER BY id ASC");
  $st->execute([':r'=>$role]);
  $rows = $st->fetchAll(PDO::FETCH_ASSOC);
  if (!$rows) return null;

  // expandir por peso
  $pool = [];
  foreach ($rows as $r) {
    for ($i=0; $i<(int)$r['w']; $i++) $pool[] = ['id'=>(int)$r['id'], 'phone'=>$r['phone']];
  }
  if (!$pool) return null;

  // cursor actual
  $stc = $pdo->prepare("SELECT cursor_pos FROM rotation_cursors WHERE list_key=:k LIMIT 1");
  $stc->execute([':k'=>$listKey]);
  $pos = (int)($stc->fetchColumn() ?: 0);

  $idx = $pos % count($pool);
  return $pool[$idx];
}

$peek_sales    = rr_peek_next('sales');
$peek_valuator = rr_peek_next('valuator');
$csrf = csrf_token();
// End: Admin Dashboard (PHP)
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Panel | Maxitoys</title>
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
                        'whatsapp-green': '#16A34A'
                    }
                }
            }
        };
    </script>
</head>
<body class="bg-background-light text-primary-text antialiased">
    <?php include __DIR__ . "/../partials/navbar.php"; ?>

    <main class="max-w-7xl mx-auto px-6 lg:px-8 py-12">

        <header class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-border-light pb-6">
            <div>
                <h1 class="text-3xl font-extrabold text-primary-text">Dashboard Principal</h1>
                <p class="text-secondary-text mt-1">Bienvenido. Aquí tienes un resumen de la actividad reciente.</p>
            </div>
            <nav class="flex items-center gap-2 flex-wrap">
                <a href="/admin/vehicles.php"  class="px-4 py-2 rounded-lg text-sm font-semibold bg-accent-blue text-white shadow-sm">Vehículos</a>
                <a href="/admin/employees.php" class="px-4 py-2 rounded-lg text-sm font-semibold text-secondary-text hover:bg-white transition-colors">Empleados</a>
                <a href="/admin/settings.php"  class="px-4 py-2 rounded-lg text-sm font-semibold text-secondary-text hover:bg-white transition-colors">Settings</a>
                <a href="/admin/leads.php"     class="px-4 py-2 rounded-lg text-sm font-semibold text-secondary-text hover:bg-white transition-colors">Leads</a>
            </nav>
        </header>

        <?php if (!empty($msg)): ?>
            <div class="mt-6 bg-green-100 border-l-4 border-green-500 text-green-800 rounded-r-lg p-4 text-sm font-medium flex items-start gap-3">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 flex-shrink-0" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" /></svg>
                <span><?= htmlspecialchars($msg) ?></span>
            </div>
        <?php endif; ?>

        <section class="mt-8 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
            <div class="bg-white rounded-xl p-6 shadow-sm border border-border-light">
                <div class="flex items-start justify-between">
                    <div>
                        <div class="text-sm font-semibold text-secondary-text">Autos publicados</div>
                        <div class="mt-1 text-4xl font-extrabold text-primary-text"><?= number_format($vehicles_published ?? 0) ?></div>
                    </div>
                    <div class="p-3 bg-accent-blue/10 rounded-lg"><svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-accent-blue" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" /></svg></div>
                </div>
            </div>
            <div class="bg-white rounded-xl p-6 shadow-sm border border-border-light">
                 <div class="flex items-start justify-between">
                    <div>
                        <div class="text-sm font-semibold text-secondary-text">Vistas (7 días)</div>
                        <div class="mt-1 text-4xl font-extrabold text-primary-text"><?= number_format($views_7d ?? 0) ?></div>
                    </div>
                    <div class="p-3 bg-blue-400/10 rounded-lg"><svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-blue-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.022 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg></div>
                </div>
            </div>
            <div class="bg-white rounded-xl p-6 shadow-sm border border-border-light">
                <div class="flex items-start justify-between">
                    <div>
                        <div class="text-sm font-semibold text-secondary-text">Leads hoy</div>
                        <div class="mt-1 text-4xl font-extrabold text-primary-text"><?= number_format($leads_today ?? 0) ?></div>
                    </div>
                    <div class="p-3 bg-whatsapp-green/10 rounded-lg"><svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-whatsapp-green" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16 8l2-2m0 0l2 2m-2-2v12a2 2 0 01-2 2H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2z" /></svg></div>
                </div>
            </div>
            <div class="bg-white rounded-xl p-6 shadow-sm border border-border-light">
                <div class="flex items-start justify-between">
                    <div>
                        <div class="text-sm font-semibold text-secondary-text">Leads (7 días)</div>
                        <div class="mt-1 text-4xl font-extrabold text-primary-text"><?= number_format($leads_7d ?? 0) ?></div>
                    </div>
                    <div class="p-3 bg-green-400/10 rounded-lg"><svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-green-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg></div>
                </div>
            </div>
        </section>

        <section class="mt-8 grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="bg-white rounded-xl p-6 lg:col-span-2 shadow-sm border border-border-light">
                <h2 class="text-xl font-bold text-primary-text pb-4 border-b border-border-light flex items-center gap-3">
                    <div class="p-2 bg-whatsapp-green/10 rounded-lg"><svg class="h-5 w-5 text-whatsapp-green" viewBox="0 0 24 24" fill="currentColor"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 4.315 1.731 6.26l-.51 1.845 1.95.509zm2.342-6.233c-.074-.124-.272-.198-.57-.215-.297-.017-.52-.023-.72-.023... (path acortado) ...s-.32.32-.42.52z"/></svg></div>
                    Controles de Rotación WhatsApp
                </h2>
                <div class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="rounded-lg bg-background-light p-4 border border-border-light">
                        <div class="text-sm text-secondary-text font-semibold">Estado de Rotación</div>
                        <div class="mt-1 text-2xl font-bold <?= ($rotation_enabled ?? false) ? 'text-accent-blue' : 'text-secondary-text' ?>"><?= ($rotation_enabled ?? false) ? 'Activa' : 'Desactivada' ?></div>
                        <form method="post" class="mt-3 flex gap-2">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf ?? '') ?>"><input type="hidden" name="do" value="toggle_rotation">
                            <button name="enabled" value="1" class="w-full px-3 py-2 text-sm rounded-lg font-semibold transition-colors <?= ($rotation_enabled ?? false) ? 'bg-gray-200 text-gray-500 cursor-not-allowed' : 'bg-accent-blue text-white hover:bg-opacity-90' ?>" <?= ($rotation_enabled ?? false) ? 'disabled' : '' ?>>Activar</button>
                            <button name="enabled" value="0" class="w-full px-3 py-2 text-sm rounded-lg font-semibold transition-colors <?= !($rotation_enabled ?? false) ? 'bg-gray-200 text-gray-500 cursor-not-allowed' : 'bg-gray-600 text-white hover:bg-gray-700' ?>" <?= !($rotation_enabled ?? false) ? 'disabled' : '' ?>>Desactivar</button>
                        </form>
                    </div>
                    <div class="rounded-lg bg-background-light p-4 border border-border-light">
                        <div class="text-sm text-secondary-text font-semibold">WhatsApp Fijo</div>
                        <form method="post" class="mt-2 flex items-center gap-2">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf ?? '') ?>"><input type="hidden" name="do" value="save_default_phone">
                            <input type="text" name="phone" value="<?= htmlspecialchars($default_phone ?? '') ?>" class="border-border-light rounded-lg px-3 py-2 w-full focus:ring-2 focus:ring-accent-blue focus:border-accent-blue transition" placeholder="52XXXXXXXXXX">
                            <button class="px-4 py-2 rounded-lg bg-accent-blue text-white font-semibold hover:bg-opacity-90 transition-colors text-sm">Guardar</button>
                        </form>
                    </div>
                </div>
                <div class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="rounded-lg bg-background-light p-4 border border-border-light">
                        <div class="flex items-center justify-between">
                            <div>
                                <div class="text-sm text-secondary-text">Siguiente en turno (Ventas)</div>
                                <div class="mt-1 font-semibold text-accent-blue text-lg"><?= isset($peek_sales) && $peek_sales ? ('#'.$peek_sales['id'].' &middot; '.htmlspecialchars($peek_sales['name'])) : '—' ?></div>
                            </div>
                            <form method="post"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf ?? '') ?>"><input type="hidden" name="do" value="advance_sales"><button class="px-3 py-2 rounded-lg bg-accent-blue text-white font-semibold text-sm hover:bg-opacity-90 transition-colors">Avanzar</button></form>
                        </div>
                        <form method="post" class="mt-2"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf ?? '') ?>"><input type="hidden" name="do" value="reset_sales"><button class="text-xs text-secondary-text hover:text-accent-blue hover:underline transition-colors">Reiniciar cursor</button></form>
                    </div>
                    <div class="rounded-lg bg-background-light p-4 border border-border-light">
                        <div class="flex items-center justify-between">
                            <div>
                                <div class="text-sm text-secondary-text">Siguiente en turno (Valuadores)</div>
                                <div class="mt-1 font-semibold text-accent-blue text-lg"><?= isset($peek_valuator) && $peek_valuator ? ('#'.$peek_valuator['id'].' &middot; '.htmlspecialchars($peek_valuator['name'])) : '—' ?></div>
                            </div>
                            <form method="post"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf ?? '') ?>"><input type="hidden" name="do" value="advance_valuator"><button class="px-3 py-2 rounded-lg bg-accent-blue text-white font-semibold text-sm hover:bg-opacity-90 transition-colors">Avanzar</button></form>
                        </div>
                        <form method="post" class="mt-2"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf ?? '') ?>"><input type="hidden" name="do" value="reset_valuator"><button class="text-xs text-secondary-text hover:text-accent-blue hover:underline transition-colors">Reiniciar cursor</button></form>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-xl p-6 shadow-sm border border-border-light">
                <h2 class="text-xl font-bold text-primary-text pb-4 border-b border-border-light">Leads Recientes</h2>
                <div class="mt-4 space-y-3 max-h-[350px] overflow-y-auto pr-2">
                    <?php if (!isset($leads) || !$leads): ?>
                        <div class="text-sm text-secondary-text text-center py-8">No hay leads recientes.</div>
                    <?php else: foreach ($leads as $L): ?>
                        <div class="p-3 rounded-lg border border-border-light hover:bg-background-light transition-colors">
                            <div class="flex justify-between items-center text-sm">
                                <span class="font-semibold px-2 py-0.5 rounded-full text-xs <?= $L['source']==='reserve' ? 'bg-blue-100 text-accent-blue' : 'bg-green-100 text-green-800' ?>"><?= $L['source']==='reserve' ? 'Reserva' : 'Valuación' ?></span>
                                <div class="text-gray-400 text-xs"><?= date('d M, H:i', strtotime($L['created_at'])) ?></div>
                            </div>
                            <?php if ($L['vehicle_id']): ?>
                                <div class="text-sm text-secondary-text mt-2">
                                    Vehículo: <a class="font-medium text-accent-blue hover:underline" href="/vehiculo.php?id=<?= (int)$L['vehicle_id'] ?>" target="_blank"><?= htmlspecialchars($L['vehicle_title'] ?? ('ID '.$L['vehicle_id'])) ?></a>
                                </div>
                            <?php endif; ?>
                            <div class="text-xs text-secondary-text mt-1 border-t border-border-light pt-2">
                                Destino: +<?= htmlspecialchars($L['phone_dest'] ?? '') ?>
                                <?php if (!empty($L['customer_name']) || !empty($L['customer_phone'])): ?>
                                    &middot; Cliente: <?= htmlspecialchars(trim(($L['customer_name']??'').' '.($L['customer_phone']??''))) ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; endif; ?>
                </div>
                <div class="mt-4 pt-4 border-t border-border-light">
                    <a href="/admin/leads.php" class="font-semibold text-sm text-accent-blue hover:underline">Ver todos los leads →</a>
                </div>
            </div>
        </section>

        <section class="mt-8 bg-white rounded-xl p-6 shadow-sm border border-border-light">
            <div class="flex items-center justify-between pb-4 border-b border-border-light">
                <h2 class="text-xl font-bold text-primary-text">Vehículos más populares (últimos 30 días)</h2>
                <a href="/admin/vehicles.php" class="font-semibold text-sm text-accent-blue hover:underline whitespace-nowrap">Gestionar vehículos →</a>
            </div>
            <div class="mt-4 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                <?php if (!isset($top) || !$top): ?>
                    <div class="text-sm text-secondary-text col-span-full py-8 text-center">Aún no hay datos de popularidad.</div>
                <?php else: foreach ($top as $car):
                    $img = $car['image'] ?: '/img/default-car.jpg';
                ?>
                    <article class="flex gap-4 p-4 rounded-xl border border-border-light hover:bg-background-light transition-colors">
                        <img src="<?= htmlspecialchars($img) ?>" class="w-28 h-20 object-cover rounded-lg flex-shrink-0" alt="Cover">
                        <div class="flex-1 flex flex-col">
                            <div class="font-bold text-primary-text line-clamp-2 leading-tight text-sm"><?= htmlspecialchars($car['title']) ?></div>
                            <div class="mt-auto pt-2 flex items-end justify-between">
                                <div>
                                    <div class="text-xs text-secondary-text">Vistas</div>
                                    <div class="font-bold text-accent-blue"><?= (int)$car['views_30'] ?></div>
                                </div>
                                <a href="/admin/vehicles.php?id=<?= (int)$car['id'] ?>" class="text-xs font-semibold text-white bg-accent-blue hover:bg-opacity-90 px-3 py-1 rounded-md transition-all">Editar</a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; endif; ?>
            </div>
        </section>
    </main>
</body>
</html>