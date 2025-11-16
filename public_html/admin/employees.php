<?php
// Start: Admin Employees (CRUD)
// 🔒 Sólo owner/admin
$REQUIRED_ROLES = ['owner','admin'];
require_once __DIR__ . "/../php/session_check.php";
require_once __DIR__ . "/../php/helpers.php";

$pdo  = db();
$msg  = '';
$err  = [];
$csrf = csrf_token();

/* -------------------- Helpers locales -------------------- */
function fstr($v, $max=255){ return mb_substr(trim((string)$v), 0, $max); }
function fint($v, $min=null, $max=null){
  if ($v === '' || $v === null) return null;
  $n = (int)$v;
  if ($min!==null && $n < $min) $n = $min;
  if ($max!==null && $n > $max) $n = $max;
  return $n;
}
$ROLES = ['sales'=>'Ventas','valuator'=>'Valuador'];

/* -------------------- POST: acciones -------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_check($_POST['csrf_token'] ?? '')) {
    $err[] = "CSRF inválido. Recarga la página.";
  } else {
    $do = $_POST['do'] ?? '';
    try {
      if ($do === 'save') {
        $id    = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $name  = fstr($_POST['name'] ?? '', 120);
        $role  = fstr($_POST['role'] ?? '', 20);
        $phone = only_digits($_POST['phone'] ?? '');
        $weight= fint($_POST['weight'] ?? 1, 1, 100);
        $active= isset($_POST['active']) ? 1 : 0;

        if ($name === '' || $phone === '' || !isset($ROLES[$role])) {
          throw new Exception("Nombre, teléfono y rol son obligatorios.");
        }
        if (strlen($phone) < 8 || strlen($phone) > 15) {
          throw new Exception("Teléfono inválido. Incluye código de país (ej. 52...).");
        }

        if ($id > 0) {
          $st = $pdo->prepare("UPDATE employees
              SET name=:name, role=:role, phone=:phone, weight=:weight, active=:active
              WHERE id=:id");
          $st->execute([':name'=>$name, ':role'=>$role, ':phone'=>$phone, ':weight'=>$weight, ':active'=>$active, ':id'=>$id]);
          $msg = "Empleado actualizado.";
        } else {
          $st = $pdo->prepare("INSERT INTO employees (name, role, phone, weight, active, created_at)
                               VALUES (:name,:role,:phone,:weight,:active,NOW())");
          $st->execute([':name'=>$name, ':role'=>$role, ':phone'=>$phone, ':weight'=>$weight, ':active'=>$active]);
          $msg = "Empleado creado.";
        }

      } elseif ($do === 'toggle' ) {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare("UPDATE employees SET active = 1 - active WHERE id=?")->execute([$id]);
        $msg = "Estado actualizado.";

      } elseif ($do === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM employees WHERE id=?")->execute([$id]);
        $msg = "Empleado eliminado.";
      }

    } catch (Throwable $e) {
      $err[] = $e->getMessage();
    }
  }
}

/* -------------------- Filtros de listado -------------------- */
$q     = fstr($_GET['q'] ?? '', 120);
$roleF = fstr($_GET['role'] ?? '', 20);
$actF  = isset($_GET['active']) ? (int)$_GET['active'] : -1; // -1 = todos

$where = ["1=1"];
$args  = [];

if ($q !== '') {
  $where[] = "(name LIKE :q OR phone LIKE :q)";
  $args[':q'] = "%{$q}%";
}
if ($roleF !== '' && isset($ROLES[$roleF])) {
  $where[] = "role=:r";
  $args[':r'] = $roleF;
}
if ($actF === 0 || $actF === 1) {
  $where[] = "active=:a";
  $args[':a'] = $actF;
}

$whereSql = implode(' AND ', $where);
$rows = $pdo->prepare("SELECT id, name, role, phone, weight, active, created_at
                       FROM employees
                       WHERE {$whereSql}
                       ORDER BY role ASC, active DESC, weight DESC, id ASC");
$rows->execute($args);
$employees = $rows->fetchAll(PDO::FETCH_ASSOC);

/* -------------------- Edición si id -------------------- */
$edit = null;
if (isset($_GET['id']) && ctype_digit((string)$_GET['id'])) {
  $sid = (int)$_GET['id'];
  if ($sid>0) {
    $st = $pdo->prepare("SELECT id, name, role, phone, weight, active FROM employees WHERE id=?");
    $st->execute([$sid]);
    $edit = $st->fetch(PDO::FETCH_ASSOC) ?: null;
  }
}
// End PHP header
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Empleados | Admin Maxitoys</title>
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
                        'success-green': '#16A34A',
                        'danger-red': '#DC2626',
                        'warning-yellow': '#F59E0B'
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
                <h1 class="text-3xl font-extrabold text-primary-text">Gestión de Empleados</h1>
                <p class="text-secondary-text mt-1">Administra vendedores y valuadores para la rotación de leads de WhatsApp.</p>
            </div>
            <nav class="flex items-center gap-2 flex-wrap">
                <a href="/admin/vehicles.php"  class="px-4 py-2 rounded-lg text-sm font-semibold text-secondary-text hover:bg-white transition-colors">Vehículos</a>
                <a href="/admin/employees.php" class="px-4 py-2 rounded-lg text-sm font-semibold bg-accent-blue text-white shadow-sm">Empleados</a>
                <a href="/admin/settings.php"  class="px-4 py-2 rounded-lg text-sm font-semibold text-secondary-text hover:bg-white transition-colors">Settings</a>
                <a href="/admin/leads.php"     class="px-4 py-2 rounded-lg text-sm font-semibold text-secondary-text hover:bg-white transition-colors">Leads</a>
            </nav>
        </header>

        <div class="py-6 space-y-4">
            <?php if (isset($msg) && $msg): ?>
            <div class="bg-green-100 border-l-4 border-success-green text-green-800 rounded-r-lg p-4 text-sm font-medium flex items-start gap-3">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 flex-shrink-0" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" /></svg>
                <span><?php echo htmlspecialchars($msg); ?></span>
            </div>
            <?php endif; ?>
            <?php if (isset($err) && $err): ?>
            <div class="bg-red-100 border-l-4 border-danger-red text-red-800 rounded-r-lg p-4 text-sm flex items-start gap-3">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 flex-shrink-0" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M8.257 3.099c.636-1.21 2.242-1.21 2.878 0l5.394 10.273c.636 1.21-.213 2.628-1.439 2.628H4.298c-1.226 0-2.075-1.418-1.439-2.628L8.257 3.099zM10 13a1 1 0 110-2 1 1 0 010 2zm-1-4a1 1 0 011-1h.01a1 1 0 110 2H10a1 1 0 01-1-1z" clip-rule="evenodd" /></svg>
                <div>
                    <p class="font-bold mb-1">Hubo errores:</p>
                    <ul class="list-disc list-inside space-y-1">
                        <?php foreach($err as $e) echo "<li>".htmlspecialchars($e)."</li>"; ?>
                    </ul>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <section class="mt-2 grid grid-cols-1 lg:grid-cols-3 gap-8">
            <div class="bg-white rounded-xl border border-border-light p-6 h-fit shadow-sm">
                <h2 class="text-xl font-bold border-b border-border-light pb-4 mb-6"><?= isset($edit) && $edit ? 'Editar Empleado' : 'Nuevo Empleado' ?></h2>
                <?php $v = $edit ?? ['name'=>'','role'=>'sales','phone'=>'','weight'=>1,'active'=>1]; ?>
                
                <form method="post" class="space-y-5">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf ?? '') ?>">
                    <input type="hidden" name="do" value="save">
                    <?php if (isset($edit) && $edit): ?>
                        <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
                    <?php endif; ?>

                    <div>
                        <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Nombre *</label>
                        <input name="name" value="<?= htmlspecialchars($v['name']) ?>" required class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Ej: Juan Pérez">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Rol *</label>
                        <select name="role" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition">
                            <?php if(isset($ROLES)) foreach($ROLES as $k=>$lab): ?>
                                <option value="<?= $k ?>" <?= ($v['role'] ?? '') === $k ? 'selected' : '' ?>><?= htmlspecialchars($lab) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Teléfono (WhatsApp, con país) *</label>
                        <input name="phone" value="<?= htmlspecialchars($v['phone']) ?>" required class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Ej: 525512345678">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold mb-1.5 text-secondary-text">Weight (Ponderación)</label>
                        <input type="number" name="weight" min="1" max="100" value="<?= (int)($v['weight'] ?? 1) ?>" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition">
                        <p class="text-xs text-secondary-text mt-1">A mayor peso, más turnos recibe en la rotación (1-100).</p>
                    </div>
                    <div class="flex items-center gap-2 pt-2">
                        <input type="checkbox" id="active" name="active" value="1" <?= !empty($v['active']) ? 'checked' : '' ?> class="h-4 w-4 rounded border-gray-300 text-accent-blue focus:ring-accent-blue">
                        <label for="active" class="text-sm font-semibold text-primary-text">Activo en rotación</label>
                    </div>
                    <div class="flex flex-wrap gap-3 pt-4 border-t border-border-light">
                        <button class="px-5 py-2 rounded-lg bg-accent-blue text-white font-bold hover:bg-opacity-90 transition-all shadow-sm">Guardar Cambios</button>
                        <?php if (isset($edit) && $edit): ?>
                            <a href="/admin/employees.php" class="px-5 py-2 rounded-lg bg-background-light border border-border-light text-primary-text font-bold hover:bg-border-light transition-colors">Cancelar</a>
                        <?php endif; ?>
                    </div>
                </form>

                <?php if (isset($edit) && $edit): ?>
                    <div class="mt-6 border-t border-border-light pt-4 flex flex-wrap items-center gap-3">
                        <p class="text-sm font-semibold text-secondary-text mr-4">Otras acciones:</p>
                        <form method="post" class="m-0">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf ?? '') ?>">
                            <input type="hidden" name="do" value="toggle">
                            <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
                            <button class="px-4 py-2 text-xs rounded-lg font-semibold transition-colors <?= $v['active'] ? 'bg-warning-yellow/20 text-yellow-800 hover:bg-warning-yellow/30' : 'bg-success-green/20 text-green-800 hover:bg-success-green/30' ?>">
                                <?= $v['active'] ? 'Desactivar' : 'Activar' ?>
                            </button>
                        </form>
                        <form method="post" onsubmit="return confirm('¿Eliminar empleado? Esta acción no se puede deshacer.')" class="m-0">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf ?? '') ?>">
                            <input type="hidden" name="do" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
                            <button class="px-4 py-2 text-xs rounded-lg bg-danger-red/10 text-danger-red font-semibold hover:bg-danger-red hover:text-white transition-colors">Eliminar</button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>

            <div class="lg:col-span-2 bg-white rounded-xl border border-border-light p-6 shadow-sm">
                <form class="pb-6 border-b border-border-light">
                    <h3 class="text-lg font-bold mb-4">Filtrar Empleados</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 items-end">
                        <input type="text" name="q" value="<?= htmlspecialchars($q ?? '') ?>" class="sm:col-span-2 lg:col-span-4 w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition" placeholder="Buscar por nombre o teléfono...">
                        <select name="role" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition">
                            <option value="">Todos los roles</option>
                            <?php if(isset($ROLES)) foreach($ROLES as $k=>$lab): ?>
                                <option value="<?= $k ?>" <?= ($roleF ?? '') === $k ? 'selected' : '' ?>><?= htmlspecialchars($lab) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select name="active" class="w-full border-border-light rounded-lg py-2.5 px-3 bg-background-light focus:ring-2 focus:ring-accent-blue/50 focus:border-accent-blue transition">
                            <option value="-1" <?= ($actF ?? -1) === -1 ? 'selected' : '' ?>>Todos (activos/inactivos)</option>
                            <option value="1"  <?= ($actF ?? -1) === 1 ? 'selected' : '' ?>>Solo activos</option>
                            <option value="0"  <?= ($actF ?? -1) === 0 ? 'selected' : '' ?>>Solo inactivos</option>
                        </select>
                        <div class="sm:col-span-2 flex gap-2">
                            <button class="px-4 py-2 rounded-lg bg-accent-blue text-white font-semibold text-sm hover:bg-opacity-90 transition-all w-full sm:w-auto">Aplicar</button>
                            <a href="/admin/employees.php" class="px-4 py-2 rounded-lg bg-background-light border border-border-light text-primary-text font-semibold text-sm hover:bg-border-light transition-colors w-full sm:w-auto text-center">Limpiar</a>
                        </div>
                    </div>
                </form>

                <div class="mt-6 overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-background-light">
                            <tr class="text-left text-secondary-text">
                                <th class="p-4 font-semibold uppercase tracking-wider">ID</th>
                                <th class="p-4 font-semibold uppercase tracking-wider">Nombre</th>
                                <th class="p-4 font-semibold uppercase tracking-wider">Rol</th>
                                <th class="p-4 font-semibold uppercase tracking-wider">Teléfono</th>
                                <th class="p-4 font-semibold uppercase tracking-wider text-center">Weight</th>
                                <th class="p-4 font-semibold uppercase tracking-wider">Estado</th>
                                <th class="p-4 font-semibold uppercase tracking-wider">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border-light">
                            <?php if (!isset($employees) || !$employees): ?>
                                <tr><td colspan="7" class="p-6 text-center text-secondary-text">No se encontraron empleados.</td></tr>
                            <?php else: foreach($employees as $e): ?>
                                <tr class="hover:bg-background-light transition-colors">
                                    <td class="p-4 font-mono text-secondary-text"><?= (int)$e['id'] ?></td>
                                    <td class="p-4">
                                        <a href="/admin/employees.php?id=<?= (int)$e['id'] ?>" class="font-bold text-accent-blue hover:underline">
                                            <?= htmlspecialchars($e['name']) ?>
                                        </a>
                                    </td>
                                    <td class="p-4">
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold leading-none <?= $e['role']==='sales' ? 'bg-blue-100 text-accent-blue' : 'bg-green-100 text-green-800' ?>">
                                            <?= htmlspecialchars($ROLES[$e['role']] ?? $e['role']) ?>
                                        </span>
                                    </td>
                                    <td class="p-4 font-medium">+<?= htmlspecialchars($e['phone'] ?? '') ?></td>
                                    <td class="p-4 font-medium text-center"><?= (int)$e['weight'] ?></td>
                                    <td class="p-4">
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold leading-none <?= $e['active'] ? 'bg-green-100 text-green-800' : 'bg-gray-200 text-gray-700' ?>">
                                            <?= $e['active'] ? 'Activo' : 'Inactivo' ?>
                                        </span>
                                    </td>
                                    <td class="p-4">
                                        <a href="/admin/employees.php?id=<?= (int)$e['id'] ?>" class="px-4 py-2 rounded-md bg-white border border-border-light hover:bg-background-light text-xs font-bold transition-colors">Editar</a>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </main>
</body>
</html>