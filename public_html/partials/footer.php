<?php
// Start: Footer universal (FIX sin función duplicada)
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../php/conexion.php';
require_once __DIR__ . '/../php/helpers.php'; // <- importante

// Datos desde settings (helpers.php)
$contactEmail = get_setting('contact_email', 'seminuevosmaxitoys@gmail.com');
$waDefault    = preg_replace('/\D+/', '', get_setting('whatsapp_default', '')); // 52XXXXXXXXXX

$linkFB     = get_setting('social_facebook',  '#');
$linkIG     = get_setting('social_instagram', '#');
$linkTT     = get_setting('social_tiktok',    '#');
$linkYT     = get_setting('social_youtube',   '#');
$linktree   = get_setting('linktree_url',     '#');

$addressText = get_setting('address_text', 'Ciudad de México, MX');
$hoursWeek   = get_setting('hours_week',   'Lun–Vie · 09:00–19:00');
$hoursSat    = get_setting('hours_sat',    'Sáb · 10:00–15:00');

// Helper SVG inline
if (!function_exists('inline_svg_social')) {
    function inline_svg_social(string $name) {
        $path = __DIR__ . "/../img/social/{$name}.svg";
        if (is_file($path)) {
            $svg = file_get_contents($path);
            $svg = preg_replace('/fill="[^"]*"/i', 'fill="currentColor"', $svg);
            echo $svg;
        } else {
            echo '<span class="text-xs font-bold">'.strtoupper(substr($name,0,2)).'</span>';
        }
    }
}
?>

<footer class="bg-white text-secondary-text">
    <div class="max-w-7xl mx-auto px-6 lg:px-8 py-16">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-12">

            <div class="space-y-4">
                <a href="/" class="text-2xl font-bold text-primary-text">MaxiToys</a>
                <p class="text-sm leading-relaxed max-w-xs">
                    Seminuevos seleccionados con estándares de alto desempeño. Transparencia, servicio y pasión por el automovilismo.
                </p>
                <div class="flex items-center gap-4 pt-2">
                    <a href="<?= htmlspecialchars($linkFB) ?>" target="_blank" aria-label="Facebook" class="text-secondary-text hover:text-accent-blue transition-colors">
                        <div class="w-6 h-6"><?php inline_svg_social('facebook'); ?></div>
                    </a>
                    <a href="<?= htmlspecialchars($linkIG) ?>" target="_blank" aria-label="Instagram" class="text-secondary-text hover:text-accent-blue transition-colors">
                        <div class="w-6 h-6"><?php inline_svg_social('instagram'); ?></div>
                    </a>
                    <a href="<?= htmlspecialchars($linkTT) ?>" target="_blank" aria-label="TikTok" class="text-secondary-text hover:text-accent-blue transition-colors">
                        <div class="w-6 h-6"><?php inline_svg_social('tiktok'); ?></div>
                    </a>
                    <a href="<?= htmlspecialchars($linkYT) ?>" target="_blank" aria-label="YouTube" class="text-secondary-text hover:text-accent-blue transition-colors">
                         <div class="w-6 h-6"><?php inline_svg_social('youtube'); ?></div>
                    </a>
                </div>
            </div>

            <div>
                <h3 class="text-base font-semibold text-primary-text tracking-wider">Navegación</h3>
                <ul class="mt-4 space-y-3 text-sm">
                    <li><a href="/comprar.php" class="hover:text-accent-blue hover:underline transition">Comprar un auto</a></li>
                    <li><a href="/vender.php" class="hover:text-accent-blue hover:underline transition">Vender tu auto</a></li>
                    <li><a href="/nosotros.php" class="hover:text-accent-blue hover:underline transition">Nosotros</a></li>
                    <li><a href="/contacto.php" class="hover:text-accent-blue hover:underline transition">Contacto</a></li>
                </ul>
            </div>

            <div>
                <h3 class="text-base font-semibold text-primary-text tracking-wider">Contacto Directo</h3>
                <ul class="mt-4 space-y-4 text-sm">
                    <?php if ($waDefault): ?>
                    <li class="flex items-start gap-3">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 flex-shrink-0 mt-0.5 text-accent-blue" viewBox="0 0 20 20" fill="currentColor"><path d="M2 3a1 1 0 011-1h2.153a1 1 0 01.986.836l.74 4.435a1 1 0 01-.54 1.06l-1.548.773a11.037 11.037 0 006.105 6.105l.774-1.548a1 1 0 011.059-.54l4.435.74a1 1 0 01.836.986V17a1 1 0 01-1 1h-2C7.82 18 2 12.18 2 5V3z" /></svg>
                        <a href="https://wa.me/<?= $waDefault ?>?text=Hola%20Maxitoys" target="_blank" class="hover:text-accent-blue hover:underline">+<?= $waDefault ?></a>
                    </li>
                    <?php endif; ?>
                    <li class="flex items-start gap-3">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 flex-shrink-0 mt-0.5 text-accent-blue" viewBox="0 0 20 20" fill="currentColor"><path d="M2.003 5.884L10 9.882l7.997-3.998A2 2 0 0016 4H4a2 2 0 00-1.997 1.884z" /><path d="M18 8.118l-8 4-8-4V14a2 2 0 002 2h12a2 2 0 002-2V8.118z" /></svg>
                        <a href="mailto:<?= htmlspecialchars($contactEmail) ?>" class="hover:text-accent-blue hover:underline break-words"><?= htmlspecialchars($contactEmail) ?></a>
                    </li>
                    <li class="flex items-start gap-3">
                         <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 flex-shrink-0 mt-0.5 text-accent-blue" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.05 4.05a7 7 0 119.9 9.9L10 18.9l-4.95-4.95a7 7 0 010-9.9zM10 11a2 2 0 100-4 2 2 0 000 4z" clip-rule="evenodd" /></svg>
                        <span><?= htmlspecialchars($addressText) ?></span>
                    </li>
                </ul>
            </div>
        </div>
    </div>

    <div class="bg-background-light border-t border-border-light">
        <div class="max-w-7xl mx-auto px-6 lg:px-8 py-5 flex flex-col sm:flex-row items-center justify-between gap-3 text-sm text-secondary-text">
            <div>© <span id="year"><?= date('Y') ?></span> Maxitoys. Todos los derechos reservados.</div>
            <div class="flex items-center gap-4">
                <a href="/aviso-privacidad.php" class="hover:text-primary-text hover:underline">Aviso de privacidad</a>
                <span class="opacity-50">•</span>
                <a href="/terminos.php" class="hover:text-primary-text hover:underline">Términos y condiciones</a>
            </div>
        </div>
    </div>
</footer>