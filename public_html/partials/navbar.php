<?php
// Navbar — MaxiToys (drawer derecha + fixes de estado y accesibilidad)
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../php/conexion.php';
require_once __DIR__ . '/../php/helpers.php';

$logoMain = get_setting('logo_main', '/img/logo.png');

$linkFB = get_setting('social_facebook',  '#');
$linkIG = get_setting('social_instagram', '#');
// Solo FB e IG (quitamos TikTok y YouTube)

$isLogged = !empty($_SESSION['user']);
$role     = $isLogged ? ($_SESSION['user']['role'] ?? '') : '';
$canAdmin = in_array($role, ['owner','admin']);

$current = basename(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)) ?: 'index.php';

if (!function_exists('navItem_maxi')) {
  function navItem_maxi(string $href, string $label, string $target, string $current) {
    $is = ($current === $target);
    $base = 'relative group text-[15px] lg:text-base tracking-wide transition-colors duration-300';
    $color = $is ? 'text-accent-blue font-semibold' : 'text-secondary-text hover:text-accent-blue';
    $underlineWidth = $is ? 'w-full' : 'w-0 group-hover:w-full';
    echo '<a href="'.$href.'" class="'.$base.' '.$color.'">';
    echo '<span>'.$label.'</span>';
    echo '<span class="pointer-events-none absolute -bottom-2 left-0 h-0.5 bg-accent-blue '.$underlineWidth.' transition-all duration-300"></span>';
    echo '</a>';
  }
}
?>
<nav class="bg-white shadow-sm sticky top-0 z-[100]">
    <style>
        /* Contenedor principal para los botones. Usa Flexbox para alinearlos. */
        .nav-buttons-mobile {
            display: flex;
            width: 100%;
            gap: 12px; /* Espacio entre botones */
        }

        /* Estilo base y compartido para AMBOS botones. */
        .btn-mobile-nav {
            flex: 1; /* ¡La clave! Hace que ambos botones ocupen el mismo espacio */
            padding: 12px 10px;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 600;
            text-align: center;
            text-decoration: none;
            cursor: pointer;
            transition: all 0.3s ease;
            border: 2px solid transparent;
        }

        /* Botón PRINCIPAL (más llamativo) */
        .btn-mobile-nav.btn-primary {
            background-color: #0056b3; /* Azul fuerte (tu preferencia) */
            color: #ffffff;
            border-color: #0056b3;
        }

        .btn-mobile-nav.btn-primary:hover {
            background-color: #004494;
            border-color: #004494;
        }

        /* Botón SECUNDARIO (contorno) */
        .btn-mobile-nav.btn-secondary {
            background-color: #ffffff;
            color: #0056b3;
            border-color: #dee2e6;
        }

        .btn-mobile-nav.btn-secondary:hover {
            background-color: #f8f9fa;
            border-color: #0056b3;
            color: #004494;
        }
    </style>
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="min-h-[76px] flex items-center justify-between">

            <a href="/index.php" class="flex items-center shrink-0">
                <img src="<?= htmlspecialchars($logoMain) ?>" alt="Maxitoys" class="h-12 w-auto">
            </a>

            <div class="hidden md:flex items-center gap-8 xl:gap-12 font-medium">
                <?php navItem_maxi('/comprar.php',  'Comprar un auto', 'comprar.php',  $current); ?>
                <?php navItem_maxi('/vender.php',   'Vender tu auto',  'vender.php',   $current); ?>
                <?php navItem_maxi('/nosotros.php', 'Nosotros',        'nosotros.php', $current); ?>
                <?php navItem_maxi('/contacto.php', 'Contacto',        'contacto.php', $current); ?>
            </div>

            <div class="hidden md:flex items-center gap-4">
                <a href="<?= htmlspecialchars($linkFB) ?>" target="_blank" rel="noopener" aria-label="Facebook" class="text-secondary-text hover:text-accent-blue transition-colors">
                    <img src="https://www.svgrepo.com/show/508815/facebook.svg" class="w-5 h-5" alt="Facebook" loading="lazy" referrerpolicy="no-referrer">
                </a>
                <a href="<?= htmlspecialchars($linkIG) ?>" target="_blank" rel="noopener" aria-label="Instagram" class="text-secondary-text hover:text-accent-blue transition-colors">
                    <img src="https://www.svgrepo.com/show/424911/instagram-logo-facebook-2.svg" class="w-5 h-5" alt="Instagram" loading="lazy" referrerpolicy="no-referrer">
                </a>
                <div class="w-px h-6 bg-border-light mx-1.5"></div>
                <div class="relative">
                    <button id="userBtn" class="p-2 rounded-full text-secondary-text hover:text-accent-blue hover:bg-background-light transition-colors"
                            aria-haspopup="menu" aria-expanded="false" aria-controls="userMenu">
                        <svg viewBox="0 0 24 24" class="w-6 h-6" fill="currentColor" aria-hidden="true"><path d="M12 12a5 5 0 1 0-5-5 5 5 0 0 0 5 5Zm0 2c-5 0-9 2.5-9 5.5V22h18v-2.5C21 16.5 17 14 12 14Z"/></svg>
                    </button>
                    <div id="userMenu" class="hidden absolute right-0 mt-2 w-48 rounded-xl bg-white shadow-lg ring-1 ring-black/5 overflow-hidden z-[120]">
                        <?php if ($isLogged): ?>
                            <?php if ($canAdmin): ?>
                                <a href="/admin/index.php" class="block px-4 py-2.5 text-sm text-primary-text hover:bg-background-light">Panel de Administrador</a>
                            <?php endif; ?>
                            <a href="/logout.php" class="block px-4 py-2.5 text-sm text-primary-text hover:bg-background-light">Cerrar Sesión</a>
                        <?php else: ?>
                            <a href="/login.php" class="block px-4 py-2.5 text-sm text-primary-text hover:bg-background-light">Iniciar Sesión</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <button id="menuBtn" class="md:hidden p-2 rounded-lg text-primary-text hover:bg-background-light"
                    aria-label="Abrir menú" aria-controls="mobileDrawer" aria-expanded="false">
                <svg class="w-7 h-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7h16M4 12h16M4 17h16"/>
                </svg>
            </button>
        </div>
    </div>

    <div id="navOverlay" class="fixed inset-0 z-[90] hidden bg-black/40 backdrop-blur-sm opacity-0 transition-opacity duration-300"></div>
    <div id="mobileDrawer"
         class="fixed top-0 bottom-0 right-0 z-[100] w-full max-w-sm md:hidden bg-white text-primary-text rounded-l-2xl shadow-2xl
                translate-x-full transition-transform duration-300 ease-in-out"
         role="dialog" aria-modal="true" aria-hidden="true">
        <div class="p-5 flex flex-col h-full overflow-y-auto">
            <div class="flex items-center justify-between">
                <img src="<?= htmlspecialchars($logoMain) ?>" alt="Maxitoys" class="h-10 w-auto">
                <button id="closeBtn" class="p-2 rounded-lg text-primary-text hover:bg-background-light" aria-label="Cerrar menú">
                    <svg class="w-7 h-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <nav class="mt-8 grid gap-2 text-lg font-semibold">
                <?php $linkCls = fn($t) => 'flex items-center px-4 py-3 rounded-xl '.($current===$t ? 'bg-accent-blue/10 text-accent-blue' : 'text-secondary-text hover:bg-background-light hover:text-primary-text'); ?>
                <a href="/comprar.php"  class="<?= $linkCls('comprar.php') ?>">Comprar un auto</a>
                <a href="/vender.php"   class="<?= $linkCls('vender.php') ?>">Vender tu auto</a>
                <a href="/nosotros.php" class="<?= $linkCls('nosotros.php') ?>">Nosotros</a>
                <a href="/contacto.php" class="<?= $linkCls('contacto.php') ?>">Contacto</a>
            </nav>

            <div class="mt-8 px-4">
                <p class="text-sm font-medium text-secondary-text">Síguenos en redes</p>
                <div class="mt-3 flex items-center gap-5">
                    <a href="<?= htmlspecialchars($linkFB) ?>" target="_blank" rel="noopener" aria-label="Facebook" class="text-secondary-text hover:text-accent-blue transition-colors">
                        <img src="https://www.svgrepo.com/show/508815/facebook.svg" class="w-6 h-6" alt="Facebook" loading="lazy" referrerpolicy="no-referrer">
                    </a>
                    <a href="<?= htmlspecialchars($linkIG) ?>" target="_blank" rel="noopener" aria-label="Instagram" class="text-secondary-text hover:text-accent-blue transition-colors">
                        <img src="https://www.svgrepo.com/show/424911/instagram-logo-facebook-2.svg" class="w-6 h-6" alt="Instagram" loading="lazy" referrerpolicy="no-referrer">
                    </a>
                </div>
            </div>

            <div class="flex-grow"></div>

            <div class="sticky bottom-0 bg-white pt-4" style="margin-left: -20px; margin-right: -20px; padding-left: 20px; padding-right: 20px; padding-bottom: calc(env(safe-area-inset-bottom, 0px) + 20px); border-top: 1px solid #E2E8F0;">
                <?php if ($isLogged): ?>
                    <div class="grid grid-cols-1 gap-3">
                        <?php if ($canAdmin): ?>
                            <a href="/admin/index.php" class="w-full text-center px-4 py-3 rounded-xl bg-accent-blue text-white font-semibold shadow-sm hover:bg-opacity-95 transition">Panel</a>
                        <?php endif; ?>
                        <a href="/logout.php" class="w-full text-center px-4 py-3 rounded-xl bg-background-light text-primary-text font-semibold hover:bg-border-light transition">Cerrar Sesión</a>
                    </div>
                <?php else: ?>
                    <div class="nav-buttons-mobile">
                        <a href="/login.php" class="btn-mobile-nav btn-secondary">Ingresar</a>
                        <a href="/vender.php" class="btn-mobile-nav btn-primary">Vender tu auto</a>
                    </div>
                    <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<script>
// ===== Drawer móvil (derecha) + Overlay + accesibilidad (JS puro) =====
(function () {
    const btn = document.getElementById('menuBtn');
    const close = document.getElementById('closeBtn');
    const drw = document.getElementById('mobileDrawer');
    const ovl = document.getElementById('navOverlay');
    const userBtn = document.getElementById('userBtn');
    const userMenu = document.getElementById('userMenu');

    if (!btn || !drw || !ovl) return;

    let lastFocus = null;
    const focusablesSelector = 'a, button, input, select, textarea, [tabindex]:not([tabindex="-1"])';
    let untrap = function(){};

    function trapFocus(container) {
        const nodes = container.querySelectorAll(focusablesSelector);
        if (!nodes.length) return function(){};
        const first = nodes[0];
        const last = nodes[nodes.length - 1];
        function handler(e) {
            if (e.key !== 'Tab') return;
            if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
            else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
        }
        container.addEventListener('keydown', handler);
        return function(){ container.removeEventListener('keydown', handler); };
    }

    function openDrawer() {
        lastFocus = document.activeElement;
        ovl.classList.remove('hidden');
        requestAnimationFrame(function(){
            ovl.classList.remove('opacity-0');
            drw.classList.remove('translate-x-full');
            drw.setAttribute('aria-hidden', 'false');
            btn.setAttribute('aria-expanded', 'true');
            document.body.style.overflow = 'hidden';
        });
        const focusTarget = close || drw;
        if (focusTarget && typeof focusTarget.focus === 'function') {
            try { focusTarget.focus({ preventScroll: true }); } catch(_) { focusTarget.focus(); }
        }
        untrap = trapFocus(drw);
        if (userMenu) userMenu.classList.add('hidden');
        if (userBtn) userBtn.setAttribute('aria-expanded','false');
    }

    function closeDrawer(instant) {
        untrap();
        drw.setAttribute('aria-hidden', 'true');
        btn.setAttribute('aria-expanded', 'false');
        document.body.style.overflow = '';

        if (instant) {
            drw.classList.add('translate-x-full');
            ovl.classList.add('hidden');
            ovl.classList.add('opacity-0');
        } else {
            drw.classList.add('translate-x-full');
            ovl.classList.add('opacity-0');
            setTimeout(function(){ ovl.classList.add('hidden'); }, 300);
        }
        if (lastFocus && typeof lastFocus.focus === 'function') { try { lastFocus.focus(); } catch(_) {} }
    }

    btn.addEventListener('click', openDrawer);
    if (close) close.addEventListener('click', function(){ closeDrawer(false); });
    ovl.addEventListener('click', function(){ closeDrawer(false); });
    document.addEventListener('keydown', function(e){ if (e.key === 'Escape' && drw.getAttribute('aria-hidden') === 'false') closeDrawer(false); });

    const mql = window.matchMedia('(min-width: 768px)');
    function handleBreakpoint() { if (mql.matches) closeDrawer(true); }
    mql.addEventListener('change', handleBreakpoint);
})();

// ===== Menú de usuario (dropdown) =====
(function () {
    const btn = document.getElementById('userBtn');
    const menu = document.getElementById('userMenu');
    if (!btn || !menu) return;

    function closeAll() {
        menu.classList.add('hidden');
        btn.setAttribute('aria-expanded','false');
    }

    function toggle(e) {
        e.stopPropagation();
        const isOpen = !menu.classList.contains('hidden');
        closeAll();
        if (!isOpen) {
            menu.classList.remove('hidden');
            btn.setAttribute('aria-expanded','true');
        }
    }

    btn.addEventListener('click', toggle);
    document.addEventListener('click', function(e){
        if (!menu.contains(e.target) && !btn.contains(e.target)) closeAll();
    });
    document.addEventListener('keydown', function(e){ if (e.key === 'Escape') closeAll(); });
})();
</script>