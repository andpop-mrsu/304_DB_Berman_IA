<?php

declare(strict_types=1);

function h(string|int|null $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function buildUrl(string $path, array $parameters = []): string
{
    $parameters = array_filter(
        $parameters,
        static fn (mixed $value): bool => $value !== null && $value !== ''
    );

    if ($parameters === []) {
        return $path;
    }

    return $path . '?' . http_build_query($parameters);
}

function indexUrl(?int $groupId = null): string
{
    return buildUrl('index.php', ['group' => $groupId]);
}

function setFlash(string $type, string $message): void
{
    $_SESSION['flashes'][] = ['type' => $type, 'message' => $message];
}

/**
 * @return list<array{type: string, message: string}>
 */
function pullFlashes(): array
{
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);

    if (!is_array($flashes)) {
        return [];
    }

    return array_values(array_filter(
        $flashes,
        static fn (mixed $flash): bool => is_array($flash)
            && isset($flash['type'], $flash['message'])
            && is_string($flash['type'])
            && is_string($flash['message'])
    ));
}

function csrfToken(): string
{
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . h(csrfToken()) . '">';
}

function verifyCsrfToken(): void
{
    $token = $_POST['csrf_token'] ?? null;

    if (!is_string($token) || !hash_equals(csrfToken(), $token)) {
        abort(400, 'Срок действия формы истёк или запрос был изменён. Обновите страницу и повторите действие.');
    }
}

function abort(int $statusCode, string $message): never
{
    http_response_code($statusCode);
    header('Content-Type: text/html; charset=UTF-8');
    ?>
    <!DOCTYPE html>
    <html lang="ru">
    <head>
        <meta charset="UTF-8">
        <title>Ошибка <?= h($statusCode) ?></title>
        <link rel="stylesheet" href="assets/style.css">
    </head>
    <body>
        <main class="page narrow">
            <h1>Ошибка <?= h($statusCode) ?></h1>
            <p class="alert error"><?= h($message) ?></p>
            <p><a class="button" href="index.php">На главную</a></p>
        </main>
    </body>
    </html>
    <?php
    exit;
}

function parsePositiveInt(mixed $value): ?int
{
    if (is_int($value)) {
        return $value > 0 ? $value : null;
    }

    if (!is_string($value) || !preg_match('/^[1-9]\d*$/', $value)) {
        return null;
    }

    return (int)$value;
}

function isValidIsoDate(string $value): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return false;
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();

    return $date !== false
        && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
        && $date->format('Y-m-d') === $value;
}

function formatDateRu(string $value): string
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

    return $date !== false ? $date->format('d.m.Y') : $value;
}

function todayDate(): DateTimeImmutable
{
    return new DateTimeImmutable('today');
}

function academicStartYear(DateTimeImmutable $date): int
{
    $year = (int)$date->format('Y');
    $month = (int)$date->format('n');

    return $month >= 9 ? $year : $year - 1;
}

function currentAcademicStartYear(?DateTimeImmutable $today = null): int
{
    return academicStartYear($today ?? todayDate());
}

/**
 * Текущий курс студента: учебный год начинается 1 сентября.
 */
function currentCourseForGroupYear(int $groupYear, ?DateTimeImmutable $today = null): int
{
    return currentAcademicStartYear($today) - $groupYear + 1;
}

function formatGroupNumber(int $course, int $suffix): string
{
    return $course . str_pad((string)$suffix, 2, '0', STR_PAD_LEFT);
}

/**
 * @return array{start: string, end: string}
 */
function courseAcademicYearBounds(int $groupYear, int $course): array
{
    $startYear = $groupYear + $course - 1;

    return [
        'start' => sprintf('%04d-09-01', $startYear),
        'end' => sprintf('%04d-08-31', $startYear + 1),
    ];
}

function formatAcademicYear(int $startYear): string
{
    return $startYear . '/' . ($startYear + 1);
}

function calculateGrade(int $points): int
{
    return match (true) {
        $points >= 86 => 5,
        $points >= 71 => 4,
        $points >= 51 => 3,
        default => 2,
    };
}

function isPassed(int $points): int
{
    return $points >= 51 ? 1 : 0;
}

function formatGender(string $gender): string
{
    return match ($gender) {
        'male' => 'Мужской',
        'female' => 'Женский',
        default => $gender,
    };
}

function studentFullName(array $student): string
{
    return trim(implode(' ', array_filter([
        $student['second_name'] ?? '',
        $student['first_name'] ?? '',
        $student['middle_name'] ?? '',
    ], static fn (string $part): bool => $part !== '')));
}

function normalizeText(mixed $value): string
{
    return is_string($value) ? trim($value) : '';
}

function isValidNamePart(string $value, int $maxLength = 100): bool
{
    return $value !== ''
        && mb_strlen($value, 'UTF-8') <= $maxLength
        && !preg_match('/[\x00-\x1F\x7F]/u', $value);
}
