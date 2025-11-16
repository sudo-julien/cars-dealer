<?php
/**
 * partials/filters.php
 *
 * Uso:
 *   $mode = 'desktop' | 'mobile'; // define estilos/tamaños (opcional, por defecto 'desktop')
 *   $action = 'comprar.php';       // a dónde enviar el form (opcional, detecta el actual)
 *   include __DIR__.'/filters.php';
 *
 * Lee/usa estos GET si no los pasas como variables:
 *   order, q, type, price_min, price_max, mileage_max, year_from, year_to, location
 */

if (!isset($mode))   $mode   = 'desktop';
if (!isset($action)) $action = basename(parse_url($_SERVER['REQUEST_URI'] ?? 'comprar.php', PHP_URL_PATH));

// Valores por defecto desde GET
$order       = $_GET['order']       ?? ($order       ?? 'recent');
$q           = $_GET['q']           ?? ($q           ?? '');
$type        = $_GET['type']        ?? ($type        ?? '');
$price_min   = $_GET['price_min']   ?? ($price_min   ?? '');
$price_max   = $_GET['price_max']   ?? ($price_max   ?? '');
$mileage_max = $_GET['mileage_max'] ?? ($mileage_max ?? '');
$year_from   = $_GET['year_from']   ?? ($year_from   ?? '');
$year_to     = $_GET['year_to']     ?? ($year_to     ?? '');
$location    = $_GET['location']    ?? ($location    ?? '');

// Límites razonables (ajústalos a tu inventario)
$PRICE_MIN_LIMIT = 0;
$PRICE_MAX_LIMIT = 3000000; // 3M
$KM_MAX_LIMIT    = 300000;  // 300k
$YEAR_MIN        = 1980;
$YEAR_MAX        = (int)date('Y') + 1;

// ID únicos por modo (evita colisiones si incluyes dos instancias)
$SFX = $mode === 'mobile' ? '-m' : '-d';

$typesMap = [
  'sedan'=>'Sedán','pickup'=>'Pickup','suv'=>'SUV','van_minivan'=>'Van/Minivan',
  'deportivo'=>'Deportivo','hatchback'=>'Hatchback','coupe'=>'Coupé'
];

// Helper para mantener otros GET al cambiar orden (fuera del form principal)
function keep_hidden_inputs(array $keys) {
  foreach ($keys as $k) {
    if (isset($_GET[$k]) && $_GET[$k] !== '') {
      $val = htmlspecialchars($_GET[$k], ENT_QUOTES, 'UTF-8');
      echo "<input type='hidden' name='{$k}' value='{$val}'>";
    }
  }
}
?>
<!-- Start: Filters <?= htmlspecialchars($mode) ?> -->
<form action="<?= htmlspecialchars($action) ?>" method="get" class="space-y-6">

    <input type="hidden" name="order" value="<?= htmlspecialchars($order) ?>">

    <div>
        <label for="q<?= $SFX ?>" class="block text-sm font-semibold mb-2 text-secondary-text">Buscar por palabra</label>
        <input id="q<?= $SFX ?>" name="q" value="<?= htmlspecialchars($q) ?>"
               class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Marca, modelo, versión...">
    </div>

    <div>
        <div class="block text-sm font-semibold mb-2 text-secondary-text">Tipo de vehículo</div>
        <div class="flex flex-wrap gap-2">
            <?php
            // Opción "Todos"
            $checked = $type==='' ? 'checked' : '';
            echo "
                <label class='cursor-pointer'>
                    <input type='radio' name='type' value='' class='peer sr-only' {$checked}>
                    <span class='inline-flex items-center justify-center px-4 py-1.5 rounded-full text-sm font-semibold border
                                 border-border-light text-secondary-text
                                 peer-checked:bg-accent-blue peer-checked:text-white peer-checked:border-accent-blue
                                 hover:border-accent-blue/50 transition-colors'>
                        Todos
                    </span>
                </label>
            ";
            foreach ($typesMap as $key=>$label):
                $checked = $type===$key ? 'checked' : '';
            ?>
            <label class="cursor-pointer">
                <input type="radio" name="type" value="<?= $key ?>" class="peer sr-only" <?= $checked ?>>
                <span class="inline-flex items-center justify-center px-4 py-1.5 rounded-full text-sm font-semibold border
                             border-border-light text-secondary-text
                             peer-checked:bg-accent-blue peer-checked:text-white peer-checked:border-accent-blue
                             hover:border-accent-blue/50 transition-colors">
                    <?= htmlspecialchars($label) ?>
                </span>
            </label>
            <?php endforeach; ?>
        </div>
    </div>

    <div>
        <div class="flex items-end justify-between gap-3">
            <label class="block text-sm font-semibold text-secondary-text">Precio (MXN)</label>
            <div class="text-xs text-gray-400">Arrastra o escribe valores</div>
        </div>

        <div class="relative mt-3 h-2 flex items-center">
            <div class="absolute inset-x-0 h-1.5 rounded-full bg-border-light"></div>
            <div id="priceBar<?= $SFX ?>" class="absolute h-1.5 rounded-full bg-accent-blue"></div>
            
            <input type="range" id="priceMin<?= $SFX ?>" min="<?= $PRICE_MIN_LIMIT ?>" max="<?= $PRICE_MAX_LIMIT ?>" step="5000"
                   value="<?= is_numeric($price_min) ? (int)$price_min : $PRICE_MIN_LIMIT ?>"
                   class="slider-thumb absolute w-full h-2 appearance-none bg-transparent pointer-events-auto">
            <input type="range" id="priceMax<?= $SFX ?>" min="<?= $PRICE_MIN_LIMIT ?>" max="<?= $PRICE_MAX_LIMIT ?>" step="5000"
                   value="<?= is_numeric($price_max) ? (int)$price_max : $PRICE_MAX_LIMIT ?>"
                   class="slider-thumb absolute w-full h-2 appearance-none bg-transparent pointer-events-auto">
        </div>

        <div class="grid grid-cols-2 gap-3 mt-4">
            <div>
                <label for="price_min<?= $SFX ?>" class="block text-xs text-secondary-text mb-1">Mínimo</label>
                <input type="number" id="price_min<?= $SFX ?>" name="price_min" min="<?= $PRICE_MIN_LIMIT ?>" step="1000"
                       value="<?= htmlspecialchars($price_min) ?>"
                       class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="0">
            </div>
            <div>
                <label for="price_max<?= $SFX ?>" class="block text-xs text-secondary-text mb-1">Máximo</label>
                <input type="number" id="price_max<?= $SFX ?>" name="price_max" min="<?= $PRICE_MIN_LIMIT ?>" step="1000"
                       value="<?= htmlspecialchars($price_max) ?>"
                       class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="<?= number_format($PRICE_MAX_LIMIT) ?>">
            </div>
        </div>
    </div>

    <div>
        <label class="block text-sm font-semibold mb-2 text-secondary-text">Año</label>
        <div class="grid grid-cols-2 gap-3">
            <input type="number" name="year_from" id="year_from<?= $SFX ?>" min="<?= $YEAR_MIN ?>" max="<?= $YEAR_MAX ?>"
                   value="<?= htmlspecialchars($year_from) ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Desde">
            <input type="number" name="year_to" id="year_to<?= $SFX ?>" min="<?= $YEAR_MIN ?>" max="<?= $YEAR_MAX ?>"
                   value="<?= htmlspecialchars($year_to) ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Hasta">
        </div>
    </div>

    <div>
        <label for="km_max<?= $SFX ?>" class="block text-sm font-semibold mb-2 text-secondary-text">Kilometraje máx.</label>
        <input type="number" name="mileage_max" id="km_max<?= $SFX ?>" min="0" max="<?= $KM_MAX_LIMIT ?>"
               value="<?= htmlspecialchars($mileage_max) ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition mb-3" placeholder="Ej: 100,000">
        <input type="range" id="kmSlider<?= $SFX ?>" min="0" max="<?= $KM_MAX_LIMIT ?>" step="5000"
               value="<?= is_numeric($mileage_max) ? (int)$mileage_max : 0 ?>" class="slider-thumb w-full h-2 appearance-none bg-border-light rounded-full">
    </div>

    <div>
        <label for="location<?= $SFX ?>" class="block text-sm font-semibold mb-2 text-secondary-text">Ubicación</label>
        <input id="location<?= $SFX ?>" type="text" name="location" value="<?= htmlspecialchars($location) ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Ciudad / zona">
    </div>

    <div class="<?= $mode==='mobile' ? 'pt-2' : 'pt-4' ?>">
        <button class="w-full bg-accent-blue text-white rounded-lg py-2.5 font-semibold hover:bg-opacity-90 transition-all duration-300 shadow-sm hover:shadow-lg hover:shadow-accent-blue/30">
            Aplicar filtros
        </button>
        <div class="mt-3 text-center">
            <?php
                // Link limpiar conservando solamente 'order'
                $clearQs = ['order' => $order];
                $clearUrl = $action . '?' . http_build_query($clearQs);
            ?>
            <a href="<?= htmlspecialchars($clearUrl) ?>" class="inline-block text-sm text-secondary-text hover:text-accent-blue font-semibold hover:underline">Limpiar filtros</a>
        </div>
    </div>
</form>
<style>
    .slider-thumb::-webkit-slider-thumb {
        -webkit-appearance: none;
        appearance: none;
        width: 1.25rem; /* 20px */
        height: 1.25rem; /* 20px */
        background-color: #3B82F6; /* accent-blue */
        border-radius: 9999px; /* rounded-full */
        border: 2px solid white;
        cursor: pointer;
        margin-top: -7px; /* Centrar verticalmente */
        position: relative;
        z-index: 10;
    }

    .slider-thumb::-moz-range-thumb {
        width: 1.25rem;
        height: 1.25rem;
        background-color: #3B82F6;
        border-radius: 9999px;
        border: 2px solid white;
        cursor: pointer;
    }
</style>

<script>
(function(){
    const sfx = <?= json_encode($SFX) ?>;

    // Precio: sliders y inputs
    const minR = document.getElementById('priceMin'+sfx);
    const maxR = document.getElementById('priceMax'+sfx);
    const minI = document.getElementById('price_min'+sfx);
    const maxI = document.getElementById('price_max'+sfx);
    const bar  = document.getElementById('priceBar'+sfx);

    const MIN = parseInt(minR?.min || "0", 10);
    const MAX = parseInt(maxR?.max || "3000000", 10);

    function clamp(val, lo, hi){ return Math.min(hi, Math.max(lo, val)); }

    function updateBar(){
        if (!minR || !maxR || !bar) return;
        const a = Math.min(parseInt(minR.value||MIN,10), parseInt(maxR.value||MAX,10));
        const b = Math.max(parseInt(minR.value||MIN,10), parseInt(maxR.value||MAX,10));
        const left  = ((a - MIN) / (MAX - MIN)) * 100;
        const right = ((b - MIN) / (MAX - MIN)) * 100;
        bar.style.left  = left + '%';
        bar.style.right = (100 - right) + '%';
    }

    function syncFromRanges(){
        if (!minR || !maxR || !minI || !maxI) return;
        if (parseInt(minR.value,10) > parseInt(maxR.value,10)) {
            if (this === minR) maxR.value = minR.value;
            else minR.value = maxR.value;
        }
        minI.value = minR.value;
        maxI.value = maxR.value;
        updateBar();
    }

    function syncFromInputs(){
        if (!minR || !maxR || !minI || !maxI) return;
        let a = clamp(parseInt(minI.value||MIN,10), MIN, MAX);
        let b = clamp(parseInt(maxI.value||MAX,10), MIN, MAX);
        if (a > b) [a,b] = [b,a];
        minR.value = a;
        maxR.value = b;
        updateBar();
    }

    minR?.addEventListener('input', syncFromRanges);
    maxR?.addEventListener('input', syncFromRanges);
    minI?.addEventListener('change', syncFromInputs);
    maxI?.addEventListener('change', syncFromInputs);
    updateBar();

    // Kilometraje: slider ↔ input
    const kmS = document.getElementById('kmSlider'+sfx);
    const kmI = document.getElementById('km_max'+sfx);
    function syncKmFromSlider(){ if (kmI && kmS) kmI.value = kmS.value; }
    function syncKmFromInput(){ if (kmI && kmS) kmS.value = clamp(parseInt(kmI.value||0,10), parseInt(kmS.min,10), parseInt(kmS.max,10)); }
    kmS?.addEventListener('input', syncKmFromSlider);
    kmI?.addEventListener('change', syncKmFromInput);
})();
</script>