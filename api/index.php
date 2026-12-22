<?php

/*
 * Vercel entry point (vercel-php runtime). Vercel's disk is read-only except /tmp, so Laravel's
 * writable folders live there (see bootstrap/app.php). Files in /tmp do not survive between requests
 * on different instances: uploads are not kept on Vercel. See DEPLOY.md, "Vercel".
 */
foreach (['/tmp/storage/framework/cache/data', '/tmp/storage/framework/sessions', '/tmp/storage/framework/views', '/tmp/storage/logs', '/tmp/storage/app/private', '/tmp/storage/app/public'] as $dir) {
    if (! is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
}

require __DIR__.'/../public/index.php';
