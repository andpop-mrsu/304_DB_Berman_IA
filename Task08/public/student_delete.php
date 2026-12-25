<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$database = createDatabase();
$today = todayDate();

$studentId = parsePositiveInt($_GET['id'] ?? null);
if ($studentId === null) {
    setFlash('error', 'Некорректный идентификатор студента.');
    redirect(indexUrl());
}

$student = fetchStudentById($database, $studentId, $today);
if ($student === null) {
    setFlash('error', 'Студент не найден.');
    redirect(indexUrl());
}

$groups = fetchGroups($database, $today);
$groupsById = [];
foreach ($groups as $group) {
    $groupsById[$group['ID']] = $group;
}

$returnGroupId = parsePositiveInt($_GET['group'] ?? null);
if ($returnGroupId !== null && !isset($groupsById[$returnGroupId])) {
    $returnGroupId = null;
}

$actionUrl = buildUrl('student_delete.php', [
    'id' => $studentId,
    'group' => $returnGroupId,
]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken();

    try {
        deleteStudent($database, $studentId);
        setFlash('success', 'Студент «' . $student['full_name'] . '» удалён.');
        redirect(indexUrl($returnGroupId));
    } catch (PDOException $exception) {
        error_log('[Task08] ' . $exception->getMessage());
        setFlash('error', 'Не удалось удалить студента из-за связанных данных в базе.');
        redirect(indexUrl($returnGroupId));
    }
}

$gradesCount = countStudentGrades($database, $studentId);
$examsCount = countStudentExams($database, $studentId);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Удаление студента — Учёт успеваемости</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<main class="page narrow">
    <p><a class="back-link" href="<?= h(indexUrl($returnGroupId)) ?>">← К списку студентов</a></p>
    <header class="page-header">
        <div>
            <h1>Удаление студента</h1>
        </div>
    </header>

    <section class="card">
        <dl class="details">
            <dt>ФИО</dt>
            <dd><?= h($student['full_name']) ?></dd>
            <dt>Группа</dt>
            <dd><?= h($student['group_number'] ?? ('набор ' . $student['group']['group_year'])) ?></dd>
            <dt>Направление</dt>
            <dd><?= h($student['direction']) ?></dd>
            <dt>Студенческий билет</dt>
            <dd><?= h($student['ID']) ?></dd>
        </dl>

        <?php if ($gradesCount > 0): ?>
            <div class="alert error">
                Вместе со студентом будут удалены все его результаты аттестаций:
                всего <?= h($gradesCount) ?>, из них экзаменов — <?= h($examsCount) ?>.
                Это действие нельзя отменить.
            </div>
        <?php else: ?>
            <p>У студента нет сохранённых результатов. Действие нельзя отменить.</p>
        <?php endif; ?>

        <form class="form-actions" method="post" action="<?= h($actionUrl) ?>">
            <?= csrfField() ?>
            <button class="button danger" type="submit">Удалить студента</button>
            <a class="button secondary" href="<?= h(indexUrl($returnGroupId)) ?>">Отмена</a>
        </form>
    </section>
</main>
</body>
</html>
