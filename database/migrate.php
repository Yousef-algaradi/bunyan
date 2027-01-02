<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

use App\Core\Migrator;
use Dotenv\Dotenv;

require dirname(__DIR__) . '/vendor/autoload.php';
if (is_file(dirname(__DIR__) . '/.env')) {
    Dotenv::createImmutable(dirname(__DIR__))->safeLoad();
}
$config = require dirname(__DIR__) . '/config/app.php';
$applied = (new Migrator($config['database']))->migrate();
echo $applied === [] ? "Database is already up to date.\n" : 'Applied: ' . implode(', ', $applied) . "\n";
