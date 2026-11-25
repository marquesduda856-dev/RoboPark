<?php
/* health.php - usado só pelo healthcheck do Docker/Coolify: responde 200 se o PHP e o banco estiverem de pé. */

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

try {
    require __DIR__ . '/banco/database.php';
    database()->query('SELECT 1');
    echo 'ok';
} catch (Throwable $e) {
    http_response_code(503);
    echo 'erro';
}
