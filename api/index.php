<?php

/*
 * Vercel entry point (vercel-php runtime). Vercel's disk is read-only except /tmp, so Laravel's
 * writable folders live there (see bootstrap/app.php). Files in /tmp do not survive between requests
 * on different instances: uploads are not kept on Vercel. See DEPLOY.md, "Vercel".
 *
 * Before Laravel starts, a few checks turn a blank "500" into a page that says what to fix.
 * They name settings and error codes only, never values.
 */

$env = fn (string $n, string $d = '') => trim((string) (getenv($n) ?: ($_ENV[$n] ?? $_SERVER[$n] ?? $d)));

// Which commit is live (Vercel exposes it), to tell whether a fix has been deployed yet
header('X-LearnBoard-Build: '.substr($env('VERCEL_GIT_COMMIT_SHA', 'local'), 0, 7));

$setupPage = function (string $title, string $body): void {
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>LearnBoard setup</title>'
        .'<style>body{font-family:system-ui,sans-serif;max-width:40rem;margin:3rem auto;padding:0 1rem;color:#14211A;line-height:1.5}h1{color:#0B5D1E}code{background:#EDF2EE;padding:.1rem .3rem;border-radius:4px}</style></head><body>'
        .'<h1>'.$title.'</h1>'.$body.'</body></html>';
};

// 1. Settings that must be there
$driver = $env('DB_CONNECTION', 'pgsql');
$url = '';
$urlName = '';
foreach (['DB_URL', 'DATABASE_URL_UNPOOLED', 'POSTGRES_URL_NON_POOLING', 'DATABASE_URL', 'POSTGRES_URL'] as $name) {
    if ($env($name) !== '') {
        $url = $env($name);
        $urlName = $name;
        // A value pasted with extras ("psql '…'", quotes, "DB_URL=…"): keep only the URL itself,
        // and hand the clean value to Laravel under DB_URL, which it reads first.
        if (preg_match('#(?:postgres(?:ql)?|mysql)://[^\s\'"`]+#i', $url, $m) && $m[0] !== $url) {
            $url = $m[0];
            putenv('DB_URL='.$url);
            $_ENV['DB_URL'] = $_SERVER['DB_URL'] = $url;
        }
        break;
    }
}
// Neon finds the database from the host name (TLS SNI). Older libpq builds, like the one in Vercel's
// PHP runtime, do not send it, and Neon refuses the connection. Neon's fallback for any client:
// pass the endpoint id as a connection option. libpq reads PGOPTIONS from the environment, so this
// covers both the check below and Laravel's own connections.
if ($driver === 'pgsql' && $env('PGOPTIONS') === '') {
    $host = $url !== '' ? (string) (parse_url($url, PHP_URL_HOST) ?? '') : $env('DB_HOST');
    if (str_ends_with($host, '.neon.tech')) {
        putenv('PGOPTIONS=endpoint='.preg_replace('/-pooler$/', '', explode('.', $host)[0]));
    }
}

$missing = [];
foreach (['APP_KEY', 'APP_URL'] as $name) {
    if ($env($name) === '') {
        $missing[] = $name;
    }
}
$key = $env('APP_KEY');
if ($key !== '' && ! (str_starts_with($key, 'base64:') && strlen((string) base64_decode(substr($key, 7), true)) === 32) && strlen($key) !== 32) {
    $missing[] = 'APP_KEY (wrong format: paste the whole value, including "base64:", with no quotes or spaces)';
}
if (! in_array($driver, ['pgsql', 'mysql'], true)) {
    $missing[] = 'DB_CONNECTION (use pgsql for Vercel Postgres, or mysql)';
} elseif ($url === '') {
    foreach (['DB_HOST', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'] as $name) {
        if ($env($name) === '') {
            $missing[] = $name.($driver === 'pgsql' ? ' (or connect a Vercel Postgres database: Storage → Connect, which sets DATABASE_URL)' : '');
        }
    }
}
// A URL without a host (for example only the password was pasted) would fail with a confusing error
if ($url !== '' && (string) (parse_url($url, PHP_URL_HOST) ?? '') === '') {
    // Describe the value's shape only, never its content
    $raw = $env($urlName);
    $shape = strlen($raw).' characters'
        .(preg_match('#^[a-z]+://#i', $raw) ? ', starts with '.strtolower(strtok($raw, ':')).'://' : ', no postgresql:// at the start')
        .(str_contains($raw, '@') ? ', has @' : ', no @')
        .(str_contains($raw, '.neon.tech') ? ', has a neon.tech host' : ', no neon.tech host')
        .(preg_match('/\s/', $raw) ? ', contains spaces or line breaks' : '');
    $missing[] = $urlName.' (not a connection string: it must look like postgresql://user:password@host/database?sslmode=require. The saved value has '.$shape.')';
}
if ($missing) {
    $setupPage('LearnBoard is not set up yet', '<p>These environment variables are missing or wrong in Vercel (Project → Settings → Environment Variables):</p><ul>'
        .implode('', array_map(fn ($m) => '<li><code>'.htmlspecialchars($m).'</code></li>', array_unique($missing))).'</ul>'
        .'<p>Add them, then redeploy (Deployments → ⋯ → Redeploy). See <strong>DEPLOY.md → Vercel</strong> in the repository.</p>');

    return;
}

// 2. Once per instance: can we reach the database, and does it have LearnBoard's tables?
if (! file_exists('/tmp/lb-db-ok')) {
    $problem = null;
    try {
        $opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8];
        if ($url !== '') {
            $p = parse_url($url) ?: [];
            parse_str($p['query'] ?? '', $q);
            $host = $p['host'] ?? '';
            $port = (string) ($p['port'] ?? ($driver === 'pgsql' ? 5432 : 3306));
            $db = ltrim($p['path'] ?? '', '/');
            $user = urldecode($p['user'] ?? '');
            $pass = urldecode($p['pass'] ?? '');
            $ssl = $q['sslmode'] ?? 'require';
        } else {
            [$host, $port, $db, $user, $pass] = [$env('DB_HOST'), $env('DB_PORT', $driver === 'pgsql' ? '5432' : '3306'), $env('DB_DATABASE'), $env('DB_USERNAME'), $env('DB_PASSWORD')];
            $ssl = $env('DB_SSLMODE', 'prefer');
        }
        if ($driver === 'pgsql') {
            $pdo = new PDO("pgsql:host={$host};port={$port};dbname={$db};sslmode={$ssl}", $user, $pass, $opts);
            $schema = "table_schema = 'public'";
        } else {
            if ($env('MYSQL_ATTR_SSL_CA') !== '') {
                $opts[PDO::MYSQL_ATTR_SSL_CA] = $env('MYSQL_ATTR_SSL_CA');
            }
            $pdo = new PDO("mysql:host={$host};port={$port};dbname={$db}", $user, $pass, $opts);
            $schema = 'table_schema = DATABASE()';
        }
        $tables = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE {$schema} AND table_name IN ('migrations', 'sessions', 'users', 'settings')")->fetchColumn();
        if ((int) $tables < 4) {
            $problem = ['The database is empty', 'The connection works, but LearnBoard\'s tables are not there yet. Run the migrations against this database (DEPLOY.md → Vercel), then reload.'];
        }
    } catch (Throwable $e) {
        $m = $e->getMessage();
        $code = $e instanceof PDOException ? (string) ($e->errorInfo[1] ?? $e->getCode()) : get_class($e);
        $hint = match (true) {
            str_contains($m, 'Access denied') || str_contains($m, 'password authentication failed') => 'The username or password is wrong.',
            str_contains($m, 'Unknown database') || (str_contains($m, 'database') && str_contains($m, 'does not exist')) => 'The database name does not exist on the server.',
            stripos($m, 'ssl') !== false || stripos($m, 'secure transport') !== false => 'The server requires an encrypted connection (for MySQL set MYSQL_ATTR_SSL_CA=/etc/pki/tls/certs/ca-bundle.crt; for Postgres use sslmode=require).',
            str_contains($m, 'getaddrinfo') || str_contains($m, 'Name or service') || str_contains($m, 'could not translate host') => 'The database host cannot be found. Check the host name.',
            str_contains($m, 'timed out') || str_contains($m, 'Connection refused') || str_contains($m, 'timeout expired') => 'The server did not answer. Check the host and port, and that the database accepts connections from anywhere, since Vercel has no fixed address.',
            stripos($m, 'endpoint') !== false || str_contains($m, 'SNI') => 'Neon could not tell which database is meant (endpoint id). Use the connection string from the Neon integration unchanged.',
            str_contains($m, 'could not find driver') =>'PHP has no driver for this database on the server.',
            default => 'Check the database settings.',
        };
        // The server's reason, without host names, addresses or anything after "user"
        $why = preg_replace(['/^SQLSTATE\[\w+\] \[\d+\] /', '/connection to server at "[^"]*" \([^)]*\), port \d+ failed: /', '/for user .*/'], '', strtok($m, "\n"));
        $problem = ['Cannot connect to the database', $hint.' (error '.htmlspecialchars($code).')</p><p><small>Reason given: '.htmlspecialchars(mb_substr(trim((string) $why), 0, 200)).'</small>'];
        error_log('LearnBoard database check failed: '.$m);
    }
    if ($problem) {
        $setupPage($problem[0], '<p>'.$problem[1].'</p>');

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
