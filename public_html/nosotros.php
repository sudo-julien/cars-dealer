<?php
// Start: Controller Nosotros (actualizado)
require_once __DIR__ . "/php/conexion.php";
require_once __DIR__ . "/php/helpers.php";

// Contacto y WhatsApp
$contactEmail = get_setting('contact_email', 'seminuevosmaxitoys@gmail.com');
$waDefault    = preg_replace('/\D+/', '', get_setting('whatsapp_default', ''));

// Redes
$linkTikTok   = get_setting('social_tiktok',    '#');
$linkIG       = get_setting('social_instagram', '#');
$linkFB       = get_setting('social_facebook',  '#');
$linkYT       = get_setting('social_youtube',   '#');
$linktree     = get_setting('linktree_url',     'https://linktr.ee/maxitoys');

// Dirección (si no hay address_text, arma con partes)
$addressText = get_setting('address_text', '');
if ($addressText === '') {
  $addr = array_filter([
    get_setting('address_line',''),
    get_setting('address_city',''),
    get_setting('address_state',''),
    ($zip = get_setting('address_zip','')) ? 'CP '.$zip : ''
  ]);
  $addressText = trim(implode(', ', $addr));
}

// Horarios: usa hours_json si existe; si no, fallbacks simples
$hoursWeek = get_setting('hours_week', '');
$hoursSat  = get_setting('hours_sat',  '');
if ($hoursWeek === '') {
  $hj = get_setting('hours_json','');
  if ($hj) {
    $h = json_decode($hj, true);
    if (is_array($h)) {
      $mon = $h['mon'] ?? '';
      $fri = $h['fri'] ?? '';
      $hoursWeek = trim(($mon && $fri) ? "Lun–Vie · {$mon}" : ($mon ?: ''));
      $hoursSat  = $h['sat'] ?? $hoursSat;
    }
  }
  if ($hoursWeek === '') $hoursWeek = 'Lun–Vie · 09:00–19:00';
  if ($hoursSat  === '') $hoursSat  = 'Sáb · 10:00–15:00';
}

// Mapa: toma src desde map_embed o map_embed_src
$mapSrc = get_setting('map_embed_src','');
if ($mapSrc === '') {
  $embed = get_setting('map_embed','');
  if ($embed && preg_match('/src="([^"]+)"/', $embed, $m)) $mapSrc = $m[1];
  if ($mapSrc === '') $mapSrc = 'https://www.google.com/maps/embed?pb=...';
}

/* ===================  IMÁGENES “NOSOTROS”  =================== */
/* Lee de settings; si están vacías, intenta usar archivos subidos
   en /uploads/site; y si tampoco, usa imágenes locales por defecto. */
$imgSquare   = trim(get_setting('about_img_square',''));
$imgVertical = trim(get_setting('about_img_vertical',''));

// FallBack a archivos físicos subidos (si existen) 💡
if ($imgSquare === '' && @is_file(__DIR__ . '/uploads/site/about_square.jpg')) {
  $imgSquare = '/uploads/site/about_square.jpg';
}
if ($imgVertical === '' && @is_file(__DIR__ . '/uploads/site/about_vertical.jpg')) {
  $imgVertical = '/uploads/site/about_vertical.jpg';
}

// Último fallback a imágenes del proyecto
if ($imgSquare === '')   $imgSquare   = '/img/nosotros-square.jpg';
if ($imgVertical === '') $imgVertical = '/img/nosotros-vertical.jpg';

// (Opcional) Logo principal por si lo quieres usar en el hero
$logoMain = get_setting('logo_main', '/img/logo.png');

// End: Controller Nosotros
?>
<?php
// Start: Controller Nosotros (actualizado)
require_once __DIR__ . "/php/conexion.php";
require_once __DIR__ . "/php/helpers.php";

// Contacto y WhatsApp
$contactEmail = get_setting('contact_email', 'seminuevosmaxitoys@gmail.com');
$waDefault    = preg_replace('/\D+/', '', get_setting('whatsapp_default', ''));

// Redes
$linkTikTok   = get_setting('social_tiktok',    '#');
$linkIG       = get_setting('social_instagram', '#');
$linkFB       = get_setting('social_facebook',  '#');
$linkYT       = get_setting('social_youtube',   '#');
$linktree     = get_setting('linktree_url',     'https://linktr.ee/maxitoys');

// Dirección (si no hay address_text, arma con partes)
$addressText = get_setting('address_text', '');
if ($addressText === '') {
  $addr = array_filter([
    get_setting('address_line',''),
    get_setting('address_city',''),
    get_setting('address_state',''),
    ($zip = get_setting('address_zip','')) ? 'CP '.$zip : ''
  ]);
  $addressText = trim(implode(', ', $addr));
}

// Horarios: usa hours_json si existe; si no, fallbacks simples
$hoursWeek = get_setting('hours_week', '');
$hoursSat  = get_setting('hours_sat',  '');
if ($hoursWeek === '') {
  $hj = get_setting('hours_json','');
  if ($hj) {
    $h = json_decode($hj, true);
    if (is_array($h)) {
      $mon = $h['mon'] ?? '';
      $fri = $h['fri'] ?? '';
      $hoursWeek = trim(($mon && $fri) ? "Lun–Vie · {$mon}" : ($mon ?: ''));
      $hoursSat  = $h['sat'] ?? $hoursSat;
    }
  }
  if ($hoursWeek === '') $hoursWeek = 'Lun–Vie · 09:00–19:00';
  if ($hoursSat  === '') $hoursSat  = 'Sáb · 10:00–15:00';
}

// Mapa: toma src desde map_embed o map_embed_src
$mapSrc = get_setting('map_embed_src','');
if ($mapSrc === '') {
  $embed = get_setting('map_embed','');
  if ($embed && preg_match('/src="([^"]+)"/', $embed, $m)) $mapSrc = $m[1];
  if ($mapSrc === '') $mapSrc = 'https://www.google.com/maps/embed?pb=...';
}

/* ===================  IMÁGENES “NOSOTROS”  =================== */
/* Lee de settings; si están vacías, intenta usar archivos subidos
   en /uploads/site; y si tampoco, usa imágenes locales por defecto. */
$imgSquare   = trim(get_setting('about_img_square',''));
$imgVertical = trim(get_setting('about_img_vertical',''));

// FallBack a archivos físicos subidos (si existen) 💡
if ($imgSquare === '' && @is_file(__DIR__ . '/uploads/site/about_square.jpg')) {
  $imgSquare = '/uploads/site/about_square.jpg';
}
if ($imgVertical === '' && @is_file(__DIR__ . '/uploads/site/about_vertical.jpg')) {
  $imgVertical = '/uploads/site/about_vertical.jpg';
}

// Último fallback a imágenes del proyecto
if ($imgSquare === '')   $imgSquare   = '/img/nosotros-square.jpg';
if ($imgVertical === '') $imgVertical = '/img/nosotros-vertical.jpg';

// (Opcional) Logo principal por si lo quieres usar en el hero
$logoMain = get_setting('logo_main', '/img/logo.png');

// End: Controller Nosotros
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Nuestra Historia | Maxitoys Seminuevos</title>
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        // Paleta de colores unificada con el diseño "blanco" elegido.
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
</head>
<body class="bg-white text-primary-text antialiased">
    <?php include __DIR__ . "/partials/navbar.php"; ?>

    <section class="bg-background-light border-b border-border-light">
        <div class="max-w-7xl mx-auto px-6 lg:px-8 py-24 sm:py-32 text-center">
            <h1 class="text-4xl sm:text-6xl font-extrabold tracking-tight text-primary-text">Nuestra Pasión por los Autos</h1>
            <p class="mt-6 max-w-3xl mx-auto text-lg text-secondary-text">Con más de 20 años de experiencia en las pistas, llevamos la excelencia del automovilismo a cada auto que vendemos.</p>
        </div>
    </section>

    <section class="py-16 lg:py-24">
        <div class="max-w-7xl mx-auto px-6 lg:px-8 grid grid-cols-1 lg:grid-cols-2 gap-12 lg:gap-16 items-center">
            
            <div class="order-2 lg:order-1">
                <h2 class="text-3xl lg:text-4xl font-extrabold text-primary-text">Amantes al Automovilismo.</h2>
                <div class="mt-6 space-y-4 text-lg text-secondary-text leading-relaxed">
                    <p>
                        Nuestros inicios datan a principios de los años 2000, cuando iniciamos en las carreras, tales como: SqSa Karts, Chihuahua Express, Carrera Vintage, Campeonato de Valencia, La Carrera Panamericana, Copa Notiauto, Nascar Peak y actualmente competimos en Nascar México y USA.
                    </p>
                </div>
            </div>

            <div class="order-1 lg:order-2 relative h-96 lg:h-[500px] flex items-center justify-center">
                <div class="absolute w-full h-full">
                    <img class="absolute rounded-xl shadow-2xl w-[70%] h-[70%] object-cover object-center top-0 right-0 transform rotate-6 hover:rotate-3 hover:scale-105 transition-transform duration-300" 
                         src="<?= htmlspecialchars($imgVertical ?? 'https://images.unsplash.com/photo-1579227114347-c023c91054b5?q=80&w=1974&auto=format&fit=crop') ?>" alt="Piloto de carreras">
                    
                    <img class="absolute rounded-xl shadow-2xl w-[70%] h-[70%] object-cover object-center bottom-0 left-0 transform -rotate-6 hover:-rotate-3 hover:scale-105 transition-transform duration-300" 
                         src="<?= htmlspecialchars($imgSquare ?? 'https://images.unsplash.com/photo-1549476461-1c390a88062e?q=80&w=2070&auto=format&fit=crop') ?>" alt="Coche de carreras en pista">
                </div>
            </div>
        </div>
    </section>

    <section class="bg-background-light py-16 lg:py-24 border-y border-border-light">
        <div class="max-w-4xl mx-auto px-6 lg:px-8">
            <div class="text-center">
                <h2 class="text-3xl lg:text-4xl font-extrabold text-primary-text">Nuestra Trayectoria</h2>
                <p class="mt-4 text-lg text-secondary-text">Hitos clave que han forjado nuestra experiencia y compromiso.</p>
            </div>
            <div class="mt-12 space-y-10">
                <div class="flex flex-col sm:flex-row items-start gap-6">
                    <div class="flex-shrink-0 w-14 h-14 flex items-center justify-center rounded-lg bg-accent-blue/10 text-accent-blue">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.246 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" /></svg>
                    </div>
                    <div>
                        <h3 class="text-xl font-bold">Inicios en Kartismo y Carreras Nacionales</h3>
                        <p class="mt-1 text-secondary-text">Forjando la base de nuestra experiencia técnica y competitiva que nos distingue hoy.</p>
                    </div>
                </div>
                <div class="flex flex-col sm:flex-row items-start gap-6">
                    <div class="flex-shrink-0 w-14 h-14 flex items-center justify-center rounded-lg bg-accent-blue/10 text-accent-blue">
                         <svg xmlns="http://www.w3.org/2000/svg" class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1v12z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 21v-6" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-xl font-bold">Participación en la Carrera Panamericana y Nascar</h3>
                        <p class="mt-1 text-secondary-text">Llevando nuestra pasión al más alto nivel del automovilismo en México y EE. UU.</p>
                    </div>
                </div>
                <div class="flex flex-col sm:flex-row items-start gap-6">
                    <div class="flex-shrink-0 w-14 h-14 flex items-center justify-center rounded-lg bg-accent-blue/10 text-accent-blue">
                         <svg xmlns="http://www.w3.org/2000/svg" class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" /></svg>
                    </div>
                    <div>
                        <h3 class="text-xl font-bold">Fundación de Maxitoys Seminuevos</h3>
                        <p class="mt-1 text-secondary-text">Un nuevo capítulo donde compartimos nuestra experiencia para ofrecer autos de calidad superior.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="py-16 lg:py-24">
        <div class="max-w-7xl mx-auto px-6 lg:px-8">
            <div class="text-center max-w-2xl mx-auto">
                <h2 class="text-3xl lg:text-4xl font-extrabold text-primary-text">Nuestro Compromiso</h2>
                <p class="mt-4 text-lg text-secondary-text">Nuestra experiencia en las pistas define los pilares de nuestro servicio.</p>
            </div>
            <div class="mt-12 grid grid-cols-1 md:grid-cols-3 gap-8">
                <div class="text-center p-8">
                    <div class="w-16 h-16 mx-auto flex items-center justify-center rounded-full bg-background-light text-accent-blue border border-border-light">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                    </div>
                    <h3 class="text-xl font-bold mt-5">Transparencia Total</h3>
                    <p class="mt-2 text-secondary-text">Procesos claros y honestos en cada paso de la compra o venta.</p>
                </div>
                <div class="text-center p-8">
                    <div class="w-16 h-16 mx-auto flex items-center justify-center rounded-full bg-background-light text-accent-blue border border-border-light">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" /></svg>
                    </div>
                    <h3 class="text-xl font-bold mt-5">Servicio Inigualable</h3>
                    <p class="mt-2 text-secondary-text">Atención personalizada que supera tus expectativas.</p>
                </div>
                <div class="text-center p-8">
                    <div class="w-16 h-16 mx-auto flex items-center justify-center rounded-full bg-background-light text-accent-blue border border-border-light">
                         <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z" /></svg>
                    </div>
                    <h3 class="text-xl font-bold mt-5">Pasión por la Ingeniería</h3>
                    <p class="mt-2 text-secondary-text">Conocimiento experto para garantizar la calidad de cada auto.</p>
                </div>
            </div>
            <div class="mt-12 text-center">
                 <a href="/comprar.php" class="inline-flex items-center justify-center px-8 py-3 rounded-lg bg-accent-blue text-white font-bold shadow-lg transition-all duration-300 transform hover:scale-105 hover:shadow-accent-blue/30">
                    Explorar Nuestro Inventario
                </a>
            </div>
        </div>
    </section>

    <?php include __DIR__ . "/partials/footer.php"; ?>
</body>
</html>