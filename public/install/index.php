<?php
/**
 * Web installer for shared hosting. No terminal or Composer needed.
 * It writes .env, creates the database tables, makes the OAuth keys and the owner account,
 * then locks itself by creating storage/installed (shared/storage/installed in a release install).
 */

declare(strict_types=1);

// Find the app the same way public/index.php does. A release install keeps its
// code in releases/<version> and its settings and data in shared/.
$web = dirname(__DIR__);
$root = dirname($web);
if (is_file($web.'/.ownbook-release.php')) {
    $target = require $web.'/.ownbook-release.php';
    $resolved = is_string($target) ? realpath($target) : false;
    if ($resolved !== false) {
        $root = $resolved;
    }
}
$shared = basename(dirname($root)) === 'releases' && is_dir(dirname($root, 2).'/shared/storage')
    ? dirname($root, 2).'/shared'
    : null;
$storage = $shared !== null ? $shared.'/storage' : $root.'/storage';
$envFile = $shared !== null ? $shared.'/.env' : $root.'/.env';
$sqliteFile = $shared !== null ? $shared.'/database/ownbook.sqlite' : $root.'/database/database.sqlite';
$lock = $storage.'/installed';

session_name('installer');
session_start();

// The installer's language: chosen at the top of the page, or the browser's, or English.
// Text comes from lang/<code>.json, the same files the site uses.
const INSTALLER_LANGS = [
    'en' => ['English', false], 'ar' => ['العربية', true], 'zh' => ['简体中文', false], 'hi' => ['हिन्दी', false],
    'es' => ['Español', false], 'fr' => ['Français', false], 'bn' => ['বাংলা', false], 'pt' => ['Português', false],
    'ru' => ['Русский', false], 'ur' => ['اردو', true], 'id' => ['Bahasa Indonesia', false], 'fil' => ['Filipino', false],
];
$lang = (string) ($_GET['lang'] ?? $_POST['lang'] ?? $_SESSION['installer_lang'] ?? '');
if (! isset(INSTALLER_LANGS[$lang])) {
    $lang = 'en';
    foreach (explode(',', (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')) as $part) {
        $code = strtolower(substr(trim($part), 0, 3));
        $code = isset(INSTALLER_LANGS[$code]) ? $code : substr($code, 0, 2);
        if (isset(INSTALLER_LANGS[$code])) {
            $lang = $code;
            break;
        }
    }
}
$_SESSION['installer_lang'] = $lang;
$GLOBALS['installer_dict'] = $lang !== 'en' && is_file($root.'/lang/'.$lang.'.json')
    ? (json_decode((string) file_get_contents($root.'/lang/'.$lang.'.json'), true) ?: [])
    : [];

function t(string $text, array $replace = []): string
{
    $out = $GLOBALS['installer_dict'][$text] ?? $text;
    foreach ($replace as $k => $v) {
        $out = str_replace(':'.$k, (string) $v, $out);
    }

    return $out;
}

function h(?string $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function envQuote(string $v): string
{
    return '"'.str_replace(['\\', '"', '$', "\n", "\r"], ['\\\\', '\\"', '\\$', '', ''], $v).'"';
}

function basePath(): string
{
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/', 2)), '/');
    $uri = strtok($_SERVER['REQUEST_URI'] ?? '/', '?');
    if ($base !== '' && ! str_starts_with($uri, $base.'/')) {
        $base = rtrim(str_replace('\\', '/', dirname($base)), '/');
    }

    return $base;
}

function detectUrl(): string
{
    $https = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
        || ($_SERVER['SERVER_PORT'] ?? '') === '443';

    return ($https ? 'https' : 'http').'://'.($_SERVER['HTTP_HOST'] ?? 'localhost').basePath();
}

/**
 * Create the RSA key pair Passport signs sign-in tokens with (same as "php artisan passport:keys").
 */
function makeOauthKeys(string $storage): void
{
    $private = null;
    $public = null;

    $res = @openssl_pkey_new(['private_key_bits' => 4096, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    if ($res !== false && @openssl_pkey_export($res, $private)) {
        $public = openssl_pkey_get_details($res)['key'] ?? null;
    }

    if (! $private || ! $public) {
        // Some hosts have no openssl.cnf; fall back to phpseclib (bundled with Passport).
        $key = phpseclib3\Crypt\RSA::createKey(4096);
        $private = (string) $key;
        $public = (string) $key->getPublicKey();
    }

    if (file_put_contents($storage.'/oauth-private.key', $private) === false || file_put_contents($storage.'/oauth-public.key', $public) === false) {
        throw new RuntimeException('Could not write the OAuth keys to the storage folder.');
    }

    @chmod($storage.'/oauth-private.key', 0600);
    @chmod($storage.'/oauth-public.key', 0660);
}

function requirements(string $root, ?string $shared, string $web): array
{
    $checks = [
        t('PHP 8.5 or newer (you have :version)', ['version' => PHP_VERSION]) => version_compare(PHP_VERSION, '8.5.0', '>='),
    ];
    foreach (['pdo', 'openssl', 'mbstring', 'tokenizer', 'xml', 'ctype', 'json', 'fileinfo', 'filter', 'hash', 'session'] as $ext) {
        $checks[t('PHP extension: :name', ['name' => $ext])] = extension_loaded($ext);
    }
    $checks[t('PHP extension: :name', ['name' => 'pdo_mysql / pdo_sqlite'])] = extension_loaded('pdo_mysql') || extension_loaded('pdo_sqlite');
    if ($shared !== null) {
        $site = dirname($shared);
        $dirs = [
            'shared (for .env)' => $shared,
            'shared/storage' => $shared.'/storage',
            'shared/storage/framework' => $shared.'/storage/framework',
            'shared/storage/logs' => $shared.'/storage/logs',
            'shared/database' => $shared.'/database',
            'releases (for updates)' => $site.'/releases',
            'releases/'.basename($root).'/bootstrap/cache' => $root.'/bootstrap/cache',
            'public (for updates)' => $web,
            'public/uploads' => $web.'/uploads',
        ];
    } else {
        $dirs = [
            '(app root, for .env)' => $root,
            'storage' => $root.'/storage',
            'storage/framework' => $root.'/storage/framework',
            'storage/logs' => $root.'/storage/logs',
            'bootstrap/cache' => $root.'/bootstrap/cache',
            'database' => $root.'/database',
            'public' => $root.'/public',
        ];
    }
    foreach ($dirs as $label => $dir) {
        $checks[t('Writable folder: :name', ['name' => $label])] = is_dir($dir) && is_writable($dir);
    }

    return $checks;
}

function render(string $title, string $body): void
{
    global $lang;
    $picker = '<form method="get" class="lang"><label for="lang">🌐</label><select id="lang" name="lang" onchange="this.form.submit()">';
    foreach (INSTALLER_LANGS as $code => [$name]) {
        $picker .= '<option value="'.$code.'"'.($code === $lang ? ' selected' : '').'>'.h($name).'</option>';
    }
    $picker .= '</select><noscript><button type="submit">OK</button></noscript></form>';
    echo '<!DOCTYPE html><html lang="'.h($lang).'" dir="'.(INSTALLER_LANGS[$lang][1] ? 'rtl' : 'ltr').'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<link rel="icon" href="../favicon.ico" sizes="any"><link rel="icon" href="../favicon.svg" type="image/svg+xml"><link rel="apple-touch-icon" href="../apple-touch-icon.png">';
    echo '<title>'.h($title).'</title><style>
        body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#f0f2f5;color:#1c1e21;line-height:1.5}
        main{max-width:720px;margin:30px auto;padding:0 16px}
        .card{background:#fff;border-radius:10px;box-shadow:0 1px 2px rgba(0,0,0,.12);padding:20px;margin-bottom:16px}
        h1{color:#1877f2;margin-top:0} h2{font-size:1.1rem;margin:0 0 8px}
        label{display:block;font-weight:600;margin:10px 0 4px}
        input,select{width:100%;padding:9px;border:1px solid #ccd0d5;border-radius:6px;font:inherit;box-sizing:border-box}
        .row{display:grid;grid-template-columns:1fr 1fr;gap:12px}
        .btn{background:#1877f2;color:#fff;border:0;border-radius:6px;padding:11px 20px;font-weight:600;font-size:1rem;cursor:pointer}
        .ok{color:#2e7d32}.bad{color:#b3261e}
        .alert{padding:10px 14px;border-radius:8px;margin-bottom:16px;background:#fdecea;color:#b3261e;white-space:pre-wrap}
        .muted{color:#65676b;font-size:.9rem}
        label.check{display:flex;gap:8px;align-items:center;margin-top:14px} label.check input{width:auto;margin:0}
        code{display:block;background:#f0f2f5;padding:8px;border-radius:6px;word-break:break-all}
        ul.req{list-style:none;padding:0;margin:0} ul.req li{padding:2px 0}
        [dir=rtl] body{font-family:"Noto Sans Arabic","Segoe UI",Tahoma,system-ui,sans-serif}
        form.lang{display:flex;gap:8px;align-items:center;justify-content:flex-end;margin-bottom:10px} form.lang select{width:auto} form.lang label{margin:0}
    </style></head><body><main>'.$picker.$body.'</main></body></html>';
    exit;
}

if (file_exists($lock)) {
    http_response_code(403);
    render(t('Already installed'), '<div class="card"><h1>'.h(t('Already installed')).'</h1><p>'.h(t('This site is already set up. To run the installer again, delete :file on the server first.', ['file' => $shared !== null ? 'shared/storage/installed' : 'storage/installed'])).'</p><p><a href="'.h(basePath().'/').'">'.h(t('Go to the site')).'</a></p></div>');
}

if (! file_exists($root.'/vendor/autoload.php')) {
    render(t('Missing files'), '<div class="card"><h1>'.h(t('Missing files')).'</h1><p>'.h(t('The vendor folder is missing. Upload the full zip again, including the vendor folder.')).'</p></div>');
}

$_SESSION['installer_token'] ??= bin2hex(random_bytes(16));
$checks = requirements($root, $shared, $web);
$allOk = ! in_array(false, $checks, true);
$errors = [];
$old = $_POST + [
    'site_title' => 'My Ownbook',
    'app_url' => detectUrl(),
    'db_driver' => extension_loaded('pdo_mysql') ? 'mysql' : 'sqlite',
    'db_host' => 'localhost',
    'db_port' => '3306',
    'db_name' => '',
    'db_user' => '',
    'db_pass' => '',
    'owner_name' => '',
    'owner_email' => '',
    'mail_mailer' => 'sendmail',
    'mail_host' => '',
    'mail_port' => '587',
    'mail_user' => '',
    'mail_pass' => '',
    'mail_encryption' => 'tls',
    'mail_from' => '',
    'reader_list' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $allOk) {
    if (! hash_equals($_SESSION['installer_token'], (string) ($_POST['_token'] ?? ''))) {
        $errors[] = t('The form expired. Please submit it again.');
    }

    $old['app_url'] = rtrim(trim($old['app_url']), '/');
    if (! filter_var($old['app_url'], FILTER_VALIDATE_URL)) {
        $errors[] = t('Site address must be a full URL, like https://example.com.');
    }
    if (trim($old['site_title']) === '') {
        $errors[] = t('Site title is required.');
    }
    if (trim($old['owner_name']) === '') {
        $errors[] = t('Your name is required.');
    }
    if (! filter_var($old['owner_email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = t('Your email address is not valid.');
    }
    if (strlen((string) ($_POST['owner_password'] ?? '')) < 10) {
        $errors[] = t('Your password must be at least 10 characters.');
    } elseif (($_POST['owner_password'] ?? '') !== ($_POST['owner_password_confirm'] ?? '')) {
        $errors[] = t('The two passwords do not match.');
    }
    if ($old['mail_from'] !== '' && ! filter_var($old['mail_from'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = t('The "send emails from" address is not valid.');
    }
    if (! in_array($old['mail_mailer'], ['sendmail', 'smtp', 'log'], true)) {
        $errors[] = t('Choose how to send email.');
    }

    // Test the database connection before writing anything.
    if (! $errors) {
        try {
            if ($old['db_driver'] === 'mysql') {
                $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $old['db_host'], (int) $old['db_port'], $old['db_name']);
                new PDO($dsn, $old['db_user'], $old['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
            } else {
                $file = $sqliteFile;
                if (! file_exists($file)) {
                    touch($file);
                }
                new PDO('sqlite:'.$file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            }
        } catch (Throwable $e) {
            $errors[] = t('Could not connect to the database: :reason', ['reason' => $e->getMessage()]);
        }
    }

    if (! $errors) {
        $host = parse_url($old['app_url'], PHP_URL_HOST) ?: 'localhost';
        $env = [
            'APP_NAME' => $old['site_title'],
            'APP_ENV' => 'production',
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_DEBUG' => 'false',
            'APP_URL' => $old['app_url'],
            'LOG_CHANNEL' => 'daily',
            'LOG_LEVEL' => 'error',
            'DB_CONNECTION' => $old['db_driver'] === 'mysql' ? 'mysql' : 'sqlite',
        ];
        if ($old['db_driver'] !== 'mysql') {
            $env['DB_DATABASE'] = $sqliteFile;
        }
        if ($old['db_driver'] === 'mysql') {
            $env += [
                'DB_HOST' => $old['db_host'],
                'DB_PORT' => (string) (int) $old['db_port'],
                'DB_DATABASE' => $old['db_name'],
                'DB_USERNAME' => $old['db_user'],
                'DB_PASSWORD' => $old['db_pass'],
            ];
        }
        $env += [
            'SESSION_DRIVER' => 'database',
            'SESSION_LIFETIME' => '43200',
            'SESSION_SECURE_COOKIE' => str_starts_with($old['app_url'], 'https://') ? 'true' : 'false',
            // Files, not the database: a cache hit costs no database query, which
            // matters on shared hosting where database connections are limited.
            'CACHE_STORE' => 'file',
            'QUEUE_CONNECTION' => 'sync',
            'FILESYSTEM_DISK' => 'local',
            'MAIL_MAILER' => $old['mail_mailer'],
            'MAIL_FROM_ADDRESS' => $old['mail_from'] !== '' ? $old['mail_from'] : 'no-reply@'.$host,
            'MAIL_FROM_NAME' => $old['site_title'],
        ];
        if ($old['mail_mailer'] === 'smtp') {
            $env += [
                'MAIL_HOST' => $old['mail_host'],
                'MAIL_PORT' => (string) (int) $old['mail_port'],
                'MAIL_USERNAME' => $old['mail_user'],
                'MAIL_PASSWORD' => $old['mail_pass'],
                'MAIL_SCHEME' => $old['mail_encryption'] === 'ssl' ? 'smtps' : 'smtp',
            ];
        }

        $contents = '';
        foreach ($env as $k => $v) {
            $contents .= $k.'='.envQuote((string) $v)."\n";
        }

        if (file_put_contents($envFile, $contents) === false) {
            $errors[] = 'Could not write the .env file. Make the '.($shared !== null ? 'shared' : 'app').' folder writable and try again.';
        } else {
            @chmod($envFile, 0640);
        }
    }

    if (! $errors) {
        try {
            require $root.'/vendor/autoload.php';
            $app = require $root.'/bootstrap/app.php';
            $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
            $kernel->bootstrap();

            foreach (['config:clear', 'route:clear', 'view:clear'] as $cmd) {
                Illuminate\Support\Facades\Artisan::call($cmd);
            }

            if (Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]) !== 0) {
                throw new RuntimeException("Creating the tables failed:\n".Illuminate\Support\Facades\Artisan::output());
            }

            makeOauthKeys($storage);

            App\Models\User::updateOrCreate(
                ['email' => strtolower(trim($old['owner_email']))],
                [
                    'name' => trim($old['owner_name']),
                    'password' => $_POST['owner_password'],
                    'is_owner' => true,
                    'email_verified_at' => now(),
                ],
            );

            App\Models\Setting::put('site_title', trim($old['site_title']));
            App\Models\Setting::put('site_locale', $lang);

            if (! is_dir(public_path('uploads'))) {
                @mkdir(public_path('uploads'), 0755, true);
            }

            // A release install caches its settings, routes, views and events once
            // here and again after every update, so each request reads fewer files.
            if ($shared !== null && Illuminate\Support\Facades\Artisan::call('optimize') !== 0) {
                throw new RuntimeException("Caching the settings failed:\n".Illuminate\Support\Facades\Artisan::output());
            }

            file_put_contents($lock, date(DATE_ATOM)."\n");

            // Opt-in: ask the Ownbook directory to list the site in the Reader app.
            if ($old['reader_list'] === '1') {
                app()->setLocale($lang);
                try {
                    $directoryResult = App\Support\Directory::ask('join');
                } catch (Throwable $e) {
                    $directoryResult = ['ok' => false, 'message' => t('The directory could not be reached. Try again later.')];
                }
            }
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }
    }

    if (! $errors) {
        $url = $old['app_url'];
        session_destroy();
        render(t('Installed'), '<div class="card"><h1>'.h(t('Your site is ready')).'</h1>
            <p>'.h(t('Sign in once to see your dashboard. The first time, you set up two-factor sign-in: have an authenticator app ready on your phone (Google Authenticator, Microsoft Authenticator, 1Password or Authy).')).'</p>
            <p><a href="'.h($url.'/login').'" dir="ltr">'.h($url.'/login').'</a></p>'
            .(isset($directoryResult) ? '<p class="'.($directoryResult['ok'] ? 'ok' : 'bad').'">'.h($directoryResult['message']).($directoryResult['ok'] ? '' : ' '.h(t('You can ask again from the dashboard.'))).'</p>' : '').'
            <h2>'.h(t('Connect your AI assistant as the owner')).'</h2>
            <p>'.h(t('In Claude or ChatGPT, add a custom connector with this address. It asks you to sign in with the email and password you just chose, and the code from your phone.')).'</p>
            <code dir="ltr">'.h($url.'/mcp/owner').'</code>
            <h2 style="margin-top:16px">'.h(t('Share with visitors')).'</h2>
            <p>'.h(t('Visitors add this address to their own assistant to read, like, comment and share. No sign-in needed.')).'</p>
            <code dir="ltr">'.h($url.'/mcp').'</code>
            <p class="muted" style="margin-top:16px">'.h(t('The installer is now locked. You can also delete the public/install folder.')).'</p>
            <p><a class="btn" style="text-decoration:none;display:inline-block" href="'.h($url.'/').'">'.h(t('Open the site')).'</a></p></div>');
    }
}

$req = '';
foreach ($checks as $label => $ok) {
    $req .= '<li class="'.($ok ? 'ok' : 'bad').'">'.($ok ? '✓' : '✗').' '.h($label).'</li>';
}

$sel = fn (string $field, string $value) => $old[$field] === $value ? ' selected' : '';
$errorHtml = $errors ? '<div class="alert">'.h(implode("\n", $errors)).'</div>' : '';

$form = $allOk ? '
<form method="post" autocomplete="off">
<input type="hidden" name="_token" value="'.h($_SESSION['installer_token']).'"><input type="hidden" name="lang" value="'.h($lang).'">
<div class="card"><h2>'.h(t('Your site')).'</h2>
    <label>'.h(t('Site title')).'</label><input name="site_title" value="'.h($old['site_title']).'" required>
    <label>'.h(t('Site address')).'</label><input name="app_url" value="'.h($old['app_url']).'" required dir="ltr">
    <p class="muted">'.h(t('The full address people use to open the site, with https:// if you have SSL.')).'</p>
    <label class="check"><input type="checkbox" name="reader_list" value="1"'.($old['reader_list'] === '1' ? ' checked' : '').'> '.h(t('Ask to list my site in the Ownbook Reader app')).'</label>
    <p class="muted">'.h(t('The app shows new users a list of Ownbook sites to follow. Your site\'s address, title and description are sent to the Ownbook directory, and each site is checked by hand before it is listed. You can leave the list at any time from the dashboard.')).'</p>
</div>
<div class="card"><h2>'.h(t('Database')).'</h2>
    <label>'.h(t('Type')).'</label>
    <select name="db_driver">
        <option value="mysql"'.$sel('db_driver', 'mysql').'>'.h(t('MySQL / MariaDB (recommended)')).'</option>
        <option value="sqlite"'.$sel('db_driver', 'sqlite').'>'.h(t('SQLite file (no database server needed)')).'</option>
    </select>
    <p class="muted">'.h(t('For MySQL, create an empty database and a user in your hosting control panel first. For SQLite, leave the fields below empty.')).'</p>
    <div class="row"><div><label>'.h(t('Host')).'</label><input name="db_host" value="'.h($old['db_host']).'"></div><div><label>'.h(t('Port')).'</label><input name="db_port" value="'.h($old['db_port']).'"></div></div>
    <label>'.h(t('Database name')).'</label><input name="db_name" value="'.h($old['db_name']).'">
    <div class="row"><div><label>'.h(t('Database user')).'</label><input name="db_user" value="'.h($old['db_user']).'"></div><div><label>'.h(t('Database password')).'</label><input type="password" name="db_pass" value="'.h($old['db_pass']).'"></div></div>
</div>
<div class="card"><h2>'.h(t('Your owner account')).'</h2>
    <label>'.h(t('Your name')).'</label><input name="owner_name" value="'.h($old['owner_name']).'" required>
    <label>'.h(t('Your email')).'</label><input type="email" dir="ltr" name="owner_email" value="'.h($old['owner_email']).'" required>
    <div class="row"><div><label>'.h(t('Password (10+ characters)')).'</label><input type="password" name="owner_password" required minlength="10"></div><div><label>'.h(t('Password again')).'</label><input type="password" name="owner_password_confirm" required minlength="10"></div></div>
</div>
<div class="card"><h2>'.h(t('Email (for visitors\' confirmation links)')).'</h2>
    <label>'.h(t('Send email with')).'</label>
    <select name="mail_mailer">
        <option value="sendmail"'.$sel('mail_mailer', 'sendmail').'>'.h(t('The server\'s own mail (sendmail, works on most shared hosting)')).'</option>
        <option value="smtp"'.$sel('mail_mailer', 'smtp').'>'.h(t('SMTP (a mailbox from your hosting or a mail service)')).'</option>
        <option value="log"'.$sel('mail_mailer', 'log').'>'.h(t('Don\'t send, write to the log (testing only)')).'</option>
    </select>
    <label>'.h(t('Send emails from')).'</label><input type="email" dir="ltr" name="mail_from" value="'.h($old['mail_from']).'" placeholder="no-reply@yourdomain.com">
    <p class="muted">'.h(t('SMTP only:')).'</p>
    <div class="row"><div><label>'.h(t('SMTP host')).'</label><input name="mail_host" value="'.h($old['mail_host']).'"></div><div><label>'.h(t('SMTP port')).'</label><input name="mail_port" value="'.h($old['mail_port']).'"></div></div>
    <div class="row"><div><label>'.h(t('SMTP user')).'</label><input name="mail_user" value="'.h($old['mail_user']).'"></div><div><label>'.h(t('SMTP password')).'</label><input type="password" name="mail_pass" value="'.h($old['mail_pass']).'"></div></div>
    <label>'.h(t('Encryption')).'</label>
    <select name="mail_encryption"><option value="tls"'.$sel('mail_encryption', 'tls').'>'.h(t('TLS (port 587)')).'</option><option value="ssl"'.$sel('mail_encryption', 'ssl').'>'.h(t('SSL (port 465)')).'</option></select>
</div>
<p><button class="btn" type="submit">'.h(t('Install')).'</button></p>
</form>' : '<div class="card"><p class="bad">'.h(t('Fix the items marked ✗ above, then reload this page.')).'</p></div>';

render(t('Install Ownbook'), '<div class="card"><h1>'.h(t('Install Ownbook')).'</h1><p>'.h(t('This sets up the database, your owner account and the sign-in keys your AI assistant needs.')).'</p><h2>'.h(t('Server check')).'</h2><ul class="req">'.$req.'</ul></div>'.$errorHtml.$form);
