<?php
/**
 * FASEL one-time setup page (installed by install.sh, removes itself after success).
 *
 * The owner pastes the three keys here from the phone. Security:
 *  - HTTPS only, POST only for changes, noindex, no caching.
 *  - Proof of ownership: the WordPress application password itself must be valid for an ADMINISTRATOR
 *    (checked by WordPress's own application-password code). Without it nothing is written.
 *  - 10 failed attempts or 72 hours after installation -> the page disables itself.
 *  - Keys are written ONLY to __HOME__/.fasel/env (mode 600, outside public_html). Never echoed back, never logged.
 *  - On success the page deletes itself (this file and its folder).
 */
declare(strict_types=1);
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'");

const HOME_DIR = '__HOME__';
$fasel = HOME_DIR . '/.fasel';
$envf = $fasel . '/env';
$fails = $fasel . '/setup-failures';
$created = (int) @file_get_contents(__DIR__ . '/.created');

function page(string $title, string $body, int $code = 200): void {
    http_response_code($code);
    echo '<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="robots" content="noindex,nofollow"><title>إعداد فاصل</title><style>'
        . ':root{--bg:#f6f7f9;--fg:#111;--card:#fff;--line:#d9dce1;--acc:#0b5cad}'
        . '@media (prefers-color-scheme:dark){:root{--bg:#111316;--fg:#eee;--card:#1b1e22;--line:#2f343a;--acc:#5aa2ff}}'
        . 'body{margin:0;background:var(--bg);color:var(--fg);font:16px/1.7 system-ui,Tahoma,sans-serif}'
        . 'main{max-width:560px;margin:auto;padding:16px}.card{background:var(--card);border:1px solid var(--line);border-radius:14px;padding:18px}'
        . 'label{display:block;font-weight:700;margin-top:14px}small{display:block;opacity:.75;font-weight:400}'
        . 'input{width:100%;box-sizing:border-box;padding:12px;border:1px solid var(--line);border-radius:10px;font-size:16px;margin-top:6px;direction:ltr;background:var(--bg);color:var(--fg)}'
        . 'button{width:100%;margin-top:20px;padding:14px;border:0;border-radius:12px;background:var(--acc);color:#fff;font-size:17px;font-weight:700}'
        . '.err{color:#c62828;font-weight:700}.ok{color:#1b7f3b;font-weight:700}</style></head><body><main><h1>' . $title . '</h1><div class="card">'
        . $body . '</div></main></body></html>';
    exit;
}

function self_destruct(): void {
    foreach (['index.php', '.htaccess', '.created'] as $f) { @unlink(__DIR__ . '/' . $f); }
    @rmdir(__DIR__);
}

if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off') {
    page('اتصال غير آمن', '<p class="err">افتح الصفحة عبر https:// فقط.</p>', 400);
}
if (!$created || time() - $created > 72 * 3600) {
    self_destruct();
    page('انتهت صلاحية الصفحة', '<p>انتهت مدة صفحة الإعداد (72 ساعة). ستُنشأ صفحة جديدة تلقائيًا خلال 10 دقائق.</p>', 410);
}
if (is_file($envf) && preg_match('/^FASEL_CODE_TOKEN=.+/m', (string) @file_get_contents($envf))) {
    self_destruct();
    page('تم الإعداد مسبقًا', '<p class="ok">المفاتيح محفوظة بالفعل. يمكنك إغلاق هذه الصفحة.</p>');
}
$nfail = (int) @file_get_contents($fails);
if ($nfail >= 10) {
    self_destruct();
    page('الصفحة معطلة', '<p class="err">عُطّلت الصفحة بعد محاولات خاطئة متكررة. ستُنشأ صفحة جديدة بعد ساعة.</p>', 403);
}

$form = '<p>الصق القيم الأربع ثم اضغط «حفظ». تُحفظ على خادمك فقط، خارج مجلد الموقع، ولا تظهر مرة أخرى.</p>'
    . '<form method="post" autocomplete="off">'
    . '<label>اسم مستخدم ووردبريس<small>الحساب الذي أنشأت له كلمة مرور التطبيق (مدير الموقع)</small><input name="wp_user" required></label>'
    . '<label>كلمة مرور التطبيق (ووردبريس)<small>«Fasel Hostinger Runner» — المسافات لا تهم</small><input name="wp_pass" type="password" required></label>'
    . '<label>مفتاح fasel-code<small>يبدأ عادة بـ github_pat_</small><input name="code" type="password" required></label>'
    . '<label>مفتاح fasel-guide<small>يبدأ عادة بـ github_pat_</small><input name="guide" type="password" required></label>'
    . '<label>كلمة مرور للوحة التحكم<small>اختر كلمة مرور جديدة (10 أحرف على الأقل) لفتح لوحة فاصل. اسم المستخدم: fasel</small><input name="panel" type="password" minlength="10" required></label>'
    . '<button type="submit">حفظ وتشغيل النظام</button></form>';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    page('إعداد فاصل — خطوة واحدة', $form);
}

$u = trim((string) ($_POST['wp_user'] ?? ''));
$p = preg_replace('/\s+/', '', (string) ($_POST['wp_pass'] ?? ''));
$code = trim((string) ($_POST['code'] ?? ''));
$guide = trim((string) ($_POST['guide'] ?? ''));
$panel = (string) ($_POST['panel'] ?? '');
$tok = '/^(github_pat_[A-Za-z0-9_]{30,}|gh[pousr]_[A-Za-z0-9]{30,})$/';

$err = [];
if (!preg_match('/^[\w.@+\- ]{1,60}$/u', $u)) { $err[] = 'اسم المستخدم غير صالح.'; }
if (!preg_match('/^[A-Za-z0-9]{16,64}$/', (string) $p)) { $err[] = 'صيغة كلمة مرور التطبيق غير صحيحة.'; }
if (!preg_match($tok, $code)) { $err[] = 'مفتاح fasel-code غير صحيح الصيغة.'; }
if (!preg_match($tok, $guide)) { $err[] = 'مفتاح fasel-guide غير صحيح الصيغة.'; }
if ($code !== '' && $code === $guide) { $err[] = 'المفتاحان متطابقان؛ يجب أن يكونا مختلفين.'; }
if (mb_strlen($panel) < 10 || preg_match('/[:\s]/', $panel)) { $err[] = 'كلمة مرور اللوحة: 10 أحرف على الأقل، بلا مسافات أو نقطتين.'; }

// proof of ownership: WordPress's own application-password check, administrators only
if (!$err) {
    define('WP_USE_THEMES', false);
    require dirname(__DIR__) . '/wp-load.php';
    add_filter('application_password_is_api_request', '__return_true');
    $user = wp_authenticate_application_password(null, $u, $p);
    if (!($user instanceof WP_User) || !user_can($user, 'manage_options')) {
        @file_put_contents($fails, (string) ($nfail + 1), LOCK_EX);
        sleep(2);
        page('تعذّر التحقق', '<p class="err">اسم المستخدم أو كلمة مرور التطبيق غير صحيحة، أو الحساب ليس مديرًا.</p>' . $form, 403);
    }
}

// the code key must really open the private repository (read); the guide key the public guide repository
function gh_ok(string $token, string $repo): bool {
    $c = curl_init('https://api.github.com/repos/fasill232323-cloud/' . $repo);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_USERAGENT => 'fasel-setup',
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Accept: application/vnd.github+json']]);
    $body = curl_exec($c);
    $code = (int) curl_getinfo($c, CURLINFO_HTTP_CODE);
    curl_close($c);
    if ($code !== 200) { return false; }
    $j = json_decode((string) $body, true);
    return is_array($j) && ($j['full_name'] ?? '') === 'fasill232323-cloud/' . $repo;
}
if (!$err && function_exists('curl_init') && getenv('FASEL_SETUP_SKIP_GH') !== '1') {   // env-only switch for local tests
    if (!gh_ok($code, 'fasel-ai-newsroom')) { $err[] = 'مفتاح fasel-code لا يفتح مستودع fasel-ai-newsroom (تحقق من اختيار المستودع وصلاحية Contents).'; }
    if (!gh_ok($guide, 'fasel-tv-guide')) { $err[] = 'مفتاح fasel-guide لا يفتح مستودع fasel-tv-guide.'; }
}
if ($err) {
    @file_put_contents($fails, (string) ($nfail + 1), LOCK_EX);
    page('راجع القيم', '<p class="err">' . implode('<br>', array_map('htmlspecialchars', $err)) . '</p>' . $form, 400);
}

// APR1-MD5 (the format the staging login already uses on this server)
function apr1(string $pw, string $salt): string {
    $len = strlen($pw);
    $text = $pw . '$apr1$' . $salt;
    $bin = pack('H32', md5($pw . $salt . $pw));
    for ($i = $len; $i > 0; $i -= 16) { $text .= substr($bin, 0, min(16, $i)); }
    for ($i = $len; $i > 0; $i >>= 1) { $text .= ($i & 1) ? chr(0) : $pw[0]; }
    $bin = pack('H32', md5($text));
    for ($i = 0; $i < 1000; $i++) {
        $new = ($i & 1) ? $pw : $bin;
        if ($i % 3) { $new .= $salt; }
        if ($i % 7) { $new .= $pw; }
        $new .= ($i & 1) ? $bin : $pw;
        $bin = pack('H32', md5($new));
    }
    $tmp = '';
    for ($i = 0; $i < 5; $i++) {
        $k = $i + 6; $j = $i + 12; if ($j === 16) { $j = 5; }
        $tmp = $bin[$i] . $bin[$k] . $bin[$j] . $tmp;
    }
    $tmp = chr(0) . chr(0) . $bin[11] . $tmp;
    $tmp = strtr(strrev(substr(base64_encode($tmp), 2)),
        'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/',
        './0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz');
    return '$apr1$' . $salt . '$' . $tmp;
}

$old = umask(077);
if (!is_dir($fasel) && !@mkdir($fasel, 0700, true)) {
    umask($old);
    page('تعذّر الحفظ', '<p class="err">لم يُسمح بالكتابة خارج مجلد الموقع. لم يُحفظ شيء.</p>', 500);
}
$q = static fn(string $v): string => "'" . str_replace("'", '', $v) . "'";
$content = "# written by the one-time setup page " . gmdate('Y-m-d\TH:i:s\Z') . "\n"
    . "FASEL_CODE_TOKEN=" . $q($code) . "\nFASEL_GUIDE_TOKEN=" . $q($guide) . "\n"
    . "WP_USER=" . $q($u) . "\nWP_APP_PASSWORD=" . $q((string) $p) . "\nFASEL_NEWS_PUBLISH=0\n";
$tmpf = $envf . '.tmp';
$ok = @file_put_contents($tmpf, $content, LOCK_EX) !== false && @chmod($tmpf, 0600) && @rename($tmpf, $envf);
// dashboard login: the web server must read it, so the folder is traverse-only (711) and the file holds only a hash
$hd = HOME_DIR . '/.fasel-control';
$salt = substr(strtr(base64_encode(random_bytes(9)), '+/', './'), 0, 8);
$ok2 = (is_dir($hd) || @mkdir($hd, 0711)) && @chmod($hd, 0711)
    && @file_put_contents($hd . '/.htpasswd', 'fasel:' . apr1($panel, $salt) . "\n", LOCK_EX) !== false && @chmod($hd . '/.htpasswd', 0644);
umask($old);
if (!$ok) {
    @unlink($tmpf);
    page('تعذّر الحفظ', '<p class="err">لم يُحفظ ملف الإعدادات. لم يُكتب أي شيء آخر.</p>', 500);
}
@unlink($fails);
self_destruct();
page('تم الحفظ ✅', '<p class="ok">حُفظت المفاتيح على خادمك بأمان، وحُذفت هذه الصفحة.</p>'
    . '<p>سيبدأ النظام العمل تلقائيًا خلال 10 دقائق. لوحة التحكم: <b dir="ltr">https://fasel23.com/fasel-control/</b><br>'
    . 'اسم المستخدم: <b>fasel</b> — كلمة المرور: التي اخترتها الآن' . ($ok2 ? '' : ' <span class="err">(تعذّر حفظها؛ سيُبلغك النظام)</span>') . '.</p>');
