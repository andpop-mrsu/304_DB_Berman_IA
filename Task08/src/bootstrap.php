<?php

declare(strict_types=1);

date_default_timezone_set('Europe/Moscow');

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/reference_repository.php';
require_once __DIR__ . '/student_repository.php';
require_once __DIR__ . '/exam_repository.php';
require_once __DIR__ . '/student_service.php';
require_once __DIR__ . '/exam_service.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

set_exception_handler(static function (Throwable $exception): void {
    error_log('[Task08] ' . $exception::class . ': ' . $exception->getMessage());

    if (!headers_sent()) {
        header('Content-Type: text/html; charset=UTF-8');
    }

    abort(500, 'Не удалось выполнить операцию. Проверьте файл базы данных и повторите попытку.');
});
