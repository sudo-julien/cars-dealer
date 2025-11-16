<?php
/**
 * partials/card-vehicle.php (robusto)
 * Espera $car con: id, title, price, mileage, year, (image|cover|img_url), location, body_type (opcional)
 * Opcionales externos: $waPhone, $baseUrl
 */

if (!isset($car) || !is_array($car)) { return; }

// ----------------- Utilidades locales -----------------
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

function norm_public_url(string $path): string {
  // Respeta URLs absolutas
  if (preg_match('#^https?://#i', $path)) return $path;

  // Base path del sitio (por si tu app vive en subcarpeta)
  $scriptDir = rtrim(str_replace('\\','/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
  if ($scriptDir === '/') $scriptDir = '';

  // Asegurar una ruta absoluta desde webroot
  $path = '/' . ltrim($path, '/');

  // Evitar doble slash al concatenar
  if ($scriptDir && strpos($path, $scriptDir.'/') !== 0) {
    // Si el path ya empieza en /uploads, lo dejamos tal cual; de lo contrario, anteponemos scriptDir
    if (strpos($path, '/uploads/') !== 0 && strpos($path, '/img/') !== 0) {
      $path = $scriptDir . $path;
    }
  }
  return $path;
}

// ----------------- Datos base -----------------
$id       = (int)($car['id'] ?? 0);
$title    = trim($car['title'] ?? 'Vehículo');
$price    = (float)($car['price'] ?? 0);
$mileage  = isset($car['mileage']) ? (int)$car['mileage'] : null;
$year     = isset($car['year']) ? (int)$car['year'] : null;
$location = trim($car['location'] ?? '');
$type     = $car['body_type'] ?? '';

$typesMap = [
  'sedan'=>'Sedán','pickup'=>'Pickup','suv'=>'SUV','van_minivan'=>'Van/Minivan',
  'deportivo'=>'Deportivo','hatchback'=>'Hatchback','coupe'=>'Coupé'
];
$typeLabel = $typesMap[$type] ?? null;

// Imagen (acepta varias llaves)
$rawImg = (string)($car['image'] ?? $car['cover'] ?? $car['img_url'] ?? '');
$defaultImg = '/img/default-car.jpg';
if ($rawImg === '' || $rawImg === '0') {
  $img = norm_public_url($defaultImg);
} else {
  $img = norm_public_url($rawImg);
}

// Base URL para links absolutos (opcional)
if (empty($baseUrl)) {
  $host = $_SERVER['HTTP_HOST'] ?? '';
  $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
  $baseUrl = $host ? "$scheme://$host" : '';
}

// WhatsApp: usa $waPhone si viene; si no, lee settings una sola vez
if (empty($waPhone)) {
  if (!isset($GLOBALS['__wa_loaded'])) {
    $GLOBALS['__wa_loaded'] = true;
    $GLOBALS['__wa_default'] = '';
    // Intentar leer por PDO global si existe
    if (isset($pdo) && $pdo instanceof PDO) {
      try {
        $st = $pdo->query("SELECT svalue FROM settings WHERE skey='whatsapp_default' LIMIT 1");
        $val = $st->fetch(PDO::FETCH_ASSOC)['svalue'] ?? '';
        $GLOBALS['__wa_default'] = preg_replace('/\D+/', '', $val);
      } catch (Throwable $e) { /* silencio */ }
    }
  }
  $waDest = $GLOBALS['__wa_default'];
} else {
  $waDest = preg_replace('/\D+/', '', $waPhone);
}

$detailUrl = ($baseUrl ?: '') . "/vehiculo.php?id={$id}";
$waText = "Hola, me interesa el auto {$title} (ID: {$id}) visto en Maxitoys: {$detailUrl}";
$waBase = $waDest ? "https://wa.me/{$waDest}?text=" : "https://wa.me/?text=";
$waLink = $waBase . urlencode($waText);

// Badges opcionales
$badgeNuevo = false;
if (!empty($car['created_at'])) {
  $created = strtotime($car['created_at']);
  if ($created && $created >= strtotime('-10 days')) $badgeNuevo = true;
}
$views30 = isset($car['views_30']) ? (int)$car['views_30'] : null;
?>
<article class="group flex flex-col h-full bg-white rounded-xl border border-border-light overflow-hidden shadow-sm transition-all duration-300 hover:shadow-lg hover:-translate-y-1">
  <!-- Enlace que cubre imagen + contenido (ver detalles) -->
  <a href="/vehiculo.php?id=<?= (int)$id ?>" class="flex-1 flex flex-col focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-blue" aria-label="Ver detalles: <?= $h($title) ?>">
    <div class="w-full aspect-[4/3] bg-gray-100 overflow-hidden">
      <img
        src="<?= $h($img) ?>"
        alt="<?= $h($title) ?>"
        class="w-full h-full object-cover transform transition-transform duration-500 ease-in-out group-hover:scale-105"
        loading="lazy"
        onerror="this.onerror=null;this.src='<?= $h(norm_public_url($defaultImg)) ?>';">
    </div>

    <div class="p-4 sm:p-6 flex flex-col flex-grow">
      <h3 class="font-bold text-primary-text text-lg leading-tight uppercase clamp-2"><?= $h($title) ?></h3>

      <div class="my-3 text-accent-blue font-extrabold text-2xl sm:text-3xl">
        $<?= number_format((float)$price, 0, '.', ',') ?>
      </div>

      <div class="text-base text-secondary-text font-medium">
        <?php if (!is_null($mileage) && $mileage !== '') : ?>
            <?= number_format((int)$mileage) ?> km<?= $year ? ' · ' : '' ?>
        <?php endif; ?>
        <?= $year ? (int)$year : '' ?>
      </div>
      <!-- Espacio flexible para empujar el footer fuera del enlace -->
    </div>
  </a>

  <!-- Botón de Contactar (fuera del enlace principal) -->
  <div class="p-4 sm:p-6 pt-0">
    <a href="<?= $h($waLink) ?>" target="_blank" rel="noopener noreferrer"
       class="w-full inline-flex items-center justify-center gap-2 px-4 py-3 rounded-lg bg-accent-blue text-white hover:bg-opacity-90 font-semibold transition-all duration-300 text-sm shadow-sm hover:shadow-lg hover:shadow-accent-blue/30"
       aria-label="Contactar por WhatsApp sobre <?= $h($title) ?>">
      <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
        <path d="M2 3a1 1 0 011-1h2.153a1 1 0 01.986.836l.74 4.435a1 1 0 01-.54 1.06l-1.548.773a11.037 11.037 0 006.105 6.105l.774-1.548a1 1 0 011.059-.54l4.435.74a1 1 0 01.836.986V17a1 1 0 01-1 1h-2C7.82 18 2 12.18 2 5V3z" />
      </svg>
      Contactar
    </a>
  </div>
</article>
