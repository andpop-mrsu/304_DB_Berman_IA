<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$database = createDatabase();
$today = todayDate();

$examId = parsePositiveInt($_GET['id'] ?? null);
if ($examId === null) {
    setFlash('error', 'Некорректный идентификатор результата экзамена.');
    redirect(indexUrl());
}

$exam = fetchExamById($database, $examId);
if ($exam === null || $exam['certification_type'] !== 'exam') {
    setFlash('error', 'Результат экзамена не найден.');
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

$actionUrl = buildUrl('exam_delete.php', [
    'id' => $examId,
    'group' => $returnGroupId,
]);
$backUrl = buildUrl('exam_results.php', [
    'student_id' => $exam['student_id'],
    'group' => $returnGroupId,
]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken();

    try {
        deleteExam($database, $examId);
        setFlash('success', 'Результат экзамена по дисциплине «' . $exam['course_name'] . '» удалён.');
        redirect($backUrl);
    } catch (PDOException $exception) {
        error_log('[Task08] ' . $exception->getMessage());
        setFlash('error', 'Не удалось удалить результат экзамена.');
        redirect($backUrl);
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Удаление результата экзамена — Учёт успеваемости</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<main class="page narrow">
    <p><a class="back-link" href="<?= h($backUrl) ?>">← К результатам экзаменов</a></p>
    <header class="page-header">
        <div>
            <h1>Удаление результата экзамена</h1>
        </div>
    </header>

    <section class="card">
        <dl class="details">
            <dt>Студент</dt>
            <dd><?= h($exam['student_full_name']) ?></dd>
            <dt>Группа на момент экзамена</dt>
            <dd><?= h($exam['group_at_exam']) ?></dd>
            <dt>Курс</dt>
            <dd><?= h($exam['course']) ?></dd>
            <dt>Дисциплина</dt>
            <dd><?= h($exam['course_name']) ?></dd>
            <dt>Дата</dt>
            <dd><?= h($exam['assessment_date_ru']) ?></dd>
            <dt>Баллы и оценка</dt>
            <dd><?= h($exam['points']) ?> баллов, оценка <?= h($exam['grade']) ?></dd>
        </dl>

        <div class="alert error">Запись будет удалена без возможности восстановления.</div>

        <form class="form-actions" method="post" action="<?= h($actionUrl) ?>">
            <?= csrfField() ?>
            <button class="button danger" type="submit">Удалить результат</button>
            <a class="button secondary" href="<?= h($backUrl) ?>">Отмена</a>
        </form>
    </section>
</main>
</body>
</html>
