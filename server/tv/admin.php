<?php
// MuGa TV · panel para generar códigos de activación.
declare(strict_types=1);
require __DIR__ . '/lib.php';

session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS'])]);
session_start();
header('Cache-Control: no-store');

if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
$csrf = $_SESSION['csrf'];
$hash = setting('admin_hash');
$msg = '';
$newCode = null;

function check_csrf(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Sesión vencida. Recarga la página.');
    }
}

$action = (string)($_POST['action'] ?? '');

// 1) Primera vez: crear la contraseña del panel.
if ($hash === null && $action === 'setup') {
    check_csrf();
    $p1 = (string)($_POST['p1'] ?? '');
    $p2 = (string)($_POST['p2'] ?? '');
    if (strlen($p1) < 8) $msg = 'La contraseña debe tener al menos 8 caracteres.';
    elseif ($p1 !== $p2) $msg = 'Las dos contraseñas no son iguales.';
    else {
        set_setting('admin_hash', password_hash($p1, PASSWORD_DEFAULT));
        $hash = setting('admin_hash');
        session_regenerate_id(true);
        $_SESSION['admin'] = true;
    }
}

// 2) Entrar / salir.
if ($action === 'login' && $hash !== null) {
    check_csrf();
    if (too_many_fails()) $msg = 'Demasiados intentos. Espera una hora.';
    elseif (password_verify((string)($_POST['p'] ?? ''), $hash)) {
        session_regenerate_id(true);
        $_SESSION['admin'] = true;
    } else {
        record_fail();
        $msg = 'Contraseña incorrecta.';
    }
}
if ($action === 'logout') {
    check_csrf();
    $_SESSION = [];
    session_destroy();
    header('Location: admin.php');
    exit;
}

$logged = !empty($_SESSION['admin']);

// 3) Acciones del panel.
if ($logged && $action !== '' && !in_array($action, ['login', 'setup'], true)) {
    check_csrf();
    $pdo = db();
    if ($action === 'create' || $action === 'renew') {
        if ($action === 'renew') {
            $st = $pdo->prepare('SELECT label, server, user, pass FROM codes WHERE code = ?');
            $st->execute([(string)($_POST['code'] ?? '')]);
            $src = $st->fetch() ?: [];
        } else {
            $src = [
                'label' => trim((string)($_POST['label'] ?? '')),
                'server' => rtrim(trim((string)($_POST['server'] ?? '')), '/'),
                'user' => trim((string)($_POST['user'] ?? '')),
                'pass' => trim((string)($_POST['pass'] ?? '')),
            ];
        }
        if (($src['server'] ?? '') === '' || ($src['user'] ?? '') === '' || ($src['pass'] ?? '') === '') {
            $msg = 'Falta el servidor, el usuario o la contraseña.';
        } elseif (!preg_match('#^https?://#i', $src['server'])) {
            $msg = 'El servidor debe empezar con http:// o https:// (y llevar el puerto, por ejemplo :2087).';
        } else {
            $newCode = new_code();
            $pdo->prepare('INSERT INTO codes (code, label, server, user, pass, created, expires) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$newCode, $src['label'] ?: 'Sin nombre', $src['server'], $src['user'], $src['pass'], time(), time() + CODE_HOURS * 3600]);
        }
    } elseif ($action === 'delete') {
        $pdo->prepare('DELETE FROM codes WHERE code = ?')->execute([(string)($_POST['code'] ?? '')]);
        $msg = 'Código borrado.';
    } elseif ($action === 'cleanup') {
        $pdo->prepare('DELETE FROM codes WHERE used_at IS NOT NULL OR expires < ?')->execute([time()]);
        $msg = 'Se borraron los códigos usados y caducados.';
    }
}

$rows = $logged ? db()->query('SELECT * FROM codes ORDER BY created DESC LIMIT 200')->fetchAll() : [];
?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>MuGa TV · Códigos</title>
<style>
  :root { --bg:#0b1220; --card:#131c2e; --line:#26324a; --text:#fff; --dim:#94a3b8; --accent:#3b82f6; --ok:#22c55e; --warn:#f59e0b; --bad:#ef4444; }
  * { box-sizing: border-box; }
  body { margin:0; background:var(--bg); color:var(--text); font:16px/1.45 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
  main { max-width:760px; margin:0 auto; padding:20px 16px 60px; }
  h1 { font-size:24px; margin:4px 0 18px; } h1 span { color:var(--accent); }
  h2 { font-size:18px; margin:28px 0 10px; }
  .card { background:var(--card); border:1px solid var(--line); border-radius:14px; padding:16px; }
  label { display:block; font-size:14px; color:var(--dim); margin:12px 0 4px; }
  input { width:100%; padding:12px; font-size:16px; border-radius:10px; border:1px solid var(--line); background:#0e1728; color:var(--text); }
  button { cursor:pointer; border:0; border-radius:10px; padding:12px 16px; font-size:16px; font-weight:600; background:var(--accent); color:#fff; }
  button.sec { background:#26324a; } button.bad { background:transparent; color:var(--bad); padding:6px 8px; }
  .row { display:flex; gap:10px; flex-wrap:wrap; align-items:center; }
  .msg { margin:12px 0; padding:12px; border-radius:10px; background:#3b1d1d; color:#fecaca; }
  .code { text-align:center; padding:22px 12px; border:2px dashed var(--ok); border-radius:14px; margin:16px 0; }
  .code b { display:block; font-size:44px; letter-spacing:6px; color:var(--ok); font-variant-numeric:tabular-nums; }
  .code small { color:var(--dim); }
  .item { padding:12px 0; border-top:1px solid var(--line); }
  .item:first-child { border-top:0; }
  .item .top { display:flex; justify-content:space-between; gap:10px; align-items:baseline; }
  .item .num { font-size:20px; font-weight:700; letter-spacing:2px; font-variant-numeric:tabular-nums; }
  .pill { font-size:13px; padding:2px 8px; border-radius:20px; }
  .p-ok { background:#14532d; color:#bbf7d0; } .p-used { background:#1e3a8a; color:#bfdbfe; } .p-exp { background:#3f3f46; color:#d4d4d8; }
  .dim { color:var(--dim); font-size:14px; overflow-wrap:anywhere; }
  .hint { color:var(--dim); font-size:14px; }
</style>
</head>
<body><main>
<h1>MuGa <span>TV</span> · Códigos de activación</h1>
<?php if ($msg): ?><div class="msg"><?= h($msg) ?></div><?php endif; ?>

<?php if ($hash === null): ?>
  <div class="card">
    <p>Primera vez: crea la contraseña de este panel. Solo tú la vas a usar.</p>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="setup">
      <label>Contraseña (mínimo 8 caracteres)</label><input type="password" name="p1" autocomplete="new-password" required>
      <label>Repite la contraseña</label><input type="password" name="p2" autocomplete="new-password" required>
      <p><button>Crear contraseña</button></p>
    </form>
  </div>

<?php elseif (!$logged): ?>
  <div class="card">
    <form method="post">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="login">
      <label>Contraseña del panel</label><input type="password" name="p" autocomplete="current-password" required autofocus>
      <p><button>Entrar</button></p>
    </form>
  </div>

<?php else: ?>
  <?php if ($newCode): ?>
    <div class="code">
      <small>Código para <?= h($src['label'] ?: 'Sin nombre') ?></small>
      <b><?= h(pretty_code($newCode)) ?></b>
      <small>Sirve una sola vez · caduca en <?= CODE_HOURS ?> horas.<br>En MuGa TV: Ajustes → «Activar con código».</small>
    </div>
  <?php endif; ?>

  <div class="card">
    <h2 style="margin-top:0">Nuevo código</h2>
    <form method="post" id="f">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="create">
      <label>¿Para quién es? (para que tú lo reconozcas)</label><input name="label" placeholder="Ej. Tía Lupe · TV sala" maxlength="60">
      <label>Atajo: pega el enlace de su lista (get.php o /playlist/…) y se llenan solos los datos</label>
      <input id="link" placeholder="https://servidor:puerto/get.php?username=…&password=…" autocomplete="off">
      <label>Servidor (con http:// o https:// y el puerto)</label><input name="server" id="server" placeholder="https://servidor.com:2087" required autocomplete="off">
      <label>Usuario</label><input name="user" id="user" required autocomplete="off" autocapitalize="off">
      <label>Contraseña del IPTV</label><input name="pass" id="pass" required autocomplete="off" autocapitalize="off">
      <p><button>Generar código</button></p>
    </form>
  </div>

  <h2>Códigos</h2>
  <div class="card">
    <?php if (!$rows): ?><p class="hint">Todavía no hay códigos.</p><?php endif; ?>
    <?php foreach ($rows as $r):
      $used = $r['used_at'] !== null; $exp = !$used && (int)$r['expires'] < time(); ?>
      <div class="item">
        <div class="top">
          <div><strong><?= h($r['label']) ?></strong><br><span class="num"><?= h(pretty_code($r['code'])) ?></span></div>
          <?php if ($used): ?><span class="pill p-used">Usado</span>
          <?php elseif ($exp): ?><span class="pill p-exp">Caducado</span>
          <?php else: ?><span class="pill p-ok">Sin usar</span><?php endif; ?>
        </div>
        <div class="dim">
          <?= h($r['server']) ?> · <?= h($r['user']) ?><br>
          Creado <?= date('d/m/Y H:i', (int)$r['created']) ?>
          <?php if ($used): ?> · usado <?= date('d/m/Y H:i', (int)$r['used_at']) ?><?php elseif (!$exp): ?> · caduca <?= date('d/m/Y H:i', (int)$r['expires']) ?><?php endif; ?>
        </div>
        <div class="row">
          <form method="post"><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="renew"><input type="hidden" name="code" value="<?= h($r['code']) ?>"><button class="sec">Nuevo código con estos datos</button></form>
          <form method="post" onsubmit="return confirm('¿Borrar este código?')"><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="code" value="<?= h($r['code']) ?>"><button class="bad">Borrar</button></form>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="row" style="margin-top:16px">
    <form method="post" onsubmit="return confirm('¿Borrar todos los códigos usados y caducados?')"><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="cleanup"><button class="sec">Limpiar usados y caducados</button></form>
    <form method="post"><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="logout"><button class="sec">Salir</button></form>
  </div>

  <script>
  // Al pegar el enlace de la lista, llenar servidor, usuario y contraseña.
  document.getElementById('link').addEventListener('input', function () {
    var s = this.value.trim(), m;
    if ((m = s.match(/^(https?:\/\/[^\/]+)\/.*[?&]username=([^&]+)&password=([^&\s]+)/i)) ||
        (m = s.match(/^(https?:\/\/[^\/]+)\/(?:playlist|live|movie|series)\/([^\/]+)\/([^\/\s]+)/i))) {
      document.getElementById('server').value = m[1];
      document.getElementById('user').value = decodeURIComponent(m[2]);
      document.getElementById('pass').value = decodeURIComponent(m[3]);
    }
  });
  </script>
<?php endif; ?>
</main></body>
</html>
