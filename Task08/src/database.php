<?php

declare(strict_types=1);

const DATABASE_FILE = __DIR__ . '/../data/students.db';

function createDatabase(?string $databaseFile = null): PDO
{
    $databaseFile ??= DATABASE_FILE;

    if (!is_file($databaseFile)) {
        throw new RuntimeException(
            'Файл базы данных не найден: ' . $databaseFile
            . '. Запустите php Task08/scripts/init_db.php.'
        );
    }

    $database = new PDO('sqlite:' . $databaseFile);
    $database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $database->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $database->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    $database->exec('PRAGMA foreign_keys = ON');

    return $database;
}
