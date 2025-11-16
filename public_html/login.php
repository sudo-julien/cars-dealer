<?php
// Start: Controller Login
session_start();
require_once __DIR__ . "/php/conexion.php";

// 🔒 Muestra errores sólo en desarrollo
// ini_set('display_errors', 1); error_reporting(E_ALL);

// Si ya está logueado, redirige
if (!empty($_SESSION['user'])) {
  header("Location: /admin/index.php");
  exit;
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {
  $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $csrf = $_POST['csrf_token'] ?? '';
  if (!hash_equals($_SESSION['csrf_token'], $csrf)) {
    $error = "Token inválido. Recarga la página.";
  } else {
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';

    if ($email === '' || $pass === '') {
      $error = "Ingresa tu correo y contraseña.";
    } else {
      // Busca usuario activo (owner/admin/employee/valuator)
      $st = $pdo->prepare("SELECT id, email, password_hash, role, active FROM users WHERE email=:e LIMIT 1");
      $st->execute([':e'=>$email]);
      $u = $st->fetch();

      if (!$u || (int)$u['active'] !== 1) {
        $error = "Credenciales inválidas.";
      } else if (!password_verify($pass, $u['password_hash'])) {
        $error = "Credenciales inválidas.";
      } else {
        // ✅ Login OK: proteger sesión
        session_regenerate_id(true);
        $_SESSION['user'] = [
          'id'    => (int)$u['id'],
          'email' => $u['email'],
          'role'  => $u['role'],
        ];

        // Redirigir: owner/admin → /admin; employee/valuator → /admin (o su dashboard)
        header("Location: /admin/index.php");
        exit;
      }
    }
  }
}
// End: Controller Login
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Iniciar Sesión | Maxitoys</title>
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
</head>
<body class="bg-background-light text-primary-text antialiased">

    <div class="min-h-screen lg:grid lg:grid-cols-2">
        
        <div class="relative hidden lg:block">
            
            <img class="absolute inset-0 h-full w-full object-cover" src="https://www.maxitoys.mx/wp-content/uploads/2023/10/A7407411-2048x1366.jpg" alt="Auto de carreras en pista">
            
            <div class="absolute inset-0 bg-primary-text/70"></div> 
            <div class="relative flex flex-col justify-between p-12 h-full">
                <a href="/" class="text-2xl font-bold text-white tracking-wider">MaxiToys</a>
                <div>
                    <h2 class="text-4xl font-bold text-white leading-tight">Calidad y Confianza en Cada Vehículo.</h2>
                    <p class="mt-3 text-lg text-white">El estándar de seminuevos certificados por ANCA.</p>
                </div>
            </div>
        </div>

        <div class="relative flex items-center justify-center min-h-screen p-4 lg:p-8">
            
            <a href="/" class="absolute top-6 right-6 inline-flex items-center gap-2 rounded-lg border-2 border-accent-blue px-4 py-2 text-sm font-semibold text-accent-blue transition-all duration-300 hover:bg-accent-blue hover:text-white">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
                <span>Volver al inicio</span>
            </a>

            <main class="w-full max-w-md">
                <div class="bg-white rounded-xl border border-border-light shadow-sm p-8 sm:p-10">
                    <div class="text-center mb-8">
                        <h1 class="text-3xl font-extrabold text-primary-text">Iniciar Sesión</h1>
                        <p class="text-secondary-text mt-1">Ingresa tus credenciales para continuar.</p>
                    </div>

                    <?php if (isset($error) && $error): ?>
                    <div class="mb-5 bg-red-50 border-l-4 border-red-400 text-red-700 rounded-r-lg p-4 text-sm flex items-start gap-3">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 flex-shrink-0 mt-0.5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd" /></svg>
                        <span><?= htmlspecialchars($error) ?></span>
                    </div>
                    <?php endif; ?>

                    <form method="post" class="space-y-6">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
                        <div>
                            <label for="email" class="block text-sm font-semibold mb-2 text-secondary-text">Correo Electrónico</label>
                            <div class="relative">
                                <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                                    <svg class="h-5 w-5 text-gray-400" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor"><path d="M2.003 5.884L10 9.882l7.997-3.998A2 2 0 0016 4H4a2 2 0 00-1.997 1.884z" /><path d="M18 8.118l-8 4-8-4V14a2 2 0 002 2h12a2 2 0 002-2V8.118z" /></svg>
                                </div>
                                <input type="email" id="email" name="email" required autocomplete="username"
                                       class="w-full border-border-light rounded-lg py-2.5 pl-10 pr-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="tu@correo.com">
                            </div>
                        </div>
                        <div>
                            <label for="pwd" class="block text-sm font-semibold mb-2 text-secondary-text">Contraseña</label>
                            <div class="relative">
                                <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                                    <svg class="h-5 w-5 text-gray-400" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 1a4.5 4.5 0 00-4.5 4.5V9H5a2 2 0 00-2 2v6a2 2 0 002 2h10a2 2 0 002-2v-6a2 2 0 00-2-2h-.5V5.5A4.5 4.5 0 0010 1zm3 8V5.5a3 3 0 10-6 0V9h6z" clip-rule="evenodd" /></svg>
                                </div>
                                <input type="password" name="password" required autocomplete="current-password" id="pwd"
                                       class="w-full border-border-light rounded-lg py-2.5 pl-10 pr-12 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="••••••••">
                                <button type="button" id="togglePwd" class="absolute right-0 top-0 bottom-0 px-3 text-gray-500 hover:text-accent-blue">
                                    <svg id="icon-eye" class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor"><path d="M10 12a2 2 0 100-4 2 2 0 000 4z" /><path fill-rule="evenodd" d="M.458 10C1.732 5.943 5.522 3 10 3s8.268 2.943 9.542 7c-1.274 4.057-5.022 7-9.542 7S1.732 14.057.458 10zM14 10a4 4 0 11-8 0 4 4 0 018 0z" clip-rule="evenodd" /></svg>
                                    <svg id="icon-eye-slash" class="h-5 w-5 hidden" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M3.28 2.22a.75.75 0 00-1.06 1.06l14.5 14.5a.75.75 0 101.06-1.06l-1.745-1.745a10.029 10.029 0 003.3-4.38c-1.28-4.05-5.02-7-9.542-7A9.975 9.975 0 004.546 5.28L3.28 2.22zM7.752 6.69l1.442 1.442a2.5 2.5 0 013.11 3.11l1.442 1.442a4 4 0 10-5.994-5.994z" clip-rule="evenodd" /><path d="M10 12.5a2.5 2.5 0 01-2.5-2.5 1 1 0 00-1-1h-.5a3.5 3.5 0 003.5 3.5v.5a1 1 0 001 1h.5a3.5 3.5 0 00-3.5-3.5h-.5a1 1 0 00-1 1v.5a2.5 2.5 0 01-2.5-2.5 1 1 0 00-1-1h-.5a3.5 3.5 0 003.5 3.5v.5a1 1 0 001 1h.5a3.5 3.5 0 00-3.5-3.5h-.5a1 1 0 00-1 1v.5z" /></svg>
                                </button>
                            </div>
                        </div>
                        <button class="w-full bg-accent-blue text-white rounded-lg py-3 font-semibold hover:bg-opacity-90 transition-all duration-300 text-base shadow-sm hover:shadow-lg hover:shadow-accent-blue/30">
                            Iniciar sesión
                        </button>
                    </form>
                </div>
            </main>
        </div>
    </div>

    <script>
        // Script para mostrar/ocultar contraseña (sin cambios)
        const btnToggle = document.getElementById('togglePwd');
        const inputPwd = document.getElementById('pwd');
        const iconEye = document.getElementById('icon-eye');
        const iconEyeSlash = document.getElementById('icon-eye-slash');

        btnToggle?.addEventListener('click', () => {
            if (!inputPwd || !iconEye || !iconEyeSlash) return;

            if (inputPwd.type === 'password') {
                inputPwd.type = 'text';
                iconEye.classList.add('hidden');
                iconEyeSlash.classList.remove('hidden');
            } else {
                inputPwd.type = 'password';
                iconEye.classList.remove('hidden');
                iconEyeSlash.classList.add('hidden');
            }
        });
    </script>
</body>
</html>