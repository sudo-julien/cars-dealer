<?php
// vender.php — flujo de solicitud de valuación con WhatsApp robusto

// ====== Dependencias mínimas (ajusta rutas si ya las tienes en otro lado) ======
if (!function_exists('db')) {
  // Si tu proyecto ya define db() en php/conexion.php, importa ese archivo:
  $cx = __DIR__ . "/php/conexion.php";
  if (file_exists($cx)) require_once $cx;
}
$helpers = __DIR__ . "/php/helpers.php";
if (file_exists($helpers)) require_once $helpers;

// Fallback de get_setting si no existe (usa tabla `settings` con columnas `key`,`value`)
if (!function_exists('get_setting')) {
  function get_setting(string $key, $default = '') {
    try {
      $pdo = db();
      $st = $pdo->prepare("SELECT value FROM settings WHERE `key` = ? LIMIT 1");
      $st->execute([$key]);
      $val = $st->fetchColumn();
      return ($val !== false) ? $val : $default;
    } catch (Throwable $e) {
      return $default;
    }
  }
}

// ====== Rotación round-robin de valuadores (con bloqueo de fila) ======
if (!function_exists('vt_choose_next_valuator')) {
  function vt_choose_next_valuator(PDO $pdo): array {
    try {
      $pdo->beginTransaction();

      // Bloquea lista de valuadores activos
      $list = $pdo->query(
        "SELECT id, phone 
         FROM employees 
         WHERE role='valuator' AND active=1 
         ORDER BY id ASC 
         FOR UPDATE"
      )->fetchAll(PDO::FETCH_ASSOC);

      if (!$list) { $pdo->rollBack(); return []; }

      // Cursor de rotación
      $stc = $pdo->query("SELECT id, cursor_pos FROM rotation_cursors WHERE list_key='valuator' FOR UPDATE");
      $cursor = $stc->fetch(PDO::FETCH_ASSOC);
      if (!$cursor) {
        $pdo->exec("INSERT INTO rotation_cursors (list_key, cursor_pos) VALUES ('valuator',0)");
        $cursor = ['id' => $pdo->lastInsertId(), 'cursor_pos' => 0];
      }

      $n    = count($list);
      $pos  = (int) $cursor['cursor_pos'];
      $idx  = $n ? ($pos % $n) : 0;
      $chosen = $list[$idx];

      $upd = $pdo->prepare("UPDATE rotation_cursors SET cursor_pos=:p WHERE id=:id");
      $upd->execute([':p' => $pos + 1, ':id' => $cursor['id']]);

      $pdo->commit();
      return ['phone' => $chosen['phone'], 'employee_id' => (int)$chosen['id']];
    } catch (Throwable $e) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      return [];
    }
  }
}

// ====== Utilidades WhatsApp ======
if (!function_exists('normalize_whatsapp_mx')) {
  // Normaliza a formato internacional. Para México: 52 + 10 dígitos
  function normalize_whatsapp_mx(string $raw): string {
    $n = preg_replace('/\D+/', '', $raw ?? '');
    if ($n === '') return '';

    // Quitar prefijos internacionales comunes
    if (strpos($n, '00') === 0)  $n = substr($n, 2);
    if (strpos($n, '011') === 0) $n = substr($n, 3);

    // 521XXXXXXXXXX (legado) -> 52 + 10
    if (strpos($n, '521') === 0 && strlen($n) === 13) {
      $n = '52' . substr($n, 3);
    }

    // 10 dígitos locales -> anteponer 52 (caso MX)
    if (strlen($n) === 10) {
      $n = '52' . $n;
    }

    // Si ya cumple 52 + 10, OK. Permite también otros países (8-15 dígitos)
    return $n;
  }
}
if (!function_exists('mask_phone')) {
  function mask_phone(string $raw): string {
    $n = preg_replace('/\D+/', '', $raw ?? '');
    $len = strlen($n);
    if ($len >= 12) { // +CC XX *** *** XX
      return '+' . substr($n, 0, 2) . ' ' . substr($n, 2, 2) . ' *** *** ' . substr($n, -2);
    }
    if ($len >= 10) { // XXX **** XXX
      return substr($n, 0, 3) . ' **** ' . substr($n, -3);
    }
    return $raw;
  }
}

// ====== Procesamiento del formulario ======
$errors  = [];
$success = false;
$waLink  = null;
$maskedDest = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // Campos
  $brand   = trim($_POST['brand']   ?? '');
  $model   = trim($_POST['model']   ?? '');
  $version = trim($_POST['version'] ?? '');
  $year    = (int)($_POST['year']   ?? 0);
  $km      = (int)($_POST['km']     ?? 0);
  $color   = trim($_POST['color']   ?? '');
  $name    = trim($_POST['name']    ?? '');
  $phone   = preg_replace('/\D+/', '', ($_POST['phone'] ?? ''));

  // Validaciones
  if ($brand === '')   $errors[] = 'La marca es obligatoria.';
  if ($model === '')   $errors[] = 'El modelo es obligatorio.';
  if ($year <= 1900)   $errors[] = 'El año no es válido.';
  if ($km < 0)         $errors[] = 'El kilometraje no es válido.';
  if ($name === '')    $errors[] = 'Tu nombre es obligatorio.';
  if ($phone === '')   $errors[] = 'Tu teléfono es obligatorio.';

  if (!$errors) {
    $pdo = db();

    // ¿Rotación activa?
    $rotationEnabled = (int) get_setting('whatsapp_rotation_enabled', 0);
    $destPhone = null;
    $employeeId = null;

    if ($rotationEnabled) {
      $pick = vt_choose_next_valuator($pdo);
      if ($pick) {
        $destPhone  = $pick['phone'];
        $employeeId = (int) $pick['employee_id'];
      }
    }

    if (!$destPhone) {
      $destPhone = get_setting('whatsapp_default', '');
    }

    // Normaliza destino para WhatsApp
    $destPhone = normalize_whatsapp_mx($destPhone);
    $maskedDest = $destPhone ? mask_phone($destPhone) : '';

    // Mensaje
    $host = isset($_SERVER['HTTP_HOST']) ? "https://{$_SERVER['HTTP_HOST']}" : '';
    $msg  = "Hola, quiero vender mi auto:\n"
          . "Marca: {$brand}\nModelo: {$model}\nVersión: {$version}\nAño: {$year}\nKilometraje: {$km} km\nColor: {$color}\n"
          . "Contacto: {$name} - {$phone}\nVisto en Maxitoys ({$host}/vender.php)";
    $encoded = rawurlencode($msg); // mejor para WhatsApp que urlencode

    // Link robusto (api.whatsapp.com) con fallback sin número
    if ($destPhone && preg_match('/^\d{8,15}$/', $destPhone)) {
      $waLink = "https://api.whatsapp.com/send?phone={$destPhone}&text={$encoded}";
    } else {
      $waLink = "https://api.whatsapp.com/send?text={$encoded}";
    }

    // Guarda lead (no bloqueante)
    try {
      $ins = $pdo->prepare(
        "INSERT INTO leads (vehicle_id, employee_id, phone_dest, source, customer_name, customer_phone)
         VALUES (NULL, :emp, :dest, 'appraise', :cname, :cphone)"
      );
      $ins->execute([
        ':emp'    => $employeeId ?: null,
        ':dest'   => $destPhone ?: '',
        ':cname'  => $name,
        ':cphone' => $phone
      ]);
    } catch (Throwable $e) {
      // No bloquea el flujo si falla
    }

    $success = true;
  }
}
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <title>Vender tu auto | Maxitoys</title>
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
            'whatsapp-green': '#25D366'
          }
        }
      }
    }
  </script>
</head>
<body class="bg-background-light text-primary-text antialiased">
  <?php include __DIR__ . "/partials/navbar.php"; ?>

  <section class="bg-white border-b border-border-light">
    <div class="relative max-w-7xl mx-auto px-6 lg:px-8 py-20 lg:py-24 text-center">
      <h1 class="text-4xl sm:text-5xl lg:text-6xl font-extrabold tracking-tight text-primary-text">Vende tu Auto con Nosotros</h1>
      <p class="mt-6 text-lg max-w-3xl mx-auto text-secondary-text">
        Recibe una oferta justa y competitiva a través de un proceso rápido, seguro y transparente.
      </p>
    </div>
    <div class="border-t border-border-light">
      <div class="max-w-7xl mx-auto px-6 lg:px-8 grid grid-cols-1 md:grid-cols-3 gap-8 py-10">
        <div class="flex items-center gap-4">
          <div class="flex-shrink-0 w-12 h-12 flex items-center justify-center rounded-lg bg-accent-blue/10 text-accent-blue font-bold text-xl">1</div>
          <div>
            <h3 class="font-bold text-primary-text">Completa el Formulario</h3>
            <p class="text-sm text-secondary-text">Llena los datos de tu auto y de contacto.</p>
          </div>
        </div>
        <div class="flex items-center gap-4">
          <div class="flex-shrink-0 w-12 h-12 flex items-center justify-center rounded-lg bg-accent-blue/10 text-accent-blue font-bold text-xl">2</div>
          <div>
            <h3 class="font-bold text-primary-text">Recibe Nuestra Oferta</h3>
            <p class="text-sm text-secondary-text">Un valuador te contactará por WhatsApp.</p>
          </div>
        </div>
        <div class="flex items-center gap-4">
          <div class="flex-shrink-0 w-12 h-12 flex items-center justify-center rounded-lg bg-accent-blue/10 text-accent-blue font-bold text-xl">3</div>
          <div>
            <h3 class="font-bold text-primary-text">Transacción Segura</h3>
            <p class="text-sm text-secondary-text">Si aceptas, realizamos el pago rápidamente.</p>
          </div>
        </div>
      </div>
    </div>
  </section>

  <div class="py-12 lg:py-20">
    <?php if ($success): ?>
      <div class="max-w-2xl mx-auto px-6 lg:px-8 text-center">
        <div class="bg-white rounded-xl border border-border-light p-10 shadow-sm">
          <svg xmlns="http://www.w3.org/2000/svg" class="mx-auto h-20 w-20 text-accent-blue" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" /></svg>
          <h2 class="text-3xl font-bold text-primary-text mt-4">¡Información Recibida!</h2>

          <?php if ($maskedDest): ?>
            <p class="text-sm text-secondary-text mt-2">Se enviará a: <strong><?= htmlspecialchars($maskedDest) ?></strong></p>
          <?php else: ?>
            <p class="text-sm text-secondary-text mt-2">Abriremos WhatsApp para que elijas el contacto.</p>
          <?php endif; ?>

          <p class="text-secondary-text mt-2 text-lg">El siguiente paso es enviar los datos por WhatsApp para recibir tu oferta.</p>

          <a href="<?= htmlspecialchars($waLink ?? '#') ?>" target="_blank"
            class="mt-8 inline-flex items-center justify-center gap-3 bg-whatsapp-green text-white rounded-lg px-8 py-3 font-semibold hover:bg-opacity-90 transition-all duration-300 shadow-sm hover:shadow-lg hover:shadow-green-500/30">
  
        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" viewBox="0 0 24 24" fill="currentColor">
        <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.198.297-.767.967-.94 1.165-.173.198-.347.223-.644.074-.297-.149-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.297-.347.446-.52.149-.173.198-.297.298-.495.099-.198.05-.371-.025-.52-.075-.148-.669-1.611-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.371-.272.297-1.04 1.016-1.04 2.479s1.065 2.876 1.213 3.074c.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.718 2.006-1.41.248-.692.248-1.285.173-1.41-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.896a9.825 9.825 0 012.893 6.994c-.003 5.45-4.438 9.884-9.887 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.475-8.413"/>
        </svg>
        <span>Contactar por WhatsApp</span>
        </a>

          <a href="vender.php" class="mt-8 block text-sm text-accent-blue font-semibold hover:underline">Vender otro vehículo</a>
        </div>
      </div>
    <?php else: ?>
      <div class="max-w-7xl mx-auto px-6 lg:px-8 grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12">
        <div class="lg:col-span-7">
          <?php if (!empty($errors)): ?>
            <div class="mb-6 bg-red-50 border-l-4 border-red-400 text-red-700 rounded-r-lg p-4 text-sm flex items-start gap-3">
              <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 flex-shrink-0 mt-0.5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd" /></svg>
              <div>
                <p class="font-bold mb-1">Por favor, corrige los siguientes errores:</p>
                <ul class="list-disc list-inside">
                  <?php foreach($errors as $e) echo "<li>".htmlspecialchars($e)."</li>"; ?>
                </ul>
              </div>
            </div>
          <?php endif; ?>

          <form method="post" class="bg-white rounded-xl border border-border-light shadow-sm p-8 space-y-8">
            <div class="space-y-6">
              <h2 class="text-xl font-bold flex items-center gap-3 text-primary-text">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-accent-blue" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                Datos del Vehículo
              </h2>
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-5">
                <div>
                  <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Marca *</label>
                  <input name="brand" required class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Ej: Chevrolet">
                </div>
                <div>
                  <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Modelo *</label>
                  <input name="model" required class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Ej: Tahoe">
                </div>
                <div>
                  <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Versión</label>
                  <input name="version" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Ej: LT">
                </div>
                <div>
                  <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Año *</label>
                  <input name="year" type="number" min="1950" max="2100" required class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Ej: 2017">
                </div>
                <div>
                  <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Kilometraje *</label>
                  <input name="km" type="number" min="0" required class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Ej: 105,000">
                </div>
                <div>
                  <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Color</label>
                  <input name="color" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Ej: Blanco">
                </div>
              </div>
            </div>

            <div class="space-y-6 pt-6 border-t border-border-light">
              <h2 class="text-xl font-bold flex items-center gap-3 text-primary-text">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-accent-blue" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" /></svg>
                Tus Datos de Contacto
              </h2>
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-5">
                <div>
                  <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Nombre *</label>
                  <input name="name" required class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Tu nombre completo">
                </div>
                <div>
                  <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Teléfono (WhatsApp) *</label>
                  <input name="phone" required class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Ej: 55 1234 5678">
                </div>
              </div>
            </div>

            <div class="pt-6 border-t border-border-light">
              <button class="w-full bg-accent-blue text-white rounded-lg py-3 font-semibold hover:bg-opacity-90 transition-all duration-300 flex items-center justify-center gap-2 shadow-sm hover:shadow-lg hover:shadow-accent-blue/30">
                Solicitar Valuación
              </button>
              <p class="text-xs text-secondary-text mt-4 text-center">Al enviar, prepararemos tu información para que la mandes por WhatsApp a uno de nuestros valuadores expertos.</p>
            </div>
          </form>
        </div>

        <aside class="lg:col-span-5">
          <div class="sticky top-8 space-y-6">
            <div class="bg-white border border-border-light rounded-xl p-6 shadow-sm">
              <h3 class="text-xl font-bold text-primary-text mb-4">¿Por qué vender con Maxitoys?</h3>
              <ul class="space-y-5 text-secondary-text">
                <li class="flex items-start gap-4">
                  <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 flex-shrink-0 text-accent-blue" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" /></svg>
                  <div>
                    <span class="font-semibold text-primary-text">Oferta Justa y Rápida</span>
                    <p class="text-sm">Nuestros expertos valúan tu auto con base en el mercado actual para darte la mejor oferta.</p>
                  </div>
                </li>
                <li class="flex items-start gap-4">
                  <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 flex-shrink-0 text-accent-blue" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" /></svg>
                  <div>
                    <span class="font-semibold text-primary-text">Proceso 100% Seguro</span>
                    <p class="text-sm">Olvídate de los riesgos de tratar con desconocidos. Te garantizamos una transacción segura.</p>
                  </div>
                </li>
                <li class="flex items-start gap-4">
                  <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 flex-shrink-0 text-accent-blue" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" /></svg>
                  <div>
                    <span class="font-semibold text-primary-text">Sin Trámites Complicados</span>
                    <p class="text-sm">Te guiamos en todo el papeleo para que el proceso sea ágil y sencillo.</p>
                  </div>
                </li>
              </ul>
            </div>
            <div class="bg-accent-blue/5 border border-accent-blue/20 rounded-xl p-6 text-center">
              <p class="text-primary-text font-medium">"El proceso fue increíblemente rápido y me dieron un precio muy justo por mi camioneta. ¡Totalmente recomendados!"</p>
              <p class="text-sm text-secondary-text mt-2 font-semibold">- Cliente Satisfecho</p>
            </div>
          </div>
        </aside>
      </div>
    <?php endif; ?>
  </div>
</body>
</html>
