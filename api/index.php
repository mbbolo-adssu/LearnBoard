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
if ($missing) {
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    $list = implode('', array_map(fn ($m) => '<li><code>'.htmlspecialchars($m).'</code></li>', $missing));
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>LearnBoard setup</title>'
        .'<style>body{font-family:system-ui,sans-serif;max-width:40rem;margin:3rem auto;padding:0 1rem;color:#14211A}h1{color:#0B5D1E}code{background:#EDF2EE;padding:.1rem .3rem;border-radius:4px}</style></head><body>'
        .'<h1>LearnBoard is not set up yet</h1><p>These environment variables are missing in Vercel (Project → Settings → Environment Variables):</p><ul>'.$list.'</ul>'
        .'<p>Add them, then redeploy (Deployments → ⋯ → Redeploy). See <strong>DEPLOY.md → Vercel</strong> in the repository.</p></body></html>';

    return;
}

foreach (['/tmp/storage/framework/cache/data', '/tmp/storage/framework/sessions', '/tmp/storage/framework/views', '/tmp/storage/logs', '/tmp/storage/app/private', '/tmp/storage/app/public'] as $dir) {
    if (! is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
}

require __DIR__.'/../public/index.php';
