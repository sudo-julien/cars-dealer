<?php
// index.php — Landing principal MaxiToys
declare(strict_types=1);

require_once __DIR__ . "/php/conexion.php";
if (is_file(__DIR__ . "/php/helpers.php")) {
  require_once __DIR__ . "/php/helpers.php";
}

// Asegura $pdo si conexion.php no lo define
if (!isset($pdo) || !($pdo instanceof PDO)) { $pdo = db(); }

/* ------------------------ Helpers mínimos ------------------------ */
if (!function_exists('h')) {
  function h($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('wa_link')) {
  // Usa api.whatsapp.com como pediste
  function wa_link(string $msg, string $phone): string {
    $msgEnc = urlencode($msg);
    $phone  = preg_replace('/\D+/', '', $phone);
    if ($phone !== '') {
      return "https://api.whatsapp.com/send/?phone={$phone}&text={$msgEnc}&type=phone_number&app_absent=0";
    }
    return "https://api.whatsapp.com/send/?text={$msgEnc}&type=phone_number&app_absent=0";
  }
}
// get_setting de respaldo si no existe en helpers.php
if (!function_exists('get_setting')) {
  function get_setting(string $key, $default='') {
    global $pdo;
    try {
      $st = $pdo->prepare("SELECT svalue FROM settings WHERE skey=? LIMIT 1");
      $st->execute([$key]);
      $v = $st->fetchColumn();
      return ($v !== false && $v !== null && $v !== '') ? $v : $default;
    } catch (Throwable $e) {
      return $default;
    }
  }
}

/* ---------------- 1) Datos desde Settings ----------------------- */
// WhatsApp (guardar en settings SIN "+", ej: 521234567890)
$waPhone = preg_replace('/\D+/', '', (string)get_setting('whatsapp_default', ''));

// Redes sociales (todas desde settings)
$social = [
  'facebook'  => (string)get_setting('social_facebook',  '#'),
  'instagram' => (string)get_setting('social_instagram', '#'),
  'tiktok'    => (string)get_setting('social_tiktok',    '#'),
  'youtube'   => (string)get_setting('social_youtube',   '#'),
  'linktree'  => (string)get_setting('linktree_url',     '#'),
  // Acceso directo a WA “general”
  'whatsapp'  => wa_link("Hola Maxitoys, necesito información.", $waPhone),
];

// Email de negocio desde settings (con fallback real)
$business_email = (string)get_setting('business_email', 'seminuevosmaxitoys@gmail.com');

// Dirección/horarios (si en el futuro los guardas en settings, solo cambia las keys)
$address_text = (string)get_setting('business_address',
  "Calz. de Tlalpan 3295, Sta. Úrsula Coapa, Coyoacán, 04650 Ciudad de México, CDMX"
);
$hours = [
  (string)get_setting('hours_1', "Lun–Vie · 09:00–19:00"),
  (string)get_setting('hours_2', "Sáb · 10:00–15:00"),
  (string)get_setting('hours_3', "Dom · Cerrado"),
];

// Mensajes WA (api.whatsapp.com)
$wa_credito_url = wa_link("Hola Maxitoys, me interesa obtener crédito para comprar un auto.", $waPhone);
$wa_vende_url   = wa_link("Hola Maxitoys, quiero vender mi auto.", $waPhone);

// Mapa embebido y “Cómo llegar” (queda estático por ahora)
$maps_iframe = 'https://www.google.com/maps?q=Seminuevos%20Maxitoys%2C%20Calz.%20de%20Tlalpan%203295%2C%20Sta.%20%C3%9Arsula%20Coapa%2C%20Coyoac%C3%A1n%2C%2004650%20Ciudad%20de%20M%C3%A9xico%2C%20CDMX&output=embed';
$maps_directions_url = 'https://www.google.com/maps/dir//Seminuevos+Maxitoys+Calz.+de+Tlalpan+3295+Sta.+%C3%9Arsula+Coapa,+Coyoac%C3%A1n+04650+Ciudad+de+M%C3%A9xico,+CDMX/@19.3070784,-99.1435722,18z/data=!4m5!4m4!1m0!1m2!1m1!1s0x85ce019023c1c283:0x1a9a4326aa337039';

/* ---------------- 2) Autos destacados (hasta 6) ------------------ */
$fallbackCover = '/img/default-car.jpg';
if (!is_file(__DIR__ . $fallbackCover)) {
  // SVG inline si no existe el JPG
  $fallbackCover = 'data:image/svg+xml;utf8,' .
    rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 300"><rect width="100%" height="100%" fill="#f3f4f6"/><text x="50%" y="50%" dominant-baseline="middle" text-anchor="middle" font-family="Arial" font-size="18" fill="#9ca3af">Sin foto</text></svg>');
}

$featured = [];
try {
  $sql = "
    SELECT v.id, v.title, v.price, v.mileage, v.year,
           (SELECT path FROM vehicle_images
            WHERE vehicle_id = v.id
            ORDER BY sort_order ASC, id ASC
            LIMIT 1) AS cover
    FROM vehicles v
    WHERE v.is_published = 1
    ORDER BY v.created_at DESC
    LIMIT 6
  ";
  $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
  foreach ($rows as $r) {
    $img = (string)($r['cover'] ?? '');
    if ($img === '' || $img === '0') {
      $img = $fallbackCover;
    } elseif (!preg_match('#^https?://#i', $img) && substr($img, 0, 1) !== '/') {
      $img = '/' . ltrim($img, '/');
    }
    $featured[] = [
      'id'      => (int)($r['id'] ?? 0),
      'title'   => (string)($r['title'] ?? 'Auto'),
      'price'   => (float)($r['price'] ?? 0),
      'mileage' => isset($r['mileage']) && $r['mileage'] !== '' ? (int)$r['mileage'] : null,
      'year'    => isset($r['year'])    && $r['year']    !== '' ? (int)$r['year']    : null,
      'cover'   => $img,
    ];
  }
} catch (Throwable $e) { /* silencioso */ }
?>
<!DOCTYPE html>
<html lang="es" class="scroll-smooth">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>MaxiToys Seminuevos — Claridad y Confianza en tu Próximo Auto</title>
  <meta name="description" content="Descubre un inventario de seminuevos impecable. En MaxiToys, te ofrecemos transparencia, crédito fácil y la mejor atención." />
  <!-- Habilita plugin de line-clamp -->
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
            'whatsapp-green': '#25D366'
          }
        }
      }
    }
  </script>
</head>
<body class="bg-white text-primary-text antialiased">

  <?php
    $nav1 = __DIR__ . "/partials/nav.php";
    $nav2 = __DIR__ . "/partials/navbar.php";
    if (is_file($nav1)) include $nav1;
    elseif (is_file($nav2)) include $nav2;
  ?>

  <!-- HERO -->
  <section class="relative bg-white overflow-hidden">
    <div class="absolute inset-0">
      <img src="https://images.unsplash.com/photo-1553440569-bcc63803a83d?q=80&w=2940&auto=format&fit=crop" alt="Auto deportivo moderno" class="w-full h-full object-cover opacity-20">
      <div class="absolute inset-0 bg-gradient-to-t from-white via-white/80 to-transparent"></div>
    </div>
    <div class="relative max-w-7xl mx-auto px-6 lg:px-8 py-32 sm:py-40 lg:py-48 text-center">
      <h1 class="text-4xl sm:text-6xl lg:text-7xl font-extrabold tracking-tight text-primary-text">
        La Decisión Inteligente para tu Próximo Auto
      </h1>
      <p class="mt-6 text-lg max-w-3xl mx-auto text-secondary-text">
        En MaxiToys, transformamos la compra de seminuevos en una experiencia de confianza, transparencia y exclusividad.
      </p>
      <div class="mt-10 flex flex-col sm:flex-row items-center justify-center gap-4">
        <a href="/comprar.php" class="inline-flex items-center justify-center w-full sm:w-auto px-8 py-3 rounded-md bg-accent-blue text-white font-semibold shadow-lg transition-all duration-300 transform hover:scale-105 hover:shadow-blue-500/30">
          Explorar Inventario
        </a>
        <a href="<?= h($wa_credito_url) ?>" target="_blank" rel="noopener" class="inline-flex items-center justify-center w-full sm:w-auto px-8 py-3 rounded-md border-2 border-accent-blue bg-transparent text-accent-blue font-semibold hover:bg-accent-blue hover:text-white transition-all duration-300">
          Solicitar Financiamiento
        </a>
      </div>
      <a href="<?= h($wa_vende_url) ?>" target="_blank" rel="noopener" class="mt-8 inline-block text-sm font-semibold text-secondary-text hover:text-primary-text transition-colors">
        ¿Buscas vender tu auto? <span class="text-accent-blue underline">Recibe una oferta aquí</span>
      </a>
    </div>
  </section>

  <!-- CARACTERÍSTICAS -->
  <section class="bg-background-light py-20 lg:py-24 border-y border-border-light">
    <div class="max-w-7xl mx-auto px-6 lg:px-8">
      <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
        <div class="bg-white border border-border-light rounded-xl p-8 text-center shadow-md transition-all duration-300 hover:shadow-xl hover:-translate-y-2">
          <div class="w-16 h-16 mx-auto flex items-center justify-center rounded-lg bg-accent-blue/10 text-accent-blue">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H4a3 3 0 00-3 3v8a3 3 0 003 3z" /></svg>
          </div>
          <h3 class="text-2xl font-bold mt-6 text-primary-text">Financiamiento Ágil</h3>
          <p class="mt-2 text-secondary-text">Planes de crédito a tu medida con aprobación rápida y procesos transparentes.</p>
        </div>
        <div class="bg-white border border-border-light rounded-xl p-8 text-center shadow-md transition-all duration-300 hover:shadow-xl hover:-translate-y-2">
          <div class="w-16 h-16 mx-auto flex items-center justify-center rounded-lg bg-accent-blue/10 text-accent-blue">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z" /></svg>
          </div>
          <h3 class="text-2xl font-bold mt-6 text-primary-text">Valor Justo por tu Auto</h3>
          <p class="mt-2 text-secondary-text">Ofrecemos una valuación profesional y competitiva para que vendas con seguridad.</p>
        </div>
        <div class="bg-white border border-border-light rounded-xl p-8 text-center shadow-md transition-all duration-300 hover:shadow-xl hover:-translate-y-2">
          <div class="w-16 h-16 mx-auto flex items-center justify-center rounded-lg bg-accent-blue/10 text-accent-blue">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" /></svg>
          </div>
          <h3 class="text-2xl font-bold mt-6 text-primary-text">Inventario Verificado</h3>
          <p class="mt-2 text-secondary-text">Cada vehículo es sometido a una rigurosa inspección de 150 puntos.</p>
        </div>
      </div>
    </div>
  </section>

  <!-- BLOQUE INFO + VIDEO -->
  <section class="bg-background-light py-20 lg:py-24 border-y border-border-light">
    <div class="max-w-7xl mx-auto px-6 lg:px-8">
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-16 items-center">
        <div>
          <h2 class="text-4xl lg:text-5xl font-extrabold text-primary-text">Más que Vender Autos, Creamos Confianza</h2>
          <p class="mt-6 text-lg text-secondary-text">
            Nuestra filosofía se centra en la transparencia total y un servicio que supera tus expectativas. Te acompañamos en cada paso, asegurando una decisión informada y satisfactoria.
          </p>
          <ul class="mt-10 space-y-6 text-secondary-text">
            <li class="flex items-start gap-4">
              <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 flex-shrink-0 text-accent-blue mt-1" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" /></svg>
              <div><strong class="text-primary-text">Selección Premium:</strong> Solo los mejores vehículos superan nuestro riguroso proceso de certificación.</div>
            </li>
            <li class="flex items-start gap-4">
              <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 flex-shrink-0 text-accent-blue mt-1" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" /></svg>
              <div><strong class="text-primary-text">Gestión Integral:</strong> Nos ocupamos de todo el papeleo. Tú solo disfruta de conducir.</div>
            </li>
            <li class="flex items-start gap-4">
              <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 flex-shrink-0 text-accent-blue mt-1" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" /></svg>
              <div><strong class="text-primary-text">Asesoría Personalizada:</strong> Un experto dedicado a encontrar el auto perfecto para tus necesidades.</div>
            </li>
          </ul>
        </div>
        <div class="rounded-xl overflow-hidden shadow-2xl transform hover:scale-105 transition-transform duration-500 ease-in-out">
          <!-- Video que enviaste, inicia en el segundo 49 -->
          <iframe class="w-full aspect-video"
                  src="https://www.youtube.com/embed/0Fclt9oE-OM?start=49"
                  title="Seminuevos Maxitoys"
                  allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                  allowfullscreen></iframe>
        </div>
      </div>
    </div>
  </section>

  <!-- CONTACTO + MAPA -->
  <section class="bg-white">
    <div class="max-w-7xl mx-auto grid grid-cols-1 lg:grid-cols-2">
      <div class="px-6 lg:px-8 py-16 lg:py-24">
        <h3 class="text-4xl lg:text-5xl font-extrabold text-primary-text">Llega a Nosotros</h3>

        <div class="mt-8 grid grid-cols-1 sm:grid-cols-2 gap-10">
          <div>
            <h4 class="text-sm font-semibold text-secondary-text uppercase tracking-wider">Ubicación</h4>
            <p class="mt-2 text-secondary-text"><?= h($address_text) ?></p>
            <a href="<?= h($maps_directions_url) ?>" target="_blank" rel="noopener"
               class="mt-2 inline-block text-accent-blue font-semibold hover:underline">Cómo llegar</a>
          </div>

          <div>
            <h4 class="text-sm font-semibold text-secondary-text uppercase tracking-wider">Contacto</h4>
            <p class="mt-2 text-secondary-text">Teléfono: <?= $waPhone ? '+' . h($waPhone) : '—' ?></p>
            <p class="mt-2 text-secondary-text">E-mail: <a class="hover:underline" href="mailto<?= ':' . h($business_email) ?>"><?= h($business_email) ?></a></p>
            <a href="<?= h($social['whatsapp']) ?>" target="_blank" rel="noopener"
               class="mt-3 inline-block text-sm text-whatsapp-green font-semibold hover:underline">
              Escribir por WhatsApp
            </a>
          </div>
        </div>

        <div class="mt-10">
          <h4 class="text-sm font-semibold text-secondary-text uppercase tracking-wider">Síguenos</h4>
          <div class="mt-3 flex items-center gap-4">
            <?php if (!empty($social['facebook']) && $social['facebook'] !== '#'): ?>
            <a href="<?= h($social['facebook']) ?>" target="_blank" rel="noopener" aria-label="Facebook"
               class="w-10 h-10 rounded-full bg-[#1877F2]/10 flex items-center justify-center hover:bg-[#1877F2]/20 transition">
              <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="#1877F2" viewBox="0 0 24 24"><path d="M22 12.06C22 6.48 17.52 2 11.94 2 6.36 2 1.88 6.48 1.88 12.06c0 4.96 3.63 9.08 8.38 9.94v-7.03H7.9v-2.9h2.36V9.8c0-2.33 1.39-3.62 3.52-3.62 1.02 0 2.1.18 2.1.18v2.32h-1.18c-1.16 0-1.52.72-1.52 1.45v1.74h2.58l-.41 2.9h-2.17V22c4.75-.86 8.38-4.98 8.38-9.94z"/></svg>
            </a>
            <?php endif; ?>

            <?php if (!empty($social['instagram']) && $social['instagram'] !== '#'): ?>
            <a href="<?= h($social['instagram']) ?>" target="_blank" rel="noopener" aria-label="Instagram"
               class="w-10 h-10 rounded-full bg-[#E1306C]/10 flex items-center justify-center hover:bg-[#E1306C]/20 transition">
              <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" viewBox="0 0 24 24" fill="#E1306C"><path d="M7 2C4.2 2 2 4.2 2 7v10c0 2.8 2.2 5 5 5h10c2.8 0 5-2.2 5-5V7c0-2.8-2.2-5-5-5H7zm10 2c1.7 0 3 1.3 3 3v10c0 1.7-1.3 3-3 3H7c-1.7 0-3-1.3-3-3V7c0-1.7 1.3-3 3-3h10zm-5 3.5A5.5 5.5 0 1017.5 13 5.51 5.51 0 0012 7.5zm0 2A3.5 3.5 0 1115.5 13 3.5 3.5 0 0112 9.5zM18 6.5a1 1 0 11-1-1 1 1 0 011 1z"/></svg>
            </a>
            <?php endif; ?>

            <?php if (!empty($social['whatsapp']) && $social['whatsapp'] !== '#'): ?>
            <a href="<?= h($social['whatsapp']) ?>" target="_blank" rel="noopener" aria-label="WhatsApp"
               class="w-10 h-10 rounded-full bg-[#25D366]/10 flex items-center justify-center hover:bg-[#25D366]/20 transition">
              <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="#25D366" viewBox="0 0 24 24"><path d="M20.5 3.5A11.5 11.5 0 0 0 3.4 20.6L2 22l1.6-.4a11.5 11.5 0 1 0 16.9-18zM12 20.3a8.3 8.3 0 0 1-4.2-1.2l-.3-.2-2.5.6.7-2.4-.2-.3a8.3 8.3 0 1 1 6.5 3.5zm4.5-6.3c-.2-.1-1.3-.6-1.5-.7s-.4-.1-.6.1c-.2.2-.7.7-.8.9s-.3.2-.5.1a6.8 6.8 0 0 1-2-1.2 7.2 7.2 0 0 1-1.3-1.6c-.1-.2 0-.3.1-.5l.4-.5c.1-.2.1-.3 0-.5s-.6-1.5-.8-2c-.2-.4-.4-.3-.6-.3h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-1 2.2 5.1 5.1 0 0 0 1.1 2.7 11.7 11.7 0 0 0 3.8 3.4 13.1 13.1 0 0 0 2 .9 4.7 4.7 0 0 0 2.2.1 2.6 2.6 0 0 0 1.7-1.2 2.2 2.2 0 0 0 .2-1.2c-.2-.2-.4-.3-.6-.4z"/></svg>
            </a>
            <?php endif; ?>

            <?php if (!empty($social['tiktok']) && $social['tiktok'] !== '#'): ?>
            <a href="<?= h($social['tiktok']) ?>" target="_blank" rel="noopener" aria-label="TikTok"
               class="w-10 h-10 rounded-full bg-black/10 flex items-center justify-center hover:bg-black/20 transition">
              <!-- TikTok simple -->
              <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" viewBox="0 0 24 24" fill="currentColor"><path d="M16 2a6 6 0 0 0 6 6V6.5A7.5 7.5 0 0 1 16.5 0H16v10a3.5 3.5 0 1 1-3.5-3.5c.17 0 .34.01.5.03V4.03A6.5 6.5 0 1 0 16 10V2z"/></svg>
            </a>
            <?php endif; ?>

            <?php if (!empty($social['youtube']) && $social['youtube'] !== '#'): ?>
            <a href="<?= h($social['youtube']) ?>" target="_blank" rel="noopener" aria-label="YouTube"
               class="w-10 h-10 rounded-full bg-[#FF0000]/10 flex items-center justify-center hover:bg-[#FF0000]/20 transition">
              <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" viewBox="0 0 24 24" fill="#FF0000"><path d="M23.5 6.2a3 3 0 0 0-2.1-2.1C19.7 3.5 12 3.5 12 3.5s-7.7 0-9.4.6A3 3 0 0 0 .5 6.2C0 7.9 0 12 0 12s0 4.1.5 5.8a3 3 0 0 0 2.1 2.1c1.7.6 9.4.6 9.4.6s7.7 0 9.4-.6a3 3 0 0 0 2.1-2.1c.5-1.7.5-5.8.5-5.8s0-4.1-.5-5.8zM9.6 15.5v-7L15.8 12l-6.2 3.5z"/></svg>
            </a>
            <?php endif; ?>

            <?php if (!empty($social['linktree']) && $social['linktree'] !== '#'): ?>
            <a href="<?= h($social['linktree']) ?>" target="_blank" rel="noopener" aria-label="Linktree"
               class="w-10 h-10 rounded-full bg-gray-400/10 flex items-center justify-center hover:bg-gray-400/20 transition">
              <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2l4 4-2 2-2-2-2 2-2-2 4-4zm0 6l4 4-2 2-2-2-2 2-2-2 4-4zm0 6l4 4-2 2-2-2-2 2-2-2 4-4z"/></svg>
            </a>
            <?php endif; ?>
          </div>
        </div>
      </div>
      <div class="min-h-[400px] lg:min-h-full">
        <iframe src="<?= h($maps_iframe) ?>" class="w-full h-full" loading="lazy" style="border:0" allowfullscreen></iframe>
      </div>
    </div>
  </section>

  <?php
    $footer = __DIR__ . "/partials/footer.php";
    if (is_file($footer)) include $footer;
  ?>

</body>
</html>
