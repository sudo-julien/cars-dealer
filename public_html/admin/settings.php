<?php
// Start: Admin Settings
// 🔒 Solo owner/admin
$REQUIRED_ROLES = ['owner','admin'];
require_once __DIR__ . "/../php/session_check.php";
require_once __DIR__ . "/../php/helpers.php";

$pdo  = db();
$msgs = [];
$errs = [];
$csrf = csrf_token();

/* -------------------- Utils -------------------- */
function sget(string $k, string $def=''): string {
  return get_setting($k, $def) ?? $def;
}
function sset_many(array $pairs): void {
  foreach ($pairs as $k=>$v) { set_setting($k, (string)$v); }
}
function ensure_site_dir(): array {
  $abs = __DIR__ . "/../uploads/site";
  $web = "/uploads/site";
  if (!is_dir($abs)) @mkdir($abs, 0775, true);
  return [$abs,$web];
}
function validate_img(array $f): ?string {
  if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return "Error al subir archivo.";
  if (($f['size'] ?? 0) > 5*1024*1024) return "Máximo 5MB.";
  $fi = new finfo(FILEINFO_MIME_TYPE);
  $mime = $fi->file($f['tmp_name']);
  $allow = ['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp','image/svg+xml'=>'svg'];
  if (!isset($allow[$mime])) return "Formato no permitido (PNG/JPG/WEBP/SVG).";
  return null;
}

/* -------------------- POST -------------------- */
if ($_SERVER['REQUEST_METHOD']==='POST') {
  if (!csrf_check($_POST['csrf_token'] ?? '')) {
    $errs[] = "CSRF inválido. Recarga la página.";
  } else {
    $do = $_POST['do'] ?? '';
    try {
      if ($do==='save_social') {
        sset_many([
          'social_facebook'  => trim($_POST['social_facebook'] ?? ''),
          'social_instagram' => trim($_POST['social_instagram'] ?? ''),
          'social_tiktok'    => trim($_POST['social_tiktok'] ?? ''),
          'social_youtube'   => trim($_POST['social_youtube'] ?? ''),
          'linktree_url'     => trim($_POST['linktree_url'] ?? ''),
        ]);
        $msgs[] = "Redes sociales actualizadas.";
      }
      elseif ($do==='save_contact') {
        // Horarios como JSON compacto
        $hours = [
          'mon'=>trim($_POST['h_mon'] ?? ''), 'tue'=>trim($_POST['h_tue'] ?? ''), 'wed'=>trim($_POST['h_wed'] ?? ''),
          'thu'=>trim($_POST['h_thu'] ?? ''), 'fri'=>trim($_POST['h_fri'] ?? ''), 'sat'=>trim($_POST['h_sat'] ?? ''),
          'sun'=>trim($_POST['h_sun'] ?? ''),
        ];
        sset_many([
          'company_name'   => trim($_POST['company_name'] ?? ''),
          'contact_email'  => trim($_POST['contact_email'] ?? ''),
          'contact_phone'  => only_digits($_POST['contact_phone'] ?? ''),
          'address_line'   => trim($_POST['address_line'] ?? ''),
          'address_city'   => trim($_POST['address_city'] ?? ''),
          'address_state'  => trim($_POST['address_state'] ?? ''),
          'address_zip'    => trim($_POST['address_zip'] ?? ''),
          'address_country'=> trim($_POST['address_country'] ?? ''),
          'map_link'       => trim($_POST['map_link'] ?? ''),     // URL a Google Maps
          'map_embed'      => trim($_POST['map_embed'] ?? ''),    // <iframe> opcional
          'hours_json'     => json_encode($hours, JSON_UNESCAPED_UNICODE),
        ]);
        $msgs[] = "Contacto & ubicación actualizados.";
      }
      elseif ($do==='save_whatsapp') {
        $enabled = isset($_POST['whatsapp_rotation_enabled']) ? '1' : '0';
        sset_many([
          'whatsapp_default'          => only_digits($_POST['whatsapp_default'] ?? ''),
          'whatsapp_rotation_enabled' => $enabled,
        ]);
        $msgs[] = "WhatsApp & rotación actualizados.";
      }
      elseif ($do==='save_branding') {
        [$abs,$web] = ensure_site_dir();
        // Logo
        if (!empty($_FILES['logo_main']['name'])) {
          if ($e = validate_img($_FILES['logo_main'])) $errs[]=$e; else {
            $ext = strtolower(pathinfo($_FILES['logo_main']['name'], PATHINFO_EXTENSION) ?: 'png');
            $name = "logo_main.".$ext;
            $dest = $abs."/".$name;
            if (move_uploaded_file($_FILES['logo_main']['tmp_name'], $dest)) {
              set_setting('logo_main', $web.'/'.$name);
              $msgs[] = "Logo actualizado.";
            } else $errs[]="No se pudo guardar el logo.";
          }
        }
        // Imagen cuadrada Nosotros
        if (!empty($_FILES['about_img_square']['name'])) {
          if ($e = validate_img($_FILES['about_img_square'])) $errs[]=$e; else {
            $ext = strtolower(pathinfo($_FILES['about_img_square']['name'], PATHINFO_EXTENSION) ?: 'jpg');
            $name = "about_square.".$ext;
            $dest = $abs."/".$name;
            if (move_uploaded_file($_FILES['about_img_square']['tmp_name'], $dest)) {
              set_setting('about_img_square', $web.'/'.$name);
              $msgs[] = "Imagen cuadrada (Nosotros) actualizada.";
            } else $errs[]="No se pudo guardar la imagen cuadrada.";
          }
        }
        // Imagen vertical móvil Nosotros
        if (!empty($_FILES['about_img_vertical']['name'])) {
          if ($e = validate_img($_FILES['about_img_vertical'])) $errs[]=$e; else {
            $ext = strtolower(pathinfo($_FILES['about_img_vertical']['name'], PATHINFO_EXTENSION) ?: 'jpg');
            $name = "about_vertical.".$ext;
            $dest = $abs."/".$name;
            if (move_uploaded_file($_FILES['about_img_vertical']['tmp_name'], $dest)) {
              set_setting('about_img_vertical', $web.'/'.$name);
              $msgs[] = "Imagen vertical (Nosotros) actualizada.";
            } else $errs[]="No se pudo guardar la imagen vertical.";
          }
        }
      }
    } catch (Throwable $e) {
      $errs[] = $e->getMessage();
    }
  }
}

/* -------------------- Cargar valores -------------------- */
$vals = [
  // Social
  'social_facebook'  => sget('social_facebook'),
  'social_instagram' => sget('social_instagram'),
  'social_tiktok'    => sget('social_tiktok'),
  'social_youtube'   => sget('social_youtube'),
  'linktree_url'     => sget('linktree_url'),
  // Contacto
  'company_name'     => sget('company_name','Maxitoys'),
  'contact_email'    => sget('contact_email','contacto@maxitoys.com'),
  'contact_phone'    => sget('contact_phone',''),
  'address_line'     => sget('address_line',''),
  'address_city'     => sget('address_city',''),
  'address_state'    => sget('address_state',''),
  'address_zip'      => sget('address_zip',''),
  'address_country'  => sget('address_country','México'),
  'map_link'         => sget('map_link',''),
  'map_embed'        => sget('map_embed',''),
  'hours_json'       => sget('hours_json',''),
  // WhatsApp
  'whatsapp_default'          => sget('whatsapp_default',''),
  'whatsapp_rotation_enabled' => sget('whatsapp_rotation_enabled','0'),
  // Branding
  'logo_main'         => sget('logo_main','/img/logo.png'),
  'about_img_square'  => sget('about_img_square',''),
  'about_img_vertical'=> sget('about_img_vertical',''),
];

// Horarios a inputs
$hours = ['mon'=>'','tue'=>'','wed'=>'','thu'=>'','fri'=>'','sat'=>'','sun'=>''];
if ($vals['hours_json']) {
  $tmp = json_decode($vals['hours_json'], true);
  if (is_array($tmp)) $hours = array_merge($hours, $tmp);
}
// End: PHP header
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Settings | Admin Maxitoys</title>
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
                <h1 class="text-3xl font-extrabold text-primary-text">Configuración General</h1>
                <p class="text-secondary-text mt-1">Selecciona una pestaña para editar una categoría específica.</p>
            </div>
            <nav class="flex items-center gap-2 flex-wrap">
                <a href="/admin/vehicles.php"  class="px-4 py-2 rounded-lg text-sm font-semibold text-secondary-text hover:bg-white transition-colors">Vehículos</a>
                <a href="/admin/employees.php" class="px-4 py-2 rounded-lg text-sm font-semibold text-secondary-text hover:bg-white transition-colors">Empleados</a>
                <a href="/admin/settings.php"  class="px-4 py-2 rounded-lg text-sm font-semibold bg-accent-blue text-white shadow-sm">Settings</a>
                <a href="/admin/leads.php"     class="px-4 py-2 rounded-lg text-sm font-semibold text-secondary-text hover:bg-white transition-colors">Leads</a>
            </nav>
        </header>

        <div class="mt-8 border-b border-border-light">
            <nav class="-mb-px flex space-x-6" aria-label="Tabs">
                <button data-tab="general" class="tab-button whitespace-nowrap py-4 px-1 border-b-2 font-semibold text-sm border-accent-blue text-accent-blue">
                    General y Ubicación
                </button>
                <button data-tab="social" class="tab-button whitespace-nowrap py-4 px-1 border-b-2 font-semibold text-sm border-transparent text-secondary-text hover:text-primary-text hover:border-gray-300">
                    Redes Sociales
                </button>
                <button data-tab="whatsapp" class="tab-button whitespace-nowrap py-4 px-1 border-b-2 font-semibold text-sm border-transparent text-secondary-text hover:text-primary-text hover:border-gray-300">
                    WhatsApp y Rotación
                </button>
                <button data-tab="branding" class="tab-button whitespace-nowrap py-4 px-1 border-b-2 font-semibold text-sm border-transparent text-secondary-text hover:text-primary-text hover:border-gray-300">
                    Branding
                </button>
            </nav>
        </div>

        <div class="mt-8">
            <div class="pb-6 space-y-4">
                <?php if (isset($msgs) && $msgs): ?>
                <div class="bg-green-100 border-l-4 border-success-green text-green-800 rounded-r-lg p-4 text-sm font-medium flex items-start gap-3">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 flex-shrink-0" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" /></svg>
                    <div><?php foreach($msgs as $m) echo "<div>".htmlspecialchars($m)."</div>"; ?></div>
                </div>
                <?php endif; ?>
                <?php if (isset($errs) && $errs): ?>
                <div class="bg-red-100 border-l-4 border-danger-red text-red-800 rounded-r-lg p-4 text-sm flex items-start gap-3">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 flex-shrink-0" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M8.257 3.099c.636-1.21 2.242-1.21 2.878 0l5.394 10.273c.636 1.21-.213 2.628-1.439 2.628H4.298c-1.226 0-2.075-1.418-1.439-2.628L8.257 3.099zM10 13a1 1 0 110-2 1 1 0 010 2zm-1-4a1 1 0 011-1h.01a1 1 0 110 2H10a1 1 0 01-1-1z" clip-rule="evenodd" /></svg>
                    <div><?php foreach($errs as $e) echo "<div>".htmlspecialchars($e)."</div>"; ?></div>
                </div>
                <?php endif; ?>
            </div>

            <div id="panel-general" class="tab-panel bg-white rounded-xl shadow-sm border border-border-light p-6">
                <h2 class="text-xl font-bold flex items-center gap-3 text-primary-text"><svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-accent-blue" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" /></svg>Contacto y Ubicación</h2>
                <form method="post" class="space-y-6 mt-6 border-t border-border-light pt-6">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf ?? '') ?>">
                    <input type="hidden" name="do" value="save_contact">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                        <div>
                            <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Nombre de la empresa</label>
                            <input name="company_name" value="<?= htmlspecialchars($vals['company_name'] ?? '') ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Email de contacto</label>
                            <input name="contact_email" type="email" value="<?= htmlspecialchars($vals['contact_email'] ?? '') ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition">
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Teléfono (para mostrar)</label>
                        <input name="contact_phone" value="<?= htmlspecialchars($vals['contact_phone'] ?? '') ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="52XXXXXXXXXX">
                    </div>
                    <div class="pt-4 border-t border-border-light space-y-6">
                        <div>
                            <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Dirección Completa</label>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                               <input name="address_line" value="<?= htmlspecialchars($vals['address_line'] ?? '') ?>" class="sm:col-span-2 w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Calle y número">
                               <input name="address_city" value="<?= htmlspecialchars($vals['address_city'] ?? '') ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Ciudad">
                               <input name="address_state" value="<?= htmlspecialchars($vals['address_state'] ?? '') ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Estado">
                               <input name="address_zip" value="<?= htmlspecialchars($vals['address_zip'] ?? '') ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="CP">
                               <input name="address_country" value="<?= htmlspecialchars($vals['address_country'] ?? '') ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="País">
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Link de Google Maps</label>
                            <input name="map_link" value="<?= htmlspecialchars($vals['map_link'] ?? '') ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="URL completa de Google Maps">
                        </div>
                        <div>
                           <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Embed de Google Maps (iframe)</label>
                           <textarea name="map_embed" rows="3" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder='<iframe src="..."></iframe>'><?= htmlspecialchars($vals['map_embed'] ?? '') ?></textarea>
                        </div>
                        <div>
                           <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Horarios (texto libre)</label>
                           <div class="grid grid-cols-2 md:grid-cols-4 gap-2">
                              <input name="h_mon" value="<?= htmlspecialchars($hours['mon'] ?? '') ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Lunes">
                              <input name="h_tue" value="<?= htmlspecialchars($hours['tue'] ?? '') ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Martes">
                              <input name="h_wed" value="<?= htmlspecialchars($hours['wed'] ?? '') ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Miércoles">
                              <input name="h_thu" value="<?= htmlspecialchars($hours['thu'] ?? '') ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Jueves">
                              <input name="h_fri" value="<?= htmlspecialchars($hours['fri'] ?? '') ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Viernes">
                              <input name="h_sat" value="<?= htmlspecialchars($hours['sat'] ?? '') ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Sábado">
                              <input name="h_sun" value="<?= htmlspecialchars($hours['sun'] ?? '') ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Domingo">
                           </div>
                        </div>
                    </div>
                    <div class="pt-5 border-t border-border-light mt-6">
                        <button class="w-full sm:w-auto px-6 py-3 rounded-lg bg-accent-blue text-white font-semibold hover:bg-opacity-90 transition-colors shadow-sm">Guardar Cambios</button>
                    </div>
                </form>
            </div>
            
            <div id="panel-social" class="tab-panel bg-white rounded-xl shadow-sm border border-border-light p-6 hidden">
                <h2 class="text-xl font-bold flex items-center gap-3 text-primary-text"><svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-accent-blue" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>Redes Sociales</h2>
                <form method="post" class="space-y-6 mt-6 border-t border-border-light pt-6">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf ?? '') ?>">
                    <input type="hidden" name="do" value="save_social">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                        <div>
                           <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Facebook</label>
                           <input name="social_facebook" value="<?= htmlspecialchars($vals['social_facebook'] ?? '') ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="URL de Facebook">
                       </div>
                       <div>
                           <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Instagram</label>
                           <input name="social_instagram" value="<?= htmlspecialchars($vals['social_instagram'] ?? '') ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="URL de Instagram">
                       </div>
                       <div>
                           <label class="block text-sm font-semibold mb-1.5 text-secondary-text">TikTok</label>
                           <input name="social_tiktok" value="<?= htmlspecialchars($vals['social_tiktok'] ?? '') ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="URL de TikTok">
                       </div>
                       <div>
                           <label class="block text-sm font-semibold mb-1.5 text-secondary-text">YouTube</label>
                           <input name="social_youtube" value="<?= htmlspecialchars($vals['social_youtube'] ?? '') ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="URL de YouTube">
                       </div>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Linktree (o similar)</label>
                        <input name="linktree_url" value="<?= htmlspecialchars($vals['linktree_url'] ?? '') ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="URL de Linktree">
                    </div>
                    <div class="pt-5 border-t border-border-light mt-6">
                        <button class="w-full sm:w-auto px-6 py-3 rounded-lg bg-accent-blue text-white font-semibold hover:bg-opacity-90 transition-colors shadow-sm">Guardar Redes Sociales</button>
                    </div>
                </form>
            </div>

            <div id="panel-whatsapp" class="tab-panel bg-white rounded-xl shadow-sm border border-border-light p-6 hidden">
                <h2 class="text-xl font-bold flex items-center gap-3 text-primary-text">
                    <svg class="h-6 w-6 text-whatsapp-green" viewBox="0 0 24 24" aria-hidden="true">
                    <path fill="currentColor" d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/>
                     </svg>
                WhatsApp y Rotación
                </h2>
                <form method="post" class="space-y-6 mt-6 border-t border-border-light pt-6">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf ?? '') ?>">
                    <input type="hidden" name="do" value="save_whatsapp">
                    <div>
                        <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Teléfono por defecto (fallback)</label>
                        <input name="whatsapp_default" value="<?= htmlspecialchars($vals['whatsapp_default'] ?? '') ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="52XXXXXXXXXX">
                        <p class="text-xs text-secondary-text mt-1">Se usa si la rotación está desactivada.</p>
                    </div>
                    <div class="flex items-center gap-3 pt-2">
                        <input type="checkbox" id="wh_rot" name="whatsapp_rotation_enabled" value="1" <?= ($vals['whatsapp_rotation_enabled'] ?? '') ==='1'?'checked':'' ?> class="h-4 w-4 rounded border-gray-300 text-accent-blue focus:ring-accent-blue">
                        <label for="wh_rot" class="text-sm font-semibold text-primary-text">Activar rotación de leads</label>
                    </div>
                    <div class="pt-5 border-t border-border-light mt-6 flex flex-wrap gap-2">
                        <button class="w-full sm:w-auto px-6 py-3 rounded-lg bg-accent-blue text-white font-semibold hover:bg-opacity-90 transition-colors shadow-sm">Guardar WhatsApp</button>
                        <a href="/admin/employees.php" class="px-5 py-3 rounded-lg bg-background-light border border-border-light text-primary-text font-semibold hover:bg-border-light transition-colors text-sm">Gestionar Empleados</a>
                    </div>
                </form>
            </div>

            <div id="panel-branding" class="tab-panel bg-white rounded-xl shadow-sm border border-border-light p-6 hidden">
                 <h2 class="text-xl font-bold flex items-center gap-3 text-primary-text"><svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-accent-blue" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 5a1 1 0 011-1h14a1 1 0 011 1v2a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM4 13a1 1 0 011-1h6a1 1 0 011 1v6a1 1 0 01-1 1H5a1 1 0 01-1-1v-6zM16 13a1 1 0 011-1h2a1 1 0 011 1v6a1 1 0 01-1 1h-2a1 1 0 01-1-1v-6z" /></svg>Branding e Imágenes</h2>
                <form method="post" enctype="multipart/form-data" class="space-y-8 mt-6 border-t border-border-light pt-6">
                   <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf ?? '') ?>">
                   <input type="hidden" name="do" value="save_branding">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-8">
                        <div class="space-y-2">
                            <label class="block text-sm font-semibold text-secondary-text">Logo principal</label>
                            <div class="border rounded-xl p-3 bg-background-light flex items-center justify-center min-h-[80px]">
                                <img src="<?= htmlspecialchars($vals['logo_main'] ?? '') ?>" alt="Logo actual" class="max-h-16 object-contain">
                            </div>
                            <input type="file" name="logo_main" accept="image/*" class="text-sm w-full file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-accent-blue/10 file:text-accent-blue hover:file:bg-accent-blue/20 cursor-pointer">
                            <p class="text-xs text-secondary-text">PNG/JPG/WEBP/SVG · máx 5MB.</p>
                        </div>
                        <div class="space-y-2">
                            <label class="block text-sm font-semibold text-secondary-text">Imagen cuadrada (Nosotros)</label>
                            <div class="border rounded-xl p-3 bg-background-light">
                                <?php if (!empty($vals['about_img_square'])): ?>
                                    <img src="<?= htmlspecialchars($vals['about_img_square']) ?>" class="w-full aspect-square object-cover rounded-lg">
                                <?php else: ?>
                                    <div class="text-xs text-secondary-text text-center aspect-square flex items-center justify-center">No hay imagen.</div>
                                <?php endif; ?>
                            </div>
                            <input type="file" name="about_img_square" accept="image/*" class="text-sm w-full file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-accent-blue/10 file:text-accent-blue hover:file:bg-accent-blue/20 cursor-pointer">
                        </div>
                        <div class="space-y-2">
                            <label class="block text-sm font-semibold text-secondary-text">Imagen vertical (Nosotros)</label>
                            <div class="border rounded-xl p-3 bg-background-light">
                                <?php if (!empty($vals['about_img_vertical'])): ?>
                                    <img src="<?= htmlspecialchars($vals['about_img_vertical']) ?>" class="w-full aspect-[9/16] object-cover rounded-lg">
                                <?php else: ?>
                                    <div class="text-xs text-secondary-text text-center aspect-[9/16] flex items-center justify-center">No hay imagen.</div>
                                <?php endif; ?>
                            </div>
                            <input type="file" name="about_img_vertical" accept="image/*" class="text-sm w-full file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-accent-blue/10 file:text-accent-blue hover:file:bg-accent-blue/20 cursor-pointer">
                        </div>
                    </div>
                    <div class="pt-5 border-t border-border-light mt-6">
                        <button class="w-full sm:w-auto px-6 py-3 rounded-lg bg-accent-blue text-white font-semibold hover:bg-opacity-90 transition-colors shadow-sm">Guardar Branding</button>
                    </div>
                </form>
            </div>
        </div>
    </main>

    <script>
        // Lógica de Tabs (sin cambios)
        document.addEventListener('DOMContentLoaded', function () {
            const tabs = document.querySelectorAll('.tab-button');
            const panels = document.querySelectorAll('.tab-panel');
            const activeTabClasses = ['border-accent-blue', 'text-accent-blue'];
            const inactiveTabClasses = ['border-transparent', 'text-secondary-text', 'hover:text-primary-text', 'hover:border-gray-300'];

            tabs.forEach(tab => {
                tab.addEventListener('click', () => {
                    const targetPanelId = 'panel-' + tab.getAttribute('data-tab');
                    
                    tabs.forEach(t => {
                        t.classList.remove(...activeTabClasses);
                        t.classList.add(...inactiveTabClasses);
                    });
                    tab.classList.add(...activeTabClasses);
                    tab.classList.remove(...inactiveTabClasses);

                    panels.forEach(panel => {
                        panel.classList.toggle('hidden', panel.id !== targetPanelId);
                    });
                });
            });
        });
    </script>
</body>
</html>