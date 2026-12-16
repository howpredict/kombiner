<?php
declare(strict_types=1);

@ini_set('display_errors', '0');
error_reporting(E_ALL);

/* ==========================================================================
   Фермерский рынок.66 — страница управления сайтом (PHP-версия)
   --------------------------------------------------------------------------
   Что умеет:
     • вход по паролю (пароль задаётся при первом открытии);
     • правка цен, контактов, описаний;
     • добавление и удаление карточек;
     • загрузка фото карточки (JPG, кадрируется в браузере в 1200×900);
     • сохранение прямо на сервер (data.js + images/).
   Требует PHP 7.4+ и права на запись в папку сайта.
   ========================================================================== */

$SITE       = dirname(__DIR__);        // корень сайта (папка над admin/)
$ROOT       = __DIR__;                 // папка админки
$DATA_FILE  = $SITE . '/data.js';
$CONFIG     = $ROOT . '/admin-config.php';
$IMG_DIR    = $SITE . '/images';
$THROTTLE   = $ROOT . '/.login-attempts.json';

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

if (session_status() !== PHP_SESSION_ACTIVE) {
    @ini_set('session.use_strict_mode', '1');
    @ini_set('session.cookie_httponly', '1');
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Strict',
        'secure'   => $isHttps,
        'path'     => '/',
    ]);
    session_name('fr66admin');
    session_start();
}

// сессия живёт 4 часа бездействия
$SESSION_IDLE = 4 * 3600;
if (!empty($_SESSION['fr66_admin']) && isset($_SESSION['fr66_seen'])
    && (time() - (int) $_SESSION['fr66_seen'] > $SESSION_IDLE)) {
    unset($_SESSION['fr66_admin'], $_SESSION['fr66_seen']);
}
if (!empty($_SESSION['fr66_admin'])) { $_SESSION['fr66_seen'] = time(); }

$action = $_GET['action'] ?? '';
if (!is_string($action)) { $action = ''; }

$authed = !empty($_SESSION['fr66_admin']);
$csrf   = $_SESSION['fr66_csrf'] ?? '';
if ($csrf === '') { $csrf = $_SESSION['fr66_csrf'] = bin2hex(random_bytes(16)); }
$hasConfig = is_file($CONFIG);

/* ----------------------------- helpers ---------------------------------- */

function json_out(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode((string) $raw, true);
    return is_array($data) ? $data : [];
}

function client_key(): string
{
    return hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
}

function throttle_data(string $file): array
{
    $raw = @file_get_contents($file);
    $data = $raw ? json_decode((string) $raw, true) : [];
    return is_array($data) ? $data : [];
}

/** Возвращает число минут блокировки или null, если можно пробовать. */
function throttle_check(string $file): ?int
{
    $data = throttle_data($file);
    $entry = $data[client_key()] ?? null;
    if (is_array($entry) && !empty($entry['until']) && (int) $entry['until'] > time()) {
        return (int) ceil(((int) $entry['until'] - time()) / 60);
    }
    return null;
}

function throttle_fail(string $file): void
{
    $key = client_key();
    $data = throttle_data($file);
    $now = time();
    $entry = is_array($data[$key] ?? null) ? $data[$key] : ['fails' => 0, 'first' => $now, 'until' => 0];
    if (($now - (int) ($entry['first'] ?? $now)) > 900) {
        $entry = ['fails' => 0, 'first' => $now, 'until' => 0];
    }
    $entry['fails'] = (int) ($entry['fails'] ?? 0) + 1;
    if ($entry['fails'] >= 5) { $entry['until'] = $now + 900; }
    $data[$key] = $entry;
    foreach ($data as $k => $v) {
        if (is_array($v) && !empty($v['until']) && (int) $v['until'] < $now - 3600) { unset($data[$k]); }
    }
    @file_put_contents($file, json_encode($data), LOCK_EX);
}

function throttle_clear(string $file): void
{
    $data = throttle_data($file);
    unset($data[client_key()]);
    @file_put_contents($file, json_encode($data), LOCK_EX);
}

function s($v): string
{
    if (is_bool($v)) { return $v ? '1' : ''; }
    return is_scalar($v) ? trim((string) $v) : '';
}

function price($v): ?int
{
    if ($v === null || $v === '') { return null; }
    return is_numeric($v) ? (int) round((float) $v) : null;
}

function extract_json_object(string $s): ?string
{
    $start = strpos($s, '{');
    if ($start === false) { return null; }
    $depth = 0; $inStr = false; $esc = false;
    for ($i = $start, $n = strlen($s); $i < $n; $i++) {
        $ch = $s[$i];
        if ($inStr) {
            if ($esc) { $esc = false; }
            elseif ($ch === '\\') { $esc = true; }
            elseif ($ch === '"') { $inStr = false; }
            continue;
        }
        if ($ch === '"') { $inStr = true; continue; }
        if ($ch === '{') { $depth++; }
        elseif ($ch === '}') {
            $depth--;
            if ($depth === 0) { return substr($s, $start, $i - $start + 1); }
        }
    }
    return null;
}

function read_data(string $file): ?array
{
    $raw = @file_get_contents($file);
    if ($raw === false) { return null; }
    $json = extract_json_object($raw);
    if ($json === null) { return null; }
    $data = json_decode($json, true);
    return is_array($data) ? $data : null;
}

function clean_data(array $in): ?array
{
    if (!isset($in['products']) || !is_array($in['products'])) { return null; }

    $brandIn = is_array($in['brand'] ?? null) ? $in['brand'] : [];
    $out = [
        'demoMode' => !empty($in['demoMode']),
        'brand' => [
            'name'    => s($brandIn['name'] ?? ''),
            'mark'    => s($brandIn['mark'] ?? ''),
            'tagline' => s($brandIn['tagline'] ?? ''),
            'city'    => s($brandIn['city'] ?? ''),
            'since'   => s($brandIn['since'] ?? ''),
        ],
    ];

    $contactsIn = is_array($in['contacts'] ?? null) ? $in['contacts'] : [];
    $out['contacts'] = [];
    foreach (['phone', 'phoneHref', 'telegram', 'telegramName', 'avito', 'avitoName', 'whatsapp', 'email', 'hours', 'addressNote'] as $k) {
        $v = s($contactsIn[$k] ?? '');
        if (in_array($k, ['telegram', 'avito', 'whatsapp'], true)) {
            $v = preg_match('~^https?://~i', $v) ? $v : '';
        }
        if ($k === 'phoneHref') { $v = (string) preg_replace('/[^+\d]/', '', $v); }
        if ($k === 'email' && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) { $v = ''; }
        $out['contacts'][$k] = $v;
    }

    $whIn = is_array($in['wholesale'] ?? null) ? $in['wholesale'] : [];
    $out['wholesale'] = [
        'minWeight' => max(1, (int) ($whIn['minWeight'] ?? 10)),
        'note'      => s($whIn['note'] ?? ''),
    ];

    $products = [];
    $used = [];
    foreach ($in['products'] as $p) {
        if (!is_array($p)) { continue; }
        $id = strtolower(s($p['id'] ?? ''));
        $id = (string) preg_replace('/[^a-z0-9_-]/', '', $id);
        if ($id === '') { $id = 'tovar-' . (count($products) + 1); }
        if (isset($used[$id])) { continue; }
        $used[$id] = true;

        $products[] = [
            'id'        => $id,
            'name'      => s($p['name'] ?? '') !== '' ? s($p['name']) : 'Товар',
            'short'     => s($p['short'] ?? ''),
            'desc'      => s($p['desc'] ?? ''),
            'unit'      => s($p['unit'] ?? 'кг') !== '' ? s($p['unit']) : 'кг',
            'retail'    => price($p['retail'] ?? null),
            'opt'       => price($p['opt'] ?? null),
            'badge'     => s($p['badge'] ?? ''),
            'available' => array_key_exists('available', $p) ? (bool) $p['available'] : true,
        ];
        if (!empty($p['v'])) { $products[count($products) - 1]['v'] = (int) $p['v']; }
    }
    if (!$products) { $products[] = ['id' => 'tovar-1', 'name' => 'Товар', 'short' => '', 'desc' => '', 'unit' => 'кг', 'retail' => null, 'opt' => null, 'badge' => '', 'available' => true]; }

    $out['products'] = $products;
    return $out;
}

function write_data_file(string $file, array $data): bool
{
    $header = "/* ==========================================================================\n"
        . "   ФЕРМЕРСКИЙ РЫНОК.66 — данные сайта\n"
        . "   Файл сохранён через страницу управления " . date('d.m.Y H:i') . "\n"
        . "   ========================================================================== */\n\n";
    $body = "window.SITE = " . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . ";\n";
    return @file_put_contents($file, $header . $body, LOCK_EX) !== false;
}

/* ----------------------------- API -------------------------------------- */

if ($action !== '') {
    if ($action === 'setup') {
        if ($hasConfig) { json_out(['ok' => false, 'error' => 'Пароль уже задан'], 403); }
        $in = read_json_body();
        $pw = (string) ($in['password'] ?? '');
        if (strlen($pw) < 8) { json_out(['ok' => false, 'error' => 'Пароль слишком короткий (минимум 8 знаков)'], 400); }
        $hash = password_hash($pw, PASSWORD_DEFAULT);
        $php = "<?php\nreturn ['hash' => " . var_export($hash, true) . "];\n";
        if (@file_put_contents($CONFIG, $php, LOCK_EX) === false) {
            json_out(['ok' => false, 'error' => 'Не удалось сохранить настройки — нет прав на запись'], 500);
        }
        session_regenerate_id(true);
        $_SESSION['fr66_admin'] = true;
        $_SESSION['fr66_seen'] = time();
        json_out(['ok' => true]);
    }

    if ($action === 'login') {
        if (!$hasConfig) { json_out(['ok' => false, 'error' => 'Сначала задайте пароль'], 400); }
        $wait = throttle_check($THROTTLE);
        if ($wait !== null) {
            json_out(['ok' => false, 'error' => 'Слишком много попыток входа. Попробуйте через ' . $wait . ' мин.'], 429);
        }
        $in = read_json_body();
        $pw = (string) ($in['password'] ?? '');
        $cfg = include $CONFIG;
        $hash = is_array($cfg) ? (string) ($cfg['hash'] ?? '') : '';
        if ($hash !== '' && password_verify($pw, $hash)) {
            session_regenerate_id(true);
            $_SESSION['fr66_admin'] = true;
            $_SESSION['fr66_seen'] = time();
            throttle_clear($THROTTLE);
            json_out(['ok' => true]);
        }
        throttle_fail($THROTTLE);
        usleep(400000);
        json_out(['ok' => false, 'error' => 'Неверный пароль'], 401);
    }

    if ($action === 'logout') {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], (bool) $p['secure'], (bool) $p['httponly']);
        }
        session_destroy();
        json_out(['ok' => true]);
    }

    if ($action === 'save' || $action === 'upload') {
        if (!$authed) { json_out(['ok' => false, 'error' => 'Нужно войти'], 401); }
        if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 8 * 1024 * 1024) {
            json_out(['ok' => false, 'error' => 'Слишком большой запрос'], 413);
        }
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!is_string($token) || !hash_equals($csrf, $token)) {
            json_out(['ok' => false, 'error' => 'Сессия устарела — обновите страницу'], 403);
        }

        if ($action === 'save') {
            $in = read_json_body();
            $clean = clean_data(is_array($in['data'] ?? null) ? $in['data'] : []);
            if ($clean === null) { json_out(['ok' => false, 'error' => 'Некорректные данные'], 400); }
            if (is_file($DATA_FILE)) { @copy($DATA_FILE, $SITE . '/data-backup.js'); }
            if (!write_data_file($DATA_FILE, $clean)) {
                json_out(['ok' => false, 'error' => 'Не удалось записать data.js — проверьте права на папку'], 500);
            }
            json_out(['ok' => true]);
        }

        if ($action === 'upload') {
            $in = read_json_body();
            $id = strtolower((string) ($in['id'] ?? ''));
            if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,39}$/', $id)) {
                json_out(['ok' => false, 'error' => 'Некорректный код товара'], 400);
            }
            $img = (string) ($in['image'] ?? '');
            if (!preg_match('#^data:image/jpeg;base64,#', $img)) {
                json_out(['ok' => false, 'error' => 'Фото должно быть в формате JPEG'], 400);
            }
            $b64 = substr($img, strpos($img, ',') + 1);
            $bin = base64_decode($b64, true);
            if ($bin === false || strlen($bin) < 100) {
                json_out(['ok' => false, 'error' => 'Не удалось прочитать изображение'], 400);
            }
            if (strlen($bin) > 5 * 1024 * 1024) {
                json_out(['ok' => false, 'error' => 'Файл слишком большой (максимум 5 МБ)'], 400);
            }
            $info = @getimagesizefromstring($bin);
            if (!$info || ($info[2] ?? 0) !== IMAGETYPE_JPEG) {
                json_out(['ok' => false, 'error' => 'Это не JPEG-изображение'], 400);
            }
            if (!is_dir($IMG_DIR)) { @mkdir($IMG_DIR, 0755, true); }
            $target = $IMG_DIR . '/' . $id . '.jpg';
            if (@file_put_contents($target, $bin, LOCK_EX) === false) {
                json_out(['ok' => false, 'error' => 'Не удалось сохранить фото — проверьте права на папку images'], 500);
            }
            json_out(['ok' => true, 'file' => 'images/' . $id . '.jpg']);
        }
    }

    json_out(['ok' => false, 'error' => 'Неизвестное действие'], 404);
}

/* ----------------------------- страница ---------------------------------- */

$page = 'editor';
$data = null;
$loadError = '';
if (!$hasConfig) {
    $page = 'setup';
} elseif (!$authed) {
    $page = 'login';
} else {
    $data = read_data($DATA_FILE);
    if ($data === null) {
        $loadError = 'Не удалось прочитать data.js. Файл повреждён или отсутствует.';
        $data = [
            'demoMode' => true,
            'brand' => ['name' => 'Фермерский рынок.66', 'mark' => '66', 'tagline' => '', 'city' => 'Екатеринбург', 'since' => ''],
            'contacts' => ['phone' => '', 'phoneHref' => '', 'telegram' => '', 'telegramName' => '', 'avito' => '', 'avitoName' => '', 'whatsapp' => '', 'email' => '', 'hours' => '', 'addressNote' => ''],
            'wholesale' => ['minWeight' => 10, 'note' => ''],
            'products' => [],
        ];
    }
}

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store, max-age=0');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; connect-src 'self'; frame-ancestors 'self'; base-uri 'self'; object-src 'none'");
?>
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Управление сайтом — Фермерский рынок.66</title>
<style>
  :root{
    --coal:#141110; --coal-1:#1a1614; --coal-2:#211c18;
    --bone:#ece5d9; --bone-55:rgba(236,229,217,.62); --bone-38:rgba(236,229,217,.44);
    --brass:#c6a06a; --brass-2:#e3c9a0; --brass-dim:rgba(198,160,106,.5);
    --line:rgba(236,229,217,.13); --line-soft:rgba(236,229,217,.07);
    --serif:Georgia,'PT Serif','Times New Roman',serif;
    --sans:'Segoe UI',system-ui,-apple-system,Arial,sans-serif;
    --radius:2px;
  }
  *{box-sizing:border-box}
  [hidden]{display:none !important}
  body{margin:0;background:var(--coal);color:var(--bone);font-family:var(--sans);font-size:15px;line-height:1.6}
  a{color:var(--brass);text-decoration:none}
  a:hover{color:var(--brass-2)}
  .wrap{max-width:1040px;margin:0 auto;padding:0 clamp(16px,4vw,40px)}
  header.top{padding:24px 0;border-bottom:1px solid var(--line-soft)}
  .top__inner{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap}
  .brand{display:flex;align-items:center;gap:12px;color:var(--bone)}
  .mark{width:38px;height:38px;display:grid;place-items:center;border:1px solid var(--brass-dim);
    color:var(--brass);font-family:var(--serif);font-size:16px}
  .brand__t{font-size:11px;letter-spacing:.15em;text-transform:uppercase;line-height:1.35;color:var(--bone-55)}
  h1{font-family:var(--serif);font-weight:400;font-size:clamp(26px,3.4vw,38px);line-height:1.1;margin:32px 0 8px;letter-spacing:-.01em}
  .sub{color:var(--bone-55);font-size:14px;max-width:72ch;margin:0 0 24px}
  .eyebrow{display:flex;align-items:center;gap:10px;font-size:10.5px;letter-spacing:.22em;text-transform:uppercase;
    color:var(--brass);font-weight:600;margin:32px 0 14px}
  .eyebrow::before{content:'';width:22px;height:1px;background:currentColor;opacity:.6}
  .card{background:var(--coal-1);border:1px solid var(--line-soft);border-radius:var(--radius);padding:22px;margin-bottom:14px}
  .grid{display:grid;grid-template-columns:repeat(2,1fr);gap:12px}
  .field{display:flex;flex-direction:column;gap:5px}
  .field > span{font-size:9.5px;letter-spacing:.18em;text-transform:uppercase;color:var(--bone-38)}
  input[type=text],input[type=tel],input[type=url],input[type=number],input[type=password],textarea,select{
    width:100%;padding:11px 12px;font:inherit;font-size:14.5px;color:var(--bone);
    background:var(--coal-2);border:1px solid var(--line);border-radius:2px;transition:border-color .2s
  }
  input:focus,textarea:focus,select:focus{outline:none;border-color:var(--brass)}
  textarea{resize:vertical;min-height:60px}
  .row{display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap}
  .check{display:flex;align-items:center;gap:9px;font-size:13.5px;color:var(--bone-55);cursor:pointer}
  .check input{accent-color:var(--brass);width:16px;height:16px}
  .prod__head{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:12px}
  .prod__title{font-family:var(--serif);font-size:18px;margin:0}
  .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:13px 22px;border:1px solid transparent;
    border-radius:2px;background:var(--brass);color:#171310;font-size:11px;font-weight:700;letter-spacing:.14em;
    text-transform:uppercase;cursor:pointer;transition:background .2s,color .2s,border-color .2s;white-space:nowrap}
  .btn:hover{background:var(--brass-2)}
  .btn:disabled{opacity:.5;cursor:default}
  .btn--ghost{background:transparent;color:var(--bone);border-color:rgba(236,229,217,.28)}
  .btn--ghost:hover{color:var(--brass-2);border-color:var(--brass)}
  .btn--sm{padding:9px 14px;font-size:10px}
  .btn--danger{background:transparent;color:#e08a7a;border-color:rgba(224,138,122,.35)}
  .btn--danger:hover{background:rgba(224,138,122,.1);color:#f0a898}
  .actions{position:sticky;bottom:0;z-index:5;display:flex;gap:10px;flex-wrap:wrap;align-items:center;
    padding:14px 0;margin-top:18px;background:linear-gradient(to top,var(--coal) 72%,rgba(20,17,16,0));border-top:1px solid var(--line-soft)}
  .status{font-size:12.5px;color:var(--brass-2)}
  .status--err{color:#e88}
  .hint{font-size:12.5px;color:var(--bone-38);margin:8px 0 0}
  code{background:rgba(0,0,0,.28);padding:1px 5px;border-radius:2px;font-size:12.5px;color:var(--brass-2)}
  .note{border-left:2px solid var(--brass);padding:2px 0 2px 16px;color:var(--bone-55);font-size:13.5px;margin:16px 0}
  footer{padding:24px 0 90px;font-size:11.5px;color:var(--bone-38);letter-spacing:.02em}
  .media{display:flex;gap:16px;align-items:flex-start;margin-bottom:16px;padding:14px;border:1px dashed rgba(236,229,217,.18);
    border-radius:2px;transition:border-color .2s,background .2s}
  .media.drag{border-color:var(--brass);background:rgba(198,160,106,.06)}
  .thumb{width:180px;height:135px;object-fit:cover;display:block;background:#100d0c;border:1px solid var(--line-soft);flex:0 0 180px}
  .media__side{display:flex;flex-direction:column;gap:8px;flex:1;min-width:0}
  .media__side p{margin:0;font-size:12px;color:var(--bone-38)}
  .badge-new{display:inline-block;align-self:flex-start;font-size:9.5px;letter-spacing:.14em;text-transform:uppercase;
    background:var(--brass);color:#171310;padding:3px 8px;border-radius:2px}
  .auth{max-width:420px;margin:9vh auto 0;padding:32px;border:1px solid var(--line);background:var(--coal-1)}
  .auth h1{font-size:28px;margin:0 0 6px}
  .auth p{color:var(--bone-55);font-size:13.5px;margin:0 0 18px}
  .auth .field{margin-bottom:12px}
  .auth .btn{width:100%}
  .auth__err{color:#e88;font-size:12.5px;min-height:18px;margin-top:8px}
  .dirty{font-size:11px;letter-spacing:.1em;text-transform:uppercase;color:var(--brass-2)}
  @media (max-width:640px){
    .grid{grid-template-columns:1fr}
    .actions{flex-direction:column;align-items:stretch}
    .media{flex-direction:column}
    .thumb{width:100%;height:auto;aspect-ratio:4/3;flex:none}
  }
</style>
</head>
<body>

<header class="top">
  <div class="wrap top__inner">
    <div class="brand">
      <span class="mark">66</span>
      <span class="brand__t">Фермерский рынок.66<br>Управление сайтом</span>
    </div>
    <a href="../" target="_blank" rel="noopener">Открыть сайт ↗</a>
  </div>
</header>

<?php if ($page === 'setup'): ?>
<main class="wrap">
  <div class="auth">
    <h1>Первый запуск</h1>
    <p>Задайте пароль для входа на страницу управления. Он сохранится на сервере, и больше этот шаг не появится. Пароль знаете только вы — запомните его.</p>
    <label class="field"><span>Пароль (минимум 8 знаков)</span><input id="pw1" type="password" autocomplete="new-password"></label>
    <label class="field"><span>Повторите пароль</span><input id="pw2" type="password" autocomplete="new-password"></label>
    <button class="btn" type="button" id="btnSetup">Задать пароль</button>
    <p class="auth__err" id="err"></p>
  </div>
</main>
<script>
(function(){
  var btn = document.getElementById('btnSetup');
  var err = document.getElementById('err');
  btn.addEventListener('click', function(){
    var a = document.getElementById('pw1').value, b = document.getElementById('pw2').value;
    err.textContent = '';
    if (a.length < 8) { err.textContent = 'Пароль слишком короткий — минимум 8 знаков.'; return; }
    if (a !== b) { err.textContent = 'Пароли не совпадают.'; return; }
    btn.disabled = true;
    fetch('index.php?action=setup', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({ password: a }) })
      .then(function(r){ return r.json(); })
      .then(function(j){ if (j.ok) { location.reload(); } else { err.textContent = j.error || 'Ошибка'; btn.disabled = false; } })
      .catch(function(){ err.textContent = 'Нет связи с сервером'; btn.disabled = false; });
  });
})();
</script>

<?php elseif ($page === 'login'): ?>
<main class="wrap">
  <div class="auth">
    <h1>Вход</h1>
    <p>Введите пароль, который задали при первом запуске.</p>
    <label class="field"><span>Пароль</span><input id="pw" type="password" autocomplete="current-password"></label>
    <button class="btn" type="button" id="btnLogin">Войти</button>
    <p class="auth__err" id="err"></p>
  </div>
</main>
<script>
(function(){
  var btn = document.getElementById('btnLogin');
  var err = document.getElementById('err');
  var pw = document.getElementById('pw');
  function login(){
    err.textContent = '';
    btn.disabled = true;
    fetch('index.php?action=login', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({ password: pw.value }) })
      .then(function(r){ return r.json(); })
      .then(function(j){ if (j.ok) { location.reload(); } else { err.textContent = j.error || 'Ошибка'; btn.disabled = false; pw.select(); } })
      .catch(function(){ err.textContent = 'Нет связи с сервером'; btn.disabled = false; });
  }
  btn.addEventListener('click', login);
  pw.addEventListener('keydown', function(e){ if (e.key === 'Enter') login(); });
  pw.focus();
})();
</script>

<?php else: ?>
<main class="wrap">
  <h1>Управление сайтом</h1>
  <p class="sub">
    Меняйте цены, контакты, описания и фото карточек. Нажмите <b>«Сохранить на сайт»</b> —
    изменения сразу появятся на сайте. Страница не видна посетителям.
  </p>

  <?php if ($loadError !== ''): ?>
    <p class="note" style="border-color:#e08a7a;color:#f0b0a2"><?= htmlspecialchars($loadError) ?></p>
  <?php endif; ?>

  <p class="eyebrow">Контакты</p>
  <div class="card">
    <div class="grid">
      <label class="field"><span>Телефон (как показывать)</span><input id="c_phone" type="text"></label>
      <label class="field"><span>Телефон (для звонка, только цифры и +)</span><input id="c_phoneHref" type="tel"></label>
      <label class="field"><span>Telegram — ссылка</span><input id="c_telegram" type="text"></label>
      <label class="field"><span>Telegram — как показывать</span><input id="c_telegramName" type="text"></label>
      <label class="field"><span>Авито — ссылка</span><input id="c_avito" type="text"></label>
      <label class="field"><span>Авито — как показывать</span><input id="c_avitoName" type="text"></label>
      <label class="field"><span>Часы работы</span><input id="c_hours" type="text"></label>
      <label class="field"><span>Строка про адрес</span><input id="c_addressNote" type="text"></label>
      <label class="field"><span>WhatsApp (можно пусто)</span><input id="c_whatsapp" type="text"></label>
      <label class="field"><span>E-mail (можно пусто)</span><input id="c_email" type="text"></label>
    </div>
  </div>

  <p class="eyebrow">Опт</p>
  <div class="card">
    <div class="grid">
      <label class="field"><span>Минимальный вес опта, кг</span><input id="w_minWeight" type="number" min="1" step="1"></label>
      <label class="field"><span>Пояснение про опт</span><input id="w_note" type="text"></label>
    </div>
  </div>

  <p class="eyebrow">Карточки товаров</p>
  <div id="products"></div>
  <div class="row" style="margin-bottom:10px">
    <button class="btn btn--ghost" type="button" id="btnAdd">+ Добавить карточку</button>
  </div>

  <p class="eyebrow">Вид сайта</p>
  <div class="card">
    <label class="check"><input type="checkbox" id="demoMode"> Показывать сверху плашку «демо-данные» (снимите, когда всё заполнено)</label>
  </div>

  <div class="actions">
    <button class="btn" type="button" id="btnSave">Сохранить на сайт</button>
    <button class="btn btn--ghost" type="button" id="btnExport">Скачать data.js</button>
    <button class="btn btn--ghost btn--sm" type="button" id="btnLogout">Выйти</button>
    <span class="status" id="status"></span>
    <span class="dirty" id="dirty" hidden>есть несохранённые изменения</span>
  </div>

  <footer>
    Фото автоматически кадрируются в 1200×900 (JPG) и сохраняются в папку <code>images</code>.
    Страница управления не индексируется поисковиками. Не давайте ссылку на неё посторонним.
  </footer>
</main>

<script>
window.__SITE__ = <?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
window.__CSRF__ = <?= json_encode($csrf) ?>;
</script>
<script>
(function () {
  'use strict';
  var CSRF = window.__CSRF__;
  var S = window.__SITE__ || {};
  var CONTACT_KEYS = ['phone','phoneHref','telegram','telegramName','avito','avitoName','whatsapp','email','hours','addressNote'];

  function clone(o) { return JSON.parse(JSON.stringify(o)); }
  function el(id) { return document.getElementById(id); }
  function num(v) { var n = parseFloat(String(v).replace(',', '.')); return isNaN(n) ? null : n; }

  var state = {
    demoMode: S.demoMode !== false,
    brand: clone(S.brand || {}),
    contacts: clone(S.contacts || {}),
    wholesale: clone(S.wholesale || { minWeight: 10, note: '' }),
    products: clone(S.products || [])
  };

  var pending = {};      // id -> dataURL фото, ждущего сохранения
  var thumbs = {};       // id -> img
  var dirty = false;
  var saving = false;

  function setDirty(v) {
    dirty = v;
    var d = el('dirty');
    if (d) d.hidden = !dirty;
  }
  function status(text, isError) {
    var s = el('status');
    s.textContent = text || '';
    s.style.color = isError ? '#e88' : '';
  }

  /* ---------- контакты / опт / демо ---------- */
  CONTACT_KEYS.forEach(function (k) {
    var input = el('c_' + k);
    if (!input) return;
    input.value = state.contacts[k] == null ? '' : state.contacts[k];
    input.addEventListener('input', function () { state.contacts[k] = input.value; setDirty(true); });
  });
  el('w_minWeight').value = state.wholesale.minWeight == null ? 10 : state.wholesale.minWeight;
  el('w_minWeight').addEventListener('input', function () { state.wholesale.minWeight = num(el('w_minWeight').value) || 10; setDirty(true); });
  el('w_note').value = state.wholesale.note || '';
  el('w_note').addEventListener('input', function () { state.wholesale.note = el('w_note').value; setDirty(true); });
  el('demoMode').checked = state.demoMode;
  el('demoMode').addEventListener('change', function () { state.demoMode = el('demoMode').checked; setDirty(true); });

  /* ---------- карточки ---------- */
  var wrap = el('products');

  function field(label, input) {
    var l = document.createElement('label');
    l.className = 'field';
    var s = document.createElement('span');
    s.textContent = label;
    l.appendChild(s);
    l.appendChild(input);
    return l;
  }
  function textInput(value, onInput, type, readOnly) {
    var i = document.createElement('input');
    i.type = type || 'text';
    i.value = value == null ? '' : value;
    if (readOnly) { i.readOnly = true; i.tabIndex = -1; i.title = 'Код товара менять нельзя — по нему сайт ищет фото'; }
    else i.addEventListener('input', function () { onInput(i.value); });
    return i;
  }

  function unitSelect(p) {
    var s = document.createElement('select');
    var units = ['кг', 'шт'];
    if (p.unit && units.indexOf(p.unit) === -1) units.push(p.unit);
    units.forEach(function (u) {
      var o = document.createElement('option');
      o.value = u; o.textContent = u;
      if (u === (p.unit || 'кг')) o.selected = true;
      s.appendChild(o);
    });
    s.addEventListener('change', function () { p.unit = s.value; setDirty(true); });
    return s;
  }

  function applyThumb(img, p) {
    img.onerror = function () {
      img.onerror = function () {
        img.onerror = null;
        img.src = '../images/ph-default.svg';
      };
      img.src = '../images/ph-' + p.id + '.svg';
    };
    img.src = '../images/' + encodeURIComponent(p.id) + '.jpg' + (p.v ? '?v=' + p.v : '?t=' + Date.now());
  }

  function handleFile(p, file, img) {
    if (!/^image\//.test(file.type)) {
      status('Это не картинка — нужен JPG или PNG.', true);
      return;
    }
    var reader = new FileReader();
    reader.onload = function () {
      var im = new Image();
      im.onload = function () {
        var W = 1200, H = 900;
        var c = document.createElement('canvas');
        c.width = W; c.height = H;
        var ctx = c.getContext('2d');
        var scale = Math.max(W / im.width, H / im.height);
        var dw = im.width * scale, dh = im.height * scale;
        ctx.drawImage(im, (W - dw) / 2, (H - dh) / 2, dw, dh);
        var url = c.toDataURL('image/jpeg', 0.85);
        p.v = Date.now();
        pending[p.id] = url;
        img.onerror = null;
        img.src = url;
        setDirty(true);
        status('Фото готово. Нажмите «Сохранить на сайт».');
      };
      im.onerror = function () { status('Не удалось открыть фото. Попробуйте JPG или PNG.', true); };
      im.src = reader.result;
    };
    reader.onerror = function () { status('Не удалось прочитать файл.', true); };
    reader.readAsDataURL(file);
  }

  function renderProducts() {
    wrap.innerHTML = '';
    thumbs = {};
    state.products.forEach(function (p, idx) {
      var card = document.createElement('div');
      card.className = 'card';

      var head = document.createElement('div');
      head.className = 'prod__head';
      var title = document.createElement('h2');
      title.className = 'prod__title';
      title.textContent = (idx + 1) + '. ' + (p.name || 'Товар');
      var del = document.createElement('button');
      del.className = 'btn btn--danger btn--sm';
      del.type = 'button';
      del.textContent = 'Удалить';
      del.addEventListener('click', function () {
        if (!confirm('Удалить карточку «' + (p.name || 'товар') + '» с сайта?')) return;
        delete pending[p.id];
        state.products.splice(idx, 1);
        setDirty(true);
        renderProducts();
      });
      head.appendChild(title);
      head.appendChild(del);
      card.appendChild(head);

      // фото
      var media = document.createElement('div');
      media.className = 'media';
      var img = document.createElement('img');
      img.className = 'thumb';
      img.alt = '';
      thumbs[p.id] = img;
      applyThumb(img, p);
      media.appendChild(img);

      var side = document.createElement('div');
      side.className = 'media__side';
      var lbl = document.createElement('label');
      lbl.className = 'btn btn--ghost btn--sm';
      lbl.style.alignSelf = 'flex-start';
      lbl.textContent = 'Заменить фото';
      var fileInput = document.createElement('input');
      fileInput.type = 'file';
      fileInput.accept = 'image/*';
      fileInput.hidden = true;
      lbl.appendChild(fileInput);
      fileInput.addEventListener('change', function () {
        if (fileInput.files && fileInput.files[0]) handleFile(p, fileInput.files[0], img);
        fileInput.value = '';
      });
      side.appendChild(lbl);

      var hint = document.createElement('p');
      hint.textContent = 'Перетащите фото сюда или нажмите кнопку. Кадрируется автоматически в 1200×900.';
      side.appendChild(hint);

      if (pending[p.id]) {
        var badge = document.createElement('span');
        badge.className = 'badge-new';
        badge.textContent = 'новое фото';
        side.appendChild(badge);
      }
      media.appendChild(side);

      media.addEventListener('dragover', function (e) { e.preventDefault(); media.classList.add('drag'); });
      media.addEventListener('dragleave', function () { media.classList.remove('drag'); });
      media.addEventListener('drop', function (e) {
        e.preventDefault();
        media.classList.remove('drag');
        var f = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
        if (f) handleFile(p, f, img);
      });
      card.appendChild(media);

      var grid = document.createElement('div');
      grid.className = 'grid';

      grid.appendChild(field('Название', textInput(p.name, function (v) { p.name = v; title.textContent = (idx + 1) + '. ' + (v || 'Товар'); setDirty(true); })));
      grid.appendChild(field('Код товара (не меняется)', textInput(p.id, null, 'text', true)));
      grid.appendChild(field('Короткая строка', textInput(p.short, function (v) { p.short = v; setDirty(true); })));
      grid.appendChild(field('Единица', unitSelect(p)));

      var desc = document.createElement('textarea');
      desc.value = p.desc || '';
      desc.addEventListener('input', function () { p.desc = desc.value; setDirty(true); });
      var descField = field('Описание', desc);
      descField.style.gridColumn = '1 / -1';
      grid.appendChild(descField);

      grid.appendChild(field('Цена розница, ₽', textInput(p.retail, function (v) { p.retail = num(v); setDirty(true); }, 'number')));
      grid.appendChild(field('Цена опт, ₽', textInput(p.opt, function (v) { p.opt = num(v); setDirty(true); }, 'number')));
      grid.appendChild(field('Плашка (Хит / Новинка / пусто)', textInput(p.badge, function (v) { p.badge = v; setDirty(true); })));
      grid.appendChild(field('Есть в наличии? (да/нет)', textInput(p.available === false ? 'нет' : 'да', function (v) {
        p.available = !/нет|no|0/i.test(v.trim());
        setDirty(true);
      })));

      card.appendChild(grid);
      wrap.appendChild(card);
    });
  }

  el('btnAdd').addEventListener('click', function () {
    state.products.push({
      id: 'tovar-' + (state.products.length + 1) + '-' + Math.floor(Math.random() * 900 + 100),
      name: 'Новый товар',
      short: '',
      desc: '',
      unit: 'кг',
      retail: null,
      opt: null,
      badge: '',
      available: true
    });
    setDirty(true);
    renderProducts();
    window.scrollTo({ top: document.body.scrollHeight, behavior: 'smooth' });
  });

  renderProducts();

  /* ---------- сохранение ---------- */
  function uploadNext(ids, i, done) {
    if (i >= ids.length) return Promise.resolve(done);
    var id = ids[i];
    return fetch('index.php?action=upload', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
      body: JSON.stringify({ id: id, image: pending[id] })
    })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j.ok) throw new Error(j.error || 'Ошибка загрузки фото');
        return uploadNext(ids, i + 1, done + 1);
      });
  }

  function save() {
    if (saving) return;
    saving = true;
    el('btnSave').disabled = true;
    status('Сохраняем…');

    fetch('index.php?action=save', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
      body: JSON.stringify({ data: state })
    })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j.ok) throw new Error(j.error || 'Ошибка сохранения');
        var ids = Object.keys(pending);
        return uploadNext(ids, 0, 0);
      })
      .then(function (count) {
        pending = {};
        setDirty(false);
        status('Сохранено' + (count ? ' · обновлено фото: ' + count : '') + ' · ' + new Date().toLocaleTimeString('ru-RU'));
        renderProducts();
      })
      .catch(function (e) { status('Ошибка: ' + e.message, true); })
      .then(function () { saving = false; el('btnSave').disabled = false; });
  }

  el('btnSave').addEventListener('click', save);

  el('btnExport').addEventListener('click', function () {
    var text = '/* Файл сформирован страницей управления. */\nwindow.SITE = ' +
      JSON.stringify({ demoMode: state.demoMode, brand: state.brand, contacts: state.contacts, wholesale: state.wholesale, products: state.products }, null, 2) + ';\n';
    var blob = new Blob([text], { type: 'text/javascript;charset=utf-8' });
    var url = URL.createObjectURL(blob);
    var a = document.createElement('a');
    a.href = url; a.download = 'data.js';
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(function () { URL.revokeObjectURL(url); }, 2000);
  });

  el('btnLogout').addEventListener('click', function () {
    fetch('index.php?action=logout', { method: 'POST' }).then(function () { location.reload(); });
  });

  window.addEventListener('beforeunload', function (e) {
    if (dirty) { e.preventDefault(); e.returnValue = ''; }
  });
})();
</script>
<?php endif; ?>

</body>
</html>
