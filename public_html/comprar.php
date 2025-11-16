<?php
// Start: Controller Comprar (arriba del HTML)
declare(strict_types=1);

require_once __DIR__ . "/php/conexion.php";
if (is_file(__DIR__ . "/php/helpers.php")) {
  require_once __DIR__ . "/php/helpers.php";
}

// Asegura $pdo si conexion.php no lo define
if (!isset($pdo) || !($pdo instanceof PDO)) { $pdo = db(); }

/* ================= Helpers mínimos ================= */
if (!function_exists('h')) {
  function h($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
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
  // Usa api.whatsapp.com, normalizando el número a solo dígitos
  function wa_link(string $msg, string $phone): string {
    $msgEnc = urlencode($msg);
    $phone  = preg_replace('/\D+/', '', $phone);
    if ($phone !== '') {
      return "https://api.whatsapp.com/send/?phone={$phone}&text={$msgEnc}&type=phone_number&app_absent=0";
    }
    return "https://api.whatsapp.com/send/?text={$msgEnc}&type=phone_number&app_absent=0";
  }
}

/* ================ Parámetros (GET) saneados ================ */
// uso filter_input / coalesce para evitar notices
$page        = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
$page        = ($page === false || $page === null) ? 1 : max(1, (int)$page);
$perPage     = 12;

// Order: leer de forma segura y normalizar
$allowedOrder = ['recent','price_asc','price_desc','popular','oldest'];
// Leer crudo y luego sanitizar manualmente (evita FILTER_SANITIZE_STRING deprecado)
$orderRaw = (string) (filter_input(INPUT_GET, 'order', FILTER_UNSAFE_RAW) ?? 'recent');
$orderRaw = trim($orderRaw);
// permitir sólo letras, números, guion bajo y guion medio (defensa extra)
$orderRaw = preg_replace('/[^a-z0-9_\-]/i', '', $orderRaw);
$order = in_array($orderRaw, $allowedOrder, true) ? $orderRaw : 'recent';

// otros filtros: leer crudo y sanear según necesidad
$q_raw = (string)(filter_input(INPUT_GET, 'q', FILTER_UNSAFE_RAW) ?? '');
$q = trim(strip_tags($q_raw)); // permitimos texto pero quitamos tags

$type_raw = (string)(filter_input(INPUT_GET, 'type', FILTER_UNSAFE_RAW) ?? '');
$type = trim($type_raw);
$type = preg_replace('/[^a-z0-9_\-]/i', '', $type); // whitelist chars

$price_min_raw   = (string)(filter_input(INPUT_GET, 'price_min', FILTER_UNSAFE_RAW) ?? '');
$price_max_raw   = (string)(filter_input(INPUT_GET, 'price_max', FILTER_UNSAFE_RAW) ?? '');
$mileage_max_raw = (string)(filter_input(INPUT_GET, 'mileage_max', FILTER_UNSAFE_RAW) ?? '');
$year_from_raw   = (string)(filter_input(INPUT_GET, 'year_from', FILTER_UNSAFE_RAW) ?? '');
$year_to_raw     = (string)(filter_input(INPUT_GET, 'year_to', FILTER_UNSAFE_RAW) ?? '');
$location_raw    = (string)(filter_input(INPUT_GET, 'location', FILTER_UNSAFE_RAW) ?? '');

$price_min   = trim($price_min_raw);
$price_max   = trim($price_max_raw);
$mileage_max = trim($mileage_max_raw);
$year_from   = trim($year_from_raw);
$year_to     = trim($year_to_raw);
$location    = trim(strip_tags($location_raw));

// Opcional: lista blanca de tipos de carrocería
$allowedBody = ['sedan','pickup','suv','van_minivan','deportivo','hatchback','coupe','']; 
if (!in_array($type, $allowedBody, true)) { $type = ''; }

/* ============== WHERE dinámico ============== */
$where   = ["v.is_published = 1"];
$params  = [];

if ($q !== '') {
  $where[] = "(v.title LIKE :q OR v.brand LIKE :q OR v.model LIKE :q OR v.version LIKE :q OR v.description LIKE :q)";
  $params[':q'] = "%{$q}%";
}
if ($type !== '') {
  $where[] = "v.body_type = :type";
  $params[':type'] = $type;
}
if ($price_min !== '' && is_numeric($price_min)) {
  $where[] = "v.price >= :pmin";
  $params[':pmin'] = (float)$price_min;
}
if ($price_max !== '' && is_numeric($price_max)) {
  $where[] = "v.price <= :pmax";
  $params[':pmax'] = (float)$price_max;
}
if ($mileage_max !== '' && is_numeric($mileage_max)) {
  $where[] = "v.mileage <= :mmax";
  $params[':mmax'] = (int)$mileage_max;
}
if ($year_from !== '' && is_numeric($year_from)) {
  $where[] = "v.year >= :yfrom";
  $params[':yfrom'] = (int)$year_from;
}
if ($year_to !== '' && is_numeric($year_to)) {
  $where[] = "v.year <= :yto";
  $params[':yto'] = (int)$year_to;
}
if ($location !== '') {
  $where[] = "v.location = :loc";
  $params[':loc'] = $location;
}

$whereSql = implode(" AND ", $where);

/* ============== Ordenamiento ============== */
switch ($order) {
  case 'price_asc':  $orderSql = "v.price ASC"; break;
  case 'price_desc': $orderSql = "v.price DESC"; break;
  case 'popular':
    // vistas últimos 30 días
    $orderSql = "(SELECT COUNT(*) FROM vehicle_views vw 
                  WHERE vw.vehicle_id=v.id AND vw.view_date >= CURDATE() - INTERVAL 30 DAY) DESC, v.created_at DESC";
    break;
  case 'oldest':     $orderSql = "v.created_at ASC"; break;
  default:           $orderSql = "v.created_at DESC";
}

/* ============== Conteo total ============== */
try {
  $countSql = "SELECT COUNT(*) FROM vehicles v WHERE $whereSql";
  $countStmt = $pdo->prepare($countSql);

  // bind de params del WHERE (determinamos tipo)
  foreach ($params as $k => $vParam) {
    if (is_int($vParam)) {
      $countStmt->bindValue($k, $vParam, PDO::PARAM_INT);
    } else {
      $countStmt->bindValue($k, $vParam, PDO::PARAM_STR);
    }
  }

  $countStmt->execute();
  $totalRows  = (int)$countStmt->fetchColumn();
} catch (Throwable $e) {
  error_log("Comprar::count error: " . $e->getMessage());
  $totalRows = 0;
}

$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page       = min($page, $totalPages); // evita página fuera de rango
$offset     = ($page - 1) * $perPage;

/* ============== Fallback de imagen ============== */
$fallbackCover = '/img/default-car.jpg';
if (!is_file(__DIR__ . $fallbackCover)) {
  // Usa SVG inline data-uri si no existe el JPG para evitar imagen rota
  $fallbackCover = 'data:image/svg+xml;utf8,' .
    rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 300"><rect width="100%" height="100%" fill="#f3f4f6"/><text x="50%" y="50%" dominant-baseline="middle" text-anchor="middle" font-family="Arial" font-size="18" fill="#9ca3af">Sin foto</text></svg>');
}

/* ============== Consulta de vehículos ============== */
$vehicles = [];
try {
  $listSql = "
    SELECT v.id, v.title, v.price, v.mileage, v.year, v.location, v.body_type,
           (SELECT path FROM vehicle_images WHERE vehicle_id=v.id ORDER BY sort_order ASC, id ASC LIMIT 1) AS image
    FROM vehicles v
    WHERE $whereSql
    ORDER BY $orderSql
    LIMIT :limit OFFSET :offset
  ";
  $listStmt = $pdo->prepare($listSql);

  // bind de WHERE params
  foreach ($params as $k => $vParam) {
    if (is_int($vParam)) {
      $listStmt->bindValue($k, $vParam, PDO::PARAM_INT);
    } else {
      $listStmt->bindValue($k, $vParam, PDO::PARAM_STR);
    }
  }

  // bind de paginación
  $listStmt->bindValue(':limit',  $perPage, PDO::PARAM_INT);
  $listStmt->bindValue(':offset', $offset,  PDO::PARAM_INT);

  $listStmt->execute();
  $vehicles = $listStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
  error_log("Comprar::list error: " . $e->getMessage());
  $vehicles = [];
}

/* ============== Normalización de imágenes y WA por vehículo ============== */
$host = isset($_SERVER['HTTP_HOST']) ? ( (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https://' : 'http://' ) . $_SERVER['HTTP_HOST'] : '';

foreach ($vehicles as &$v) {
  // Imagen
  $img = (string)($v['image'] ?? '');
  if ($img === '' || $img === '0') {
    $v['image'] = $fallbackCover;
  } elseif (!preg_match('#^https?://#i', $img) && substr($img, 0, 1) !== '/') {
    $v['image'] = '/' . ltrim($img, '/');
  } else {
    $v['image'] = $img;
  }

  // preparar campo adicional para link de whatsapp por vehículo (si lo usas en la vista)
  $title = $v['title'] ?? 'Vehículo';
  $id = (int)($v['id'] ?? 0);
  $msg = "Hola, me interesa el auto {$title} (ID: {$id}) visto en MaxiToys: {$host}/vehiculo.php?id={$id}";
  $v['wa_msg'] = $msg;
}
unset($v); // rompe la referencia

/* ============== WhatsApp desde Settings (sin placeholders) ============== */
// intentamos varias claves posibles para compatibilidad con distintas instalaciones
$wa_candidates = [
  (string)get_setting('whatsapp_default', ''),
  (string)get_setting('social_whatsapp', ''),
  (string)get_setting('whatsapp_phone', ''),
  (string)get_setting('contact_whatsapp', ''),
];

$waPhone = '';
foreach ($wa_candidates as $c) {
  $c = preg_replace('/\D+/', '', (string)$c);
  if ($c !== '') { $waPhone = $c; break; }
}

// En el HTML podrás construir por cada vehículo:
// $waUrl = wa_link($vehicles[$i]['wa_msg'], $waPhone);

// Variables de paginación disponibles para el HTML:
$pagination = [
  'page'       => $page,
  'perPage'    => $perPage,
  'totalRows'  => $totalRows,
  'totalPages' => $totalPages,
  'order'      => $order,
];

// End: Controller Comprar
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Inventario de Autos | Maxitoys Seminuevos</title>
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
                        'border-light': '#E2E8F0'
                    }
                }
            }
        }
    </script>

    <style>
      /* simple 2-line clamp sin plugin */
      .clamp-2 {
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
      }

      /* Drawer animation */
      #drawer-content[data-state="closed"] { transform: translateX(100%); }
      #drawer-content[data-state="opened"] { transform: translateX(0); }

      /* Ajustes para grid en móviles muy pequeños */
      @media (max-width:420px){
        .cars-grid { gap: 0.5rem; }
        .cars-grid article { min-width:0; }
      }

      /* Indica que la tarjeta es clicable */
      .card-link { display: block; text-decoration: none; color: inherit; }
      .card-link:focus { outline: 3px solid rgba(59,130,246,0.35); outline-offset: 2px; }

      /* Mantener espacio consistente entre contenido y botón de contactar */
      .card-contact { padding: 0.75rem; } /* ajusta si quieres más o menos padding */
    </style>
</head>
<body class="bg-background-light text-primary-text antialiased">

    <?php include __DIR__ . "/partials/navbar.php"; ?>

    <section class="bg-white border-b border-border-light">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 sm:py-16 text-center">
            <h1 class="text-3xl sm:text-5xl font-extrabold tracking-tight text-primary-text">Nuestro Inventario</h1>
            <p class="text-base sm:text-lg text-secondary-text mt-4 max-w-2xl mx-auto">Utiliza nuestros filtros para encontrar el vehículo perfecto que se ajuste a tus necesidades.</p>
        </div>
    </section>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-12 grid grid-cols-1 lg:grid-cols-4 gap-6 lg:gap-8">

        <!-- Sidebar filtros (desktop) -->
        <aside class="hidden lg:block bg-white rounded-xl border border-border-light p-6 h-fit sticky top-8 shadow-sm">
            <h3 class="text-lg font-bold text-primary-text border-b border-border-light pb-4 mb-6 flex items-center gap-3">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-accent-blue" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M3 3a1 1 0 011-1h12a1 1 0 011 1v3a1 1 0 01-.293.707L12 11.414V15a1 1 0 01-.293.707l-2 2A1 1 0 018 17v-5.586L3.293 6.707A1 1 0 013 6V3z" clip-rule="evenodd" /></svg>
                <span>Filtros de Búsqueda</span>
            </h3>

            <form id="filters-desktop" method="get" class="space-y-6">
                <input type="hidden" name="order" value="<?= htmlspecialchars($order ?? '') ?>">

                <div>
                    <label for="q-desktop" class="block text-sm font-semibold mb-2 text-secondary-text">Buscar por palabra</label>
                    <input id="q-desktop" type="text" name="q" value="<?= htmlspecialchars($q ?? '') ?>" class="w-full border-border-light rounded-lg py-2 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Ej: Jetta, SUV...">
                </div>

                <div>
                    <label for="type-desktop" class="block text-sm font-semibold mb-2 text-secondary-text">Tipo de Vehículo</label>
                    <select id="type-desktop" name="type" class="w-full border-border-light rounded-lg py-2 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition">
                        <option value="">Todos los tipos</option>
                        <?php
                            $types = ['sedan'=>'Sedán','pickup'=>'Pickup','suv'=>'SUV','van_minivan'=>'Van/Minivan','deportivo'=>'Deportivo','hatchback'=>'Hatchback','coupe'=>'Coupé'];
                            foreach($types as $key=>$label){
                                $sel = ($type ?? '') === $key ? 'selected' : '';
                                echo "<option value=\"{$key}\" {$sel}>{$label}</option>";
                            }
                        ?>
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="price_min-desktop" class="block text-sm font-semibold mb-2 text-secondary-text">Precio Mín.</label>
                        <input id="price_min-desktop" type="number" name="price_min" value="<?= htmlspecialchars($price_min ?? '') ?>" class="w-full border-border-light rounded-lg py-2 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" min="0" placeholder="$ Mínimo">
                    </div>
                    <div>
                        <label for="price_max-desktop" class="block text-sm font-semibold mb-2 text-secondary-text">Precio Máx.</label>
                        <input id="price_max-desktop" type="number" name="price_max" value="<?= htmlspecialchars($price_max ?? '') ?>" class="w-full border-border-light rounded-lg py-2 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" min="0" placeholder="$ Máximo">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="year_from-desktop" class="block text-sm font-semibold mb-2 text-secondary-text">Año Desde</label>
                        <input id="year_from-desktop" type="number" name="year_from" value="<?= htmlspecialchars($year_from ?? '') ?>" class="w-full border-border-light rounded-lg py-2 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Desde">
                    </div>
                    <div>
                        <label for="year_to-desktop" class="block text-sm font-semibold mb-2 text-secondary-text">Año Hasta</label>
                        <input id="year_to-desktop" type="number" name="year_to" value="<?= htmlspecialchars($year_to ?? '') ?>" class="w-full border-border-light rounded-lg py-2 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Hasta">
                    </div>
                </div>

                <div>
                    <label for="mileage_max-desktop" class="block text-sm font-semibold mb-2 text-secondary-text">Kilometraje Máx.</label>
                    <input id="mileage_max-desktop" type="number" name="mileage_max" value="<?= htmlspecialchars($mileage_max ?? '') ?>" class="w-full border-border-light rounded-lg py-2 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" min="0" placeholder="Máximo">
                </div>

                <div class="pt-4 space-y-3">
                  <button type="submit" class="w-full bg-accent-blue text-white rounded-lg py-2.5 font-semibold hover:bg-opacity-90 transition-all duration-300 shadow-sm hover:shadow-lg hover:shadow-accent-blue/30">Aplicar Filtros</button>
                  <a href="comprar.php" class="block text-center text-sm text-secondary-text hover:text-accent-blue hover:underline font-semibold">Limpiar Filtros</a>
                </div>
            </form>
        </aside>

        <!-- Main -->
        <main class="lg:col-span-3">
            <div class="flex flex-col sm:flex-row items-center justify-between mb-6 gap-4">
                <button id="btn-filters" class="w-full sm:w-auto lg:hidden inline-flex items-center justify-center gap-2 px-4 py-2 rounded-lg border-2 border-accent-blue text-accent-blue font-bold transition-all duration-300 hover:bg-accent-blue hover:text-white">
                    <span>Mostrar Filtros</span>
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M3 6h18M7 12h10M11 18h2"/></svg>
                </button>

                <form method="get" class="w-full sm:w-auto ml-0 sm:ml-auto">
                    <?php
                        foreach (['q','type','price_min','price_max','mileage_max','year_from','year_to','location'] as $keep) {
                            if (isset($_GET[$keep]) && $_GET[$keep] !== '') {
                                $val = htmlspecialchars((string)$_GET[$keep], ENT_QUOTES);
                                echo "<input type='hidden' name='{$keep}' value='{$val}'>";
                            }
                        }
                    ?>
                    <select name="order" onchange="this.form.submit()" class="w-full border-border-light rounded-lg py-2.5 pl-3 pr-8 bg-white focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition font-medium">
                        <option value="recent"     <?= ($order==='recent'?'selected':'') ?>>Más recientes</option>
                        <option value="oldest"     <?= ($order==='oldest'?'selected':'') ?>>Más antiguos</option>
                        <option value="price_asc"  <?= ($order==='price_asc'?'selected':'') ?>>Precio: menor a mayor</option>
                        <option value="price_desc" <?= ($order==='price_desc'?'selected':'') ?>>Precio: mayor a menor</option>
                        <option value="popular"    <?= ($order==='popular'?'selected':'') ?>>Más populares</option>
                    </select>
                </form>
            </div>

            <?php if (empty($vehicles)): ?>
                <div class="bg-white rounded-lg border border-border-light p-12 text-center text-secondary-text">
                    <svg xmlns="http://www.w3.org/2000/svg" class="mx-auto h-12 w-12 text-border-light" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                    <h3 class="mt-4 text-xl font-semibold text-primary-text">Sin Resultados</h3>
                    <p class="mt-2">No se encontraron vehículos con los filtros seleccionados. Intenta con otros parámetros.</p>
                </div>
            <?php else: ?>

                <!-- Grid: MÓVIL = 2 COLUMNAS, TABLET/ESCRITORIO = 3+ -->
                <div class="cars-grid grid grid-cols-2 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-3 gap-3 sm:gap-4 md:gap-6">
                    <?php foreach ($vehicles as $car): ?>
                        <?php
                            $id    = (int)($car['id'] ?? 0);
                            $title = htmlspecialchars((string)($car['title'] ?? 'Auto'), ENT_QUOTES);
                            $img   = htmlspecialchars((string)($car['image'] ?? $fallbackCover), ENT_QUOTES);
                            $price = number_format((float)($car['price'] ?? 0), 0, '.', ',');
                            $mileage = !empty($car['mileage']) ? number_format((int)$car['mileage']) . ' km' : '';
                            $year = !empty($car['year']) ? (int)$car['year'] : '';
                            $waLink = wa_link("Hola, me interesa el auto {$title} (ID: {$id}) visto en MaxiToys: {$host}/vehiculo.php?id={$id}", $waPhone);
                        ?>

                        <article class="group flex flex-col h-full bg-white rounded-xl border border-border-light overflow-hidden shadow-sm transition-all duration-300 hover:shadow-lg hover:-translate-y-1">
                            <!-- Enlace grande que cubre imagen + contenido -->
                            <a href="vehiculo.php?id=<?= $id ?>" class="card-link flex-1 flex flex-col" aria-label="Ver detalles de <?= $title ?>">
                                <div class="w-full aspect-[4/3] bg-gray-100 overflow-hidden">
                                    <img
                                        src="<?= $img ?>"
                                        alt="<?= $title ?>"
                                        class="w-full h-full object-cover transform transition-transform duration-500 ease-in-out group-hover:scale-105"
                                        loading="lazy"
                                        onerror="this.onerror=null;this.src='<?= htmlspecialchars($fallbackCover, ENT_QUOTES) ?>';">
                                </div>

                                <div class="p-3 sm:p-4 flex flex-col flex-grow">
                                    <h3 class="font-bold text-primary-text text-sm sm:text-base leading-tight clamp-2" style="margin-bottom:.25rem;"><?= $title ?></h3>

                                    <div class="my-2 text-accent-blue font-extrabold text-xl sm:text-2xl">
                                        $<?= $price ?>
                                    </div>

                                    <div class="text-xs sm:text-sm text-secondary-text font-medium">
                                        <?= $mileage ?><?= ($mileage && $year) ? ' · ' : '' ?><?= $year ?>
                                    </div>
                                    <!-- El contenido queda dentro del enlace para que al pinchar cualquier parte vaya a detalles -->
                                </div>
                            </a>

                            <!-- ÚNICO botón Contactar (fuera del enlace principal) -->
                            <div class="card-contact bg-white border-t border-border-light">
                                <a href="<?= htmlspecialchars($waLink, ENT_QUOTES) ?>" target="_blank" rel="noopener noreferrer"
                                   class="w-full inline-flex items-center justify-center gap-2 px-3 py-3 rounded-b-lg bg-accent-blue text-white hover:bg-opacity-90 font-semibold transition-all duration-300 text-sm shadow-sm hover:shadow-lg hover:shadow-accent-blue/30"
                                   aria-label="Contactar por WhatsApp sobre <?= $title ?>">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                        <path d="M2 3a1 1 0 011-1h2.153a1 1 0 01.986.836l.74 4.435a1 1 0 01-.54 1.06l-1.548.773a11.037 11.037 0 006.105 6.105l.774-1.548a1 1 0 011.059-.54l4.435.74a1 1 0 01.836.986V17a1 1 0 01-1 1h-2C7.82 18 2 12.18 2 5V3z" />
                                    </svg>
                                    Contactar
                                </a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <!-- Paginación -->
                <div class="mt-12 flex items-center justify-center gap-2">
                    <?php
                        $qs = $_GET; unset($qs['page']);
                        $base = 'comprar.php?'.http_build_query($qs);
                        $pageNum = (int)($pagination['page'] ?? 1);
                        $totalPages = (int)($pagination['totalPages'] ?? 1);
                    ?>
                    <a class="px-4 py-2 bg-white border border-border-light rounded-md font-semibold text-sm hover:border-accent-blue transition-colors <?= $pageNum<=1?'pointer-events-none opacity-50':'' ?>" href="<?= $base.'&page='.max(1,$pageNum-1) ?>">Anterior</a>
                    <span class="px-4 py-2 text-sm font-semibold text-white bg-accent-blue rounded-md">Página <?= $pageNum ?> de <?= $totalPages ?></span>
                    <a class="px-4 py-2 bg-white border border-border-light rounded-md font-semibold text-sm hover:border-accent-blue transition-colors <?= $pageNum>=$totalPages?'pointer-events-none opacity-50':'' ?>" href="<?= $base.'&page='.min($totalPages,$pageNum+1) ?>">Siguiente</a>
                </div>
            <?php endif; ?>
        </main>
    </div>

    <!-- Drawer móvil -->
    <div id="drawer" class="fixed inset-0 bg-black/60 z-40 hidden">
        <div id="drawer-content" class="absolute right-0 top-0 bottom-0 w-full max-w-sm bg-white p-5 overflow-y-auto transform transition-transform duration-300" data-state="closed">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-xl font-bold">Filtros</h3>
                <button id="btn-close" class="text-3xl text-gray-400 hover:text-primary-text">&times;</button>
            </div>

            <form method="get" class="space-y-6">
                <input type="hidden" name="order" value="<?= htmlspecialchars($order ?? '') ?>">
                 <div>
                    <label for="q-mobile" class="block text-sm font-semibold mb-2 text-secondary-text">Buscar por palabra</label>
                    <input id="q-mobile" type="text" name="q" value="<?= htmlspecialchars($q ?? '') ?>" class="w-full border-border-light rounded-lg py-2 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Ej: Jetta, SUV...">
                </div>

                <div>
                    <label for="type-mobile" class="block text-sm font-semibold mb-2 text-secondary-text">Tipo de Vehículo</label>
                    <select id="type-mobile" name="type" class="w-full border-border-light rounded-lg py-2 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition">
                        <option value="">Todos los tipos</option>
                        <?php foreach($types as $key=>$label){ $sel = ($type ?? '') === $key ? 'selected' : ''; echo "<option value=\"{$key}\" {$sel}>{$label}</option>"; } ?>
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="price_min-mobile" class="block text-sm font-semibold mb-2 text-secondary-text">Precio Mín.</label>
                        <input id="price_min-mobile" type="number" name="price_min" value="<?= htmlspecialchars($price_min ?? '') ?>" class="w-full border-border-light rounded-lg py-2 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="$ Mínimo">
                    </div>
                    <div>
                        <label for="price_max-mobile" class="block text-sm font-semibold mb-2 text-secondary-text">Precio Máx.</label>
                        <input id="price_max-mobile" type="number" name="price_max" value="<?= htmlspecialchars($price_max ?? '') ?>" class="w-full border-border-light rounded-lg py-2 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="$ Máximo">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4">
                     <div>
                        <label for="year_from-mobile" class="block text-sm font-semibold mb-2 text-secondary-text">Año Desde</label>
                        <input id="year_from-mobile" type="number" name="year_from" value="<?= htmlspecialchars($year_from ?? '') ?>" class="w-full border-border-light rounded-lg py-2 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Desde">
                    </div>
                    <div>
                        <label for="year_to-mobile" class="block text-sm font-semibold mb-2 text-secondary-text">Año Hasta</label>
                        <input id="year_to-mobile" type="number" name="year_to" value="<?= htmlspecialchars($year_to ?? '') ?>" class="w-full border-border-light rounded-lg py-2 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Hasta">
                    </div>
                </div>

                <div>
                    <label for="mileage_max-mobile" class="block text-sm font-semibold mb-2 text-secondary-text">Kilometraje Máx.</label>
                    <input id="mileage_max-mobile" type="number" name="mileage_max" value="<?= htmlspecialchars($mileage_max ?? '') ?>" class="w-full border-border-light rounded-lg py-2 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Máximo">
                </div>

                <div class="pt-4 space-y-3">
                  <button type="submit" class="w-full bg-accent-blue text-white rounded-lg py-2.5 font-semibold hover:bg-opacity-90 transition-all duration-300 shadow-sm hover:shadow-lg hover:shadow-accent-blue/30">Aplicar</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Script para manejar la apertura y cierre del drawer
        document.addEventListener('DOMContentLoaded', function () {
            const drawer = document.getElementById('drawer');
            const drawerContent = document.getElementById('drawer-content');
            const btnOpen = document.getElementById('btn-filters');
            const btnClose = document.getElementById('btn-close');

            const openDrawer = () => {
                if (!drawer || !drawerContent) return;
                drawer.classList.remove('hidden');
                document.body.style.overflow = 'hidden';
                setTimeout(() => {
                    drawerContent.dataset.state = 'opened';
                }, 10);
            };

            const closeDrawer = () => {
                if (!drawer || !drawerContent) return;
                drawerContent.dataset.state = 'closed';
                document.body.style.overflow = '';
                setTimeout(() => {
                    drawer.classList.add('hidden');
                }, 300);
            };

            if (btnOpen) btnOpen.addEventListener('click', openDrawer);
            if (btnClose) btnClose.addEventListener('click', closeDrawer);
            if (drawer) {
                drawer.addEventListener('click', (e) => {
                    if (e.target === drawer) {
                        closeDrawer();
                    }
                });
            }
        });
    </script>

</body>
</html>

