<?php
declare(strict_types=1);

// Single entry for every web page, cron job and test. No Composer: plain PSR-4 autoload for App\ -> src/.
define('ROOT', dirname(__DIR__));

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = ROOT . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

App\Config::load(getenv('APP_ENV_FILE') ?: ROOT . '/.env');
date_default_timezone_set(App\Config::get('APP_TIMEZONE', 'Asia/Kolkata'));
error_reporting(E_ALL);
ini_set('display_errors', App\Config::isProduction() ? '0' : '1');
ini_set('log_errors', '1');
ini_set('error_log', ROOT . '/storage/logs/php-error.log');
set_exception_handler([App\Log::class, 'uncaught']);
