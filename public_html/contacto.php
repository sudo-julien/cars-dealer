<?php
// Start: Controller Contacto
require_once __DIR__ . "/php/conexion.php";

// Helper para leer settings
function setting(PDO $pdo, string $key, $default='') {
  try {
    $st = $pdo->prepare("SELECT svalue FROM settings WHERE skey=:k LIMIT 1");
    $st->execute([':k'=>$key]);
    $row = $st->fetch();
    return $row ? trim($row['svalue']) : $default;
  } catch (Throwable $e) {
    return $default;
  }
}

$contactEmail = setting($pdo, 'contact_email', 'seminuevosmaxitoys@gmail.com');
$waDefault    = preg_replace('/\D+/', '', setting($pdo, 'whatsapp_default', ''));
$linkTikTok   = setting($pdo, 'social_tiktok',    '#');
$linkIG       = setting($pdo, 'social_instagram', '#');
$linkFB       = setting($pdo, 'social_facebook',  '#');
$linkYT       = setting($pdo, 'social_youtube',   '#');

$success = false;
$errors  = [];

// Procesar envío del formulario (ejemplo simple: envío por mail)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $name  = trim($_POST['name'] ?? '');
  $email = trim($_POST['email'] ?? '');
  $msg   = trim($_POST['message'] ?? '');

  if ($name==='' || $email==='' || $msg==='') {
    $errors[] = "Todos los campos son obligatorios.";
  } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = "El correo no es válido.";
  }

  if (!$errors) {
    $to      = $contactEmail;
    $subject = "Nuevo mensaje desde Contacto Maxitoys";
    $body    = "De: $name <$email>\n\n$msg";
    $headers = "From: noreply@{$_SERVER['HTTP_HOST']}\r\nReply-To: $email\r\n";

    if (@mail($to, $subject, $body, $headers)) {
      $success = true;
    } else {
      $errors[] = "No se pudo enviar el correo. Intenta más tarde.";
    }
  }
}
// End: Controller Contacto
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Contacto | Maxitoys Seminuevos</title>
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
        <div class="max-w-7xl mx-auto px-6 lg:px-8 py-16 text-center">
            <h1 class="text-4xl sm:text-5xl font-extrabold tracking-tight text-primary-text">Contáctanos</h1>
            <p class="text-lg text-secondary-text mt-4 max-w-3xl mx-auto">¿Tienes preguntas o comentarios? Estamos aquí para ayudarte. Completa el formulario o contáctanos directamente.</p>
        </div>
    </section>

    <div class="max-w-7xl mx-auto px-6 lg:px-8 py-12 md:py-16 grid grid-cols-1 lg:grid-cols-5 gap-12 items-start">
        
        <div class="lg:col-span-3 bg-white rounded-xl border border-border-light p-8 sm:p-10 shadow-sm">
            <h2 class="text-3xl font-bold mb-8 text-primary-text">Escríbenos un Mensaje</h2>

            <?php if (isset($errors) && $errors): ?>
            <div class="mb-6 bg-red-50 border-l-4 border-red-400 text-red-700 rounded-r-lg p-4 text-sm flex items-start gap-4">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 flex-shrink-0 mt-0.5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd" /></svg>
                <div>
                    <p class="font-bold mb-1">Hubo algunos errores:</p>
                    <ul class="list-disc list-inside">
                        <?php foreach($errors as $e) echo "<li>".htmlspecialchars($e)."</li>"; ?>
                    </ul>
                </div>
            </div>
            <?php endif; ?>

            <?php if (isset($success) && $success): ?>
            <div class="mb-6 bg-green-50 border-l-4 border-green-400 text-green-700 rounded-r-lg p-4 text-sm flex items-start gap-4">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 flex-shrink-0 mt-0.5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" /></svg>
                <p class="font-bold">¡Tu mensaje ha sido enviado con éxito! Te responderemos a la brevedad.</p>
            </div>
            <?php endif; ?>

            <form method="post" class="space-y-6">
                <div>
                    <label for="name" class="block text-sm font-semibold mb-2 text-secondary-text">Nombre Completo</label>
                    <input type="text" id="name" name="name" required class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition duration-150">
                </div>
                <div>
                    <label for="email" class="block text-sm font-semibold mb-2 text-secondary-text">Correo electrónico</label>
                    <input type="email" id="email" name="email" required class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition duration-150">
                </div>
                <div>
                    <label for="message" class="block text-sm font-semibold mb-2 text-secondary-text">Mensaje</label>
                    <textarea name="message" id="message" rows="5" required class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition duration-150"></textarea>
                </div>
                <button class="w-full bg-accent-blue text-white rounded-lg py-3 font-semibold hover:bg-opacity-90 transition-all duration-300 text-base shadow-sm hover:shadow-lg hover:shadow-accent-blue/30">
                    Enviar Mensaje
                </button>
            </form>
        </div>

        <div class="lg:col-span-2 space-y-10 lg:mt-2">
            <div>
                <h3 class="text-2xl font-bold mb-6 text-primary-text">Nuestros Canales</h3>
                <div class="space-y-6">
                    <div class="flex items-start gap-4">
                        <div class="flex-shrink-0 w-12 h-12 flex items-center justify-center rounded-lg bg-accent-blue/10 text-accent-blue">
                             <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" /></svg>
                        </div>
                        <div>
                            <p class="text-sm text-secondary-text">Correo Electrónico</p>
                            <a href="mailto:<?= htmlspecialchars($contactEmail ?? 'default@email.com') ?>" class="font-semibold text-lg text-primary-text hover:text-accent-blue">
                                <?= htmlspecialchars($contactEmail ?? 'ventas@maxitoys.com') ?>
                            </a>
                        </div>
                    </div>
                     <?php if (isset($waDefault) && $waDefault): ?>
                    <div class="flex items-start gap-4">
                         <div class="flex-shrink-0 w-12 h-12 flex items-center justify-center rounded-lg bg-accent-blue/10 text-accent-blue">
                             <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" /></svg>
                        </div>
                        <div>
                            <p class="text-sm text-secondary-text">Teléfono y WhatsApp</p>
                            <a href="https://wa.me/<?= $waDefault ?>" target="_blank" class="font-semibold text-lg text-primary-text hover:text-accent-blue">+<?= $waDefault ?></a>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <div>
                <h3 class="text-2xl font-bold mb-6 text-primary-text">Síguenos en Redes</h3>
                <div class="flex gap-4">
                    <a href="<?= htmlspecialchars($linkFB ?? '#') ?>" target="_blank" class="w-12 h-12 flex items-center justify-center rounded-lg bg-white border border-border-light text-secondary-text hover:bg-accent-blue hover:text-white hover:border-accent-blue transition-all duration-300 shadow-sm">
                        <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 24 24"><path fill-rule="evenodd" d="M22 12c0-5.523-4.477-10-10-10S2 6.477 2 12c0 4.991 3.657 9.128 8.438 9.878v-6.987h-2.54V12h2.54V9.797c0-2.506 1.492-3.89 3.777-3.89 1.094 0 2.238.195 2.238.195v2.46h-1.26c-1.243 0-1.63.771-1.63 1.562V12h2.773l-.443 2.89h-2.33v6.988C18.343 21.128 22 16.991 22 12z" clip-rule="evenodd" /></svg>
                    </a>
                    <a href="<?= htmlspecialchars($linkIG ?? '#') ?>" target="_blank" class="w-12 h-12 flex items-center justify-center rounded-lg bg-white border border-border-light text-secondary-text hover:bg-accent-blue hover:text-white hover:border-accent-blue transition-all duration-300 shadow-sm">
                        <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 24 24"><path fill-rule="evenodd" d="M12.315 2c2.43 0 2.784.013 3.808.06 1.064.049 1.791.218 2.427.465a4.902 4.902 0 011.772 1.153 4.902 4.902 0 011.153 1.772c.247.636.416 1.363.465 2.427.048 1.024.06 1.378.06 3.808s-.012 2.784-.06 3.808c-.049 1.064-.218 1.791-.465 2.427a4.902 4.902 0 01-1.153 1.772 4.902 4.902 0 01-1.772 1.153c-.636.247-1.363.416-2.427.465-1.024.048-1.378.06-3.808.06s-2.784-.012-3.808-.06c-1.064-.049-1.791-.218-2.427-.465a4.902 4.902 0 01-1.772-1.153 4.902 4.902 0 01-1.153-1.772c-.247-.636-.416-1.363-.465-2.427-.048-1.024-.06-1.378-.06-3.808s.012-2.784.06-3.808c.049-1.064.218-1.791.465-2.427a4.902 4.902 0 011.153-1.772A4.902 4.902 0 016.08 2.525c.636-.247 1.363-.416 2.427-.465C9.53 2.013 9.884 2 12.315 2zM12 7a5 5 0 100 10 5 5 0 000-10zm0 8a3 3 0 110-6 3 3 0 010 6zm5.456-9.083a1.44 1.44 0 100 2.88 1.44 1.44 0 000-2.88z" clip-rule="evenodd" /></svg>
                    </a>
                </div>
            </div>
        </div>
    </div>
</body>
</html>