<?php

/*
 * Vercel entry point (vercel-php runtime). Vercel's disk is read-only except /tmp, so Laravel's
 * writable folders live there (see bootstrap/app.php). Files in /tmp do not survive between requests
 * on different instances: uploads are not kept on Vercel. See DEPLOY.md, "Vercel".
 */

// A missing setting would only show a blank "500"; say which one instead (names only, never values)
$missing = [];
foreach (['APP_KEY', 'APP_URL', 'DB_HOST', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'] as $name) {
    if (trim((string) (getenv($name) ?: ($_ENV[$name] ?? $_SERVER[$name] ?? ''))) === '') {
        $missing[] = $name;
    }
}
if ((getenv('DB_CONNECTION') ?: ($_ENV['DB_CONNECTION'] ?? $_SERVER['DB_CONNECTION'] ?? '')) !== 'mysql') {
    $missing[] = 'DB_CONNECTION (set it to mysql)';
}
// Which commit is live (Vercel exposes it), to tell whether a fix has been deployed yet
header('X-LearnBoard-Build: '.substr((string) (getenv('VERCEL_GIT_COMMIT_SHA') ?: 'local'), 0, 7));

// APP_KEY must be "base64:" followed by 32 random bytes, as `php artisan key:generate --show` prints it
$key = trim((string) (getenv('APP_KEY') ?: ($_ENV['APP_KEY'] ?? $_SERVER['APP_KEY'] ?? '')));
if ($key !== '' && ! (str_starts_with($key, 'base64:') && strlen((string) base64_decode(substr($key, 7), true)) === 32) && strlen($key) !== 32) {
    $missing[] = 'APP_KEY (has the wrong format: it must look like base64:… with the whole value, including "base64:", and no quotes or spaces)';
}
if ($missing) {
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    $list = implode('', array_map(fn ($m) => '<li><code>'.htmlspecialchars($m).'</code></li>', $missing));
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>LearnBoard setup</title>'
        .'<style>body{font-family:system-ui,sans-serif;max-width:40rem;margin:3rem auto;padding:0 1rem;color:#14211A}h1{color:#0B5D1E}code{background:#EDF2EE;padding:.1rem .3rem;border-radius:4px}</style></head><body>'
        .'<h1>LearnBoard is not set up yet</h1><p>These environment variables are missing or wrong in Vercel (Project → Settings → Environment Variables):</p><ul>'.$list.'</ul>'
        .'<p>Add them, then redeploy (Deployments → ⋯ → Redeploy). See <strong>DEPLOY.md → Vercel</strong> in the repository.</p></body></html>';

    return;
}

// Once per instance: can we reach the database, and does it have LearnBoard's tables? (codes only, no host or user names)
if (! file_exists('/tmp/lb-db-ok')) {
    $env = fn ($n, $d = '') => (string) (getenv($n) ?: ($_ENV[$n] ?? $_SERVER[$n] ?? $d));
    $problem = null;
    try {
        $opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8];
        if ($env('MYSQL_ATTR_SSL_CA') !== '') {
            $opts[PDO::MYSQL_ATTR_SSL_CA] = $env('MYSQL_ATTR_SSL_CA');
        }
        $pdo = new PDO('mysql:host='.$env('DB_HOST').';port='.$env('DB_PORT', '3306').';dbname='.$env('DB_DATABASE'), $env('DB_USERNAME'), $env('DB_PASSWORD'), $opts);
        $tables = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('migrations', 'sessions', 'users', 'settings')")->fetchColumn();
        if ((int) $tables < 4) {
            $problem = ['The database is empty', 'The connection works, but LearnBoard\'s tables are not there yet. Run the migrations against this database (DEPLOY.md → Vercel, step 2), then reload.'];
        }
    } catch (Throwable $e) {
        $code = $e instanceof PDOException ? (string) ($e->errorInfo[1] ?? $e->getCode()) : get_class($e);
        $hint = match (true) {
            str_contains($e->getMessage(), 'Access denied') => 'The username or password is wrong, or this user may not use this database.',
            str_contains($e->getMessage(), 'Unknown database') => 'DB_DATABASE names a database that does not exist on the server.',
            stripos($e->getMessage(), 'ssl') !== false || stripos($e->getMessage(), 'secure transport') !== false => 'The server requires an encrypted connection. Set MYSQL_ATTR_SSL_CA=/etc/pki/tls/certs/ca-bundle.crt.',
            str_contains($e->getMessage(), 'getaddrinfo') || str_contains($e->getMessage(), 'Name or service') => 'DB_HOST cannot be found. Check the host name.',
            str_contains($e->getMessage(), 'timed out') || str_contains($e->getMessage(), 'Connection refused') => 'The server did not answer. Check DB_HOST and DB_PORT, and that the database allows connections from anywhere (0.0.0.0/0), since Vercel has no fixed address.',
            default => 'Check the DB_* variables.',
        };
        $problem = ['Cannot connect to the database', $hint.' (error '.htmlspecialchars($code).')'];
        error_log('LearnBoard database check failed: '.$e->getMessage());
    }
    if ($problem) {
        http_response_code(503);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>LearnBoard setup</title>'
            .'<style>body{font-family:system-ui,sans-serif;max-width:40rem;margin:3rem auto;padding:0 1rem;color:#14211A}h1{color:#0B5D1E}</style></head><body>'
            .'<h1>'.$problem[0].'</h1><p>'.$problem[1].'</p></body></html>';

        return;
    }
    @touch('/tmp/lb-db-ok');
}
foreach (['/tmp/storage/framework/cache/data', '/tmp/storage/framework/sessions', '/tmp/storage/framework/views', '/tmp/storage/logs', '/tmp/storage/app/private', '/tmp/storage/app/public'] as $dir) {
    if (! is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
}

require __DIR__.'/../public/index.php';
