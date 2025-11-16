<?php
// Start: Admin Leads (listado + filtros + export CSV)
// 🔒 Solo owner/admin
$REQUIRED_ROLES = ['owner','admin'];
require_once __DIR__ . "/../php/session_check.php";
require_once __DIR__ . "/../php/helpers.php";

$pdo  = db();
$csrf = csrf_token();
$msg  = isset($_GET['msg']) ? sanitize_text($_GET['msg']) : '';

/* -------------------- Filtros -------------------- */
function fstr($v,$max=255){ return mb_substr(trim((string)$v),0,$max); }
function fdate($v){ $v=trim((string)$v); return preg_match('/^\d{4}-\d{2}-\d{2}$/',$v)?$v:''; }

$q         = fstr($_GET['q'] ?? '', 160);          // busca en nombre/teléfono/vehículo
$source    = fstr($_GET['source'] ?? '', 16);      // reserve|appraise|'' (todos)
$vehicleId = (int)($_GET['vehicle_id'] ?? 0);
$employeeId= (int)($_GET['employee_id'] ?? 0);
$dateFrom  = fdate($_GET['date_from'] ?? '');
$dateTo    = fdate($_GET['date_to'] ?? '');
$order     = ($_GET['order'] ?? 'newest') === 'oldest' ? 'oldest' : 'newest';

$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 20;
$offset = ($page-1) * $limit;

// Asegurar rango consistente
if ($dateFrom && $dateTo && $dateFrom > $dateTo) { [$dateFrom,$dateTo] = [$dateTo,$dateFrom]; }

/* -------------------- WHERE dinámico -------------------- */
$where = ["1=1"];
$args  = [];

if ($q !== '') {
  $where[] = "(l.customer_name LIKE :q OR l.customer_phone LIKE :q OR l.phone_dest LIKE :q OR v.title LIKE :q OR l.vehicle_id LIKE :qExact)";
  $args[':q'] = "%{$q}%";
  $args[':qExact'] = $q; // por si es número exacto de vehicle_id
}
if ($source === 'reserve' || $source === 'appraise') {
  $where[] = "l.source = :src";
  $args[':src'] = $source;
}
if ($vehicleId > 0) {
  $where[] = "l.vehicle_id = :vid";
  $args[':vid'] = $vehicleId;
}
if ($employeeId > 0) {
  $where[] = "l.employee_id = :eid";
  $args[':eid'] = $employeeId;
}
if ($dateFrom) {
  $where[] = "DATE(l.created_at) >= :df";
  $args[':df'] = $dateFrom;
}
if ($dateTo) {
  $where[] = "DATE(l.created_at) <= :dt";
  $args[':dt'] = $dateTo;
}
$whereSql = implode(' AND ', $where);

/* -------------------- Export CSV -------------------- */
if (isset($_GET['export']) && $_GET['export']==='csv') {
  $sql = "
    SELECT l.id, l.source, l.vehicle_id, v.title AS vehicle_title,
           l.employee_id, e.name AS employee_name,
           l.phone_dest, l.customer_name, l.customer_phone,
           l.created_at
    FROM leads l
    LEFT JOIN vehicles v  ON v.id = l.vehicle_id
    LEFT JOIN employees e ON e.id = l.employee_id
    WHERE {$whereSql}
    ORDER BY l.id ".($order==='oldest'?'ASC':'DESC');
  $stm = $pdo->prepare($sql);
  $stm->execute($args);

  header('Content-Type: text/csv; charset=UTF-8');
  header('Content-Disposition: attachment; filename="leads_'.date('Ymd_His').'.csv"');
  $out = fopen('php://output','w');
  // BOM UTF-8 para Excel
  fwrite($out, "\xEF\xBB\xBF");
  fputcsv($out, ['ID','Fuente','VehículoID','Vehículo','EmpleadoID','Empleado','TelDestino','ClienteNombre','ClienteTel','Creado']);
  while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
    fputcsv($out, [
      $row['id'],
      $row['source'],
      $row['vehicle_id'],
      $row['vehicle_title'],
      $row['employee_id'],
      $row['employee_name'],
      $row['phone_dest'],
      $row['customer_name'],
      $row['customer_phone'],
      $row['created_at'],
    ]);
  }
  fclose($out);
  exit;
}

/* -------------------- Totales y datos -------------------- */
$total = (int)$pdo->prepare("SELECT COUNT(*) FROM leads l LEFT JOIN vehicles v ON v.id=l.vehicle_id WHERE {$whereSql}")
                  ->execute($args) ?: 0;
$stc   = $pdo->prepare("SELECT COUNT(*) FROM leads l LEFT JOIN vehicles v ON v.id=l.vehicle_id WHERE {$whereSql}");
$stc->execute($args);
$total = (int)$stc->fetchColumn();

// stats por fuente en el mismo rango
$sts = $pdo->prepare("
  SELECT l.source, COUNT(*) cnt
  FROM leads l
  LEFT JOIN vehicles v ON v.id=l.vehicle_id
  WHERE {$whereSql}
  GROUP BY l.source
");
$sts->execute($args);
$bySource = ['reserve'=>0,'appraise'=>0];
foreach ($sts->fetchAll(PDO::FETCH_ASSOC) as $r) { $bySource[$r['source']] = (int)$r['cnt']; }

// empleados (para el filtro)
$emps = $pdo->query("SELECT id, name FROM employees ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

// consulta principal
$listSql = "
  SELECT l.id, l.source, l.vehicle_id, v.title AS vehicle_title,
         l.employee_id, e.name AS employee_name,
         l.phone_dest, l.customer_name, l.customer_phone,
         l.created_at
  FROM leads l
  LEFT JOIN vehicles v  ON v.id = l.vehicle_id
  LEFT JOIN employees e ON e.id = l.employee_id
  WHERE {$whereSql}
  ORDER BY l.id ".($order==='oldest'?'ASC':'DESC')."
  LIMIT {$limit} OFFSET {$offset}";
$stm = $pdo->prepare($listSql);
$stm->execute($args);
$rows = $stm->fetchAll(PDO::FETCH_ASSOC);

// paginación
$pages = max(1, (int)ceil($total / $limit));
function link_with($overrides) {
  $q = array_merge($_GET, $overrides);
  return '?' . http_build_query($q);
}
// End PHP header
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Prospectos | Admin Maxitoys</title>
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
                        'whatsapp-green': '#16A34A',
                        'danger-red': '#DC2626'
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
                <h1 class="text-3xl font-extrabold text-primary-text">Gestión de Prospectos</h1>
                <p class="text-secondary-text mt-1">Filtra, explora y exporta tus prospectos de reservas y valuaciones.</p>
            </div>
            <nav class="flex items-center gap-2 flex-wrap">
                <a href="/admin/vehicles.php"  class="px-4 py-2 rounded-lg text-sm font-semibold text-secondary-text hover:bg-white transition-colors">Vehículos</a>
                <a href="/admin/employees.php" class="px-4 py-2 rounded-lg text-sm font-semibold text-secondary-text hover:bg-white transition-colors">Empleados</a>
                <a href="/admin/settings.php"  class="px-4 py-2 rounded-lg text-sm font-semibold text-secondary-text hover:bg-white transition-colors">Settings</a>
                <a href="/admin/leads.php"     class="px-4 py-2 rounded-lg text-sm font-semibold bg-accent-blue text-white shadow-sm">Leads</a>
            </nav>
        </header>

        <?php if (isset($msg) && $msg): ?>
            <div class="mt-6 bg-green-100 border-l-4 border-success-green text-green-800 rounded-r-lg p-4 text-sm font-medium flex items-start gap-3">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 flex-shrink-0" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" /></svg>
                <span><?= htmlspecialchars($msg) ?></span>
            </div>
        <?php endif; ?>

        <section class="mt-8 grid grid-cols-1 sm:grid-cols-3 gap-6">
            <div class="bg-white rounded-xl p-6 shadow-sm border border-border-light">
                <div class="flex items-start justify-between">
                    <div>
                        <div class="text-sm font-semibold text-secondary-text">Total en el rango</div>
                        <div class="mt-1 text-4xl font-extrabold text-primary-text"><?= number_format($total ?? 0) ?></div>
                    </div>
                    <div class="p-3 bg-accent-blue/10 rounded-lg"><svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-accent-blue" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z" /></svg></div>
                </div>
            </div>
            <div class="bg-white rounded-xl p-6 shadow-sm border border-border-light">
                <div class="flex items-start justify-between">
                    <div>
                        <div class="text-sm font-semibold text-secondary-text">Reservas</div>
                        <div class="mt-1 text-4xl font-extrabold text-primary-text"><?= number_format($bySource['reserve'] ?? 0) ?></div>
                    </div>
                    <div class="p-3 bg-blue-500/10 rounded-lg"><svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-blue-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg></div>
                </div>
            </div>
            <div class="bg-white rounded-xl p-6 shadow-sm border border-border-light">
                <div class="flex items-start justify-between">
                    <div>
                        <div class="text-sm font-semibold text-secondary-text">Valuaciones</div>
                        <div class="mt-1 text-4xl font-extrabold text-primary-text"><?= number_format($bySource['appraise'] ?? 0) ?></div>
                    </div>
                    <div class="p-3 bg-green-500/10 rounded-lg"><svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-green-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0zM10 7v3m0 0v3m0-3h3m-3 0H7" /></svg></div>
                </div>
            </div>
        </section>

        <section class="mt-8 bg-white rounded-xl shadow-sm border border-border-light p-6">
            <form class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-6 gap-4 items-end">
                <input type="hidden" name="order" value="<?= htmlspecialchars($order ?? '') ?>">
                <div class="lg:col-span-6">
                    <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Buscar</label>
                    <input name="q" value="<?= htmlspecialchars($q ?? '') ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Buscar por cliente, teléfono, vehículo, ID...">
                </div>
                <div>
                    <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Fuente</label>
                    <select name="source" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition">
                        <option value="">Todas</option>
                        <option value="reserve"  <?= ($source ?? '') === 'reserve' ? 'selected' : '' ?>>Reservas</option>
                        <option value="appraise" <?= ($source ?? '') === 'appraise' ? 'selected' : '' ?>>Valuaciones</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Vehículo ID</label>
                    <input type="number" name="vehicle_id" value="<?= $vehicleId ?: '' ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="ID...">
                </div>
                <div class="lg:col-span-2">
                    <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Empleado</label>
                    <select name="employee_id" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition">
                        <option value="0">Todos</option>
                        <?php if(isset($emps)) foreach ($emps as $e): ?>
                        <option value="<?= (int)$e['id'] ?>" <?= ($employeeId ?? 0) === (int)$e['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($e['name']) ?> (#<?= (int)$e['id'] ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                 <div class="lg:col-span-2 grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Desde</label>
                        <input type="date" name="date_from" value="<?= htmlspecialchars($dateFrom ?? '') ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Hasta</label>
                        <input type="date" name="date_to"   value="<?= htmlspecialchars($dateTo ?? '')   ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition">
                    </div>
                </div>
                <div class="lg:col-span-6 flex flex-wrap items-center justify-between gap-4 pt-4 border-t border-border-light">
                    <div class="flex flex-wrap gap-2">
                        <button class="px-4 py-2 rounded-lg bg-accent-blue text-white font-semibold hover:bg-opacity-90 transition-colors text-sm">Aplicar Filtros</button>
                        <a href="/admin/leads.php" class="px-4 py-2 rounded-lg bg-background-light border border-border-light text-primary-text font-semibold hover:bg-border-light transition-colors text-sm">Limpiar</a>
                        <a href="<?= link_with(['export'=>'csv','page'=>1]) ?>" class="px-4 py-2 rounded-lg bg-primary-text text-white font-semibold hover:bg-opacity-90 transition-colors text-sm inline-flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M3 17a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1zm3.293-7.707a1 1 0 011.414 0L9 10.586V3a1 1 0 112 0v7.586l1.293-1.293a1 1 0 111.414 1.414l-3 3a1 1 0 01-1.414 0l-3-3a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                            Exportar CSV
                        </a>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="text-sm text-secondary-text font-semibold">Ordenar por:</span>
                        <a href="<?= link_with(['order'=>'newest','page'=>1]) ?>" class="px-3 py-1.5 text-xs rounded-lg font-semibold <?= ($order ?? '') ==='newest'?'bg-accent-blue text-white':'bg-background-light text-primary-text hover:bg-border-light' ?>">Más nuevos</a>
                        <a href="<?= link_with(['order'=>'oldest','page'=>1]) ?>" class="px-3 py-1.5 text-xs rounded-lg font-semibold <?= ($order ?? '') ==='oldest'?'bg-accent-blue text-white':'bg-background-light text-primary-text hover:bg-border-light' ?>">Más antiguos</a>
                    </div>
                </div>
            </form>
        </section>

        <section class="mt-8 bg-white rounded-xl shadow-sm border border-border-light overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-background-light">
                        <tr class="text-left text-secondary-text">
                            <th class="p-4 font-semibold uppercase tracking-wider">ID</th>
                            <th class="p-4 font-semibold uppercase tracking-wider">Fecha</th>
                            <th class="p-4 font-semibold uppercase tracking-wider">Fuente</th>
                            <th class="p-4 font-semibold uppercase tracking-wider">Vehículo</th>
                            <th class="p-4 font-semibold uppercase tracking-wider">Empleado Asignado</th>
                            <th class="p-4 font-semibold uppercase tracking-wider">Destino</th>
                            <th class="p-4 font-semibold uppercase tracking-wider">Cliente</th>
                            <th class="p-4 font-semibold uppercase tracking-wider">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border-light">
                        <?php if (!isset($rows) || !$rows): ?>
                            <tr><td colspan="8" class="p-6 text-center text-secondary-text">No se encontraron prospectos con los filtros actuales.</td></tr>
                        <?php else: foreach ($rows as $r): ?>
                            <tr class="hover:bg-background-light transition-colors">
                                <td class="p-4 font-mono text-secondary-text">#<?= (int)$r['id'] ?></td>
                                <td class="p-4 whitespace-nowrap text-primary-text"><?= date('d/m/Y H:i', strtotime($r['created_at'])) ?></td>
                                <td class="p-4">
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold leading-none <?= $r['source']==='reserve' ? 'bg-blue-100 text-accent-blue' : 'bg-green-100 text-green-800' ?>">
                                        <?= $r['source']==='reserve' ? 'Reserva' : 'Valuación' ?>
                                    </span>
                                </td>
                                <td class="p-4">
                                    <?php if ($r['vehicle_id']): ?>
                                        <div>
                                            <a href="/vehiculo.php?id=<?= (int)$r['vehicle_id'] ?>" target="_blank" class="font-semibold text-accent-blue hover:underline">
                                                <?= htmlspecialchars($r['vehicle_title'] ?? ('ID '.$r['vehicle_id'])) ?>
                                            </a>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-secondary-text">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="p-4 text-primary-text">
                                    <?php if ($r['employee_id']): ?>
                                        <?= htmlspecialchars($r['employee_name'] ?? ('#'.$r['employee_id'])) ?>
                                    <?php else: ?>
                                        <span class="text-secondary-text">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="p-4 font-medium text-primary-text">+<?= htmlspecialchars($r['phone_dest'] ?? '') ?></td>
                                <td class="p-4 text-primary-text">
                                    <?= htmlspecialchars($r['customer_name'] ?? '') ?>
                                    <?php if (!empty($r['customer_phone'])): ?>
                                    <div class="text-xs text-secondary-text">+<?= htmlspecialchars($r['customer_phone']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="p-4">
                                    <div class="flex flex-wrap gap-2">
                                        <?php
                                            $wa = $r['phone_dest'] ? "https://wa.me/".preg_replace('/[^0-9]/','',$r['phone_dest']) : "#";
                                        ?>
                                        <a href="<?= htmlspecialchars($wa) ?>" target="_blank" class="px-3 py-1.5 rounded-md bg-whatsapp-green text-white hover:bg-opacity-90 text-xs font-bold inline-flex items-center gap-1.5">
                                            <svg class="h-4 w-4 text-white" viewBox="0 0 24 24" aria-hidden="true">
                                            <path fill="currentColor" d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/>
                                            </svg>
                                            WhatsApp
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if (($pages ?? 1) > 1): ?>
                <div class="mt-6 flex flex-wrap items-center justify-center gap-2 p-4 border-t border-border-light">
                    <?php for ($p=1; $p<=$pages; $p++): ?>
                        <a href="<?= link_with(['page'=>$p]) ?>" class="px-4 py-2 text-sm rounded-lg font-semibold border <?= (int)$p === (int)$page ? 'bg-accent-blue text-white border-accent-blue' : 'bg-white hover:bg-background-light border-border-light' ?>">
                            <?= $p ?>
                        </a>
                    <?php endfor; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>