<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$database = createDatabase();
$today = todayDate();

$studentId = parsePositiveInt($_GET['student_id'] ?? null);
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

$exams = fetchExamResults($database, $studentId);
$flashes = pullFlashes();
$addUrl = buildUrl('exam_form.php', [
    'student_id' => $studentId,
    'group' => $returnGroupId,
]);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Экзамены студента — Учёт успеваемости</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<main class="page">
    <p><a class="back-link" href="<?= h(indexUrl($returnGroupId)) ?>">← К списку студентов</a></p>
    <header class="page-header">
        <div>
            <h1>Результаты экзаменов</h1>
            <p class="muted">
                <?= h($student['full_name']) ?>,
                группа <?= h($student['group_number'] ?? ('набор ' . $student['group']['group_year'])) ?>,
                <?= h($student['direction']) ?>
            </p>
        </div>
        <a class="button primary" href="<?= h($addUrl) ?>">Добавить результат</a>
    </header>

    <?php foreach ($flashes as $flash): ?>
        <div class="alert <?= $flash['type'] === 'error' ? 'error' : 'success' ?>">
            <?= h($flash['message']) ?>
        </div>
    <?php endforeach; ?>

    <?php if ($exams === []): ?>
        <div class="empty-state">
            <p>У студента пока нет сохранённых результатов экзаменов.</p>
            <a class="button primary" href="<?= h($addUrl) ?>">Добавить первый результат</a>
        </div>
    <?php else: ?>
        <p class="muted">Записи расположены в хронологическом порядке — от ранних к поздним.</p>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Дата</th>
                    <th>Курс</th>
                    <th>Группа на момент экзамена</th>
                    <th>Дисциплина</th>
                    <th>Баллы</th>
                    <th>Оценка</th>
                    <th>Действия</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($exams as $exam): ?>
                    <tr>
                        <td><?= h($exam['assessment_date_ru']) ?></td>
                        <td><?= h($exam['course']) ?></td>
                        <td><?= h($exam['group_at_exam']) ?></td>
                        <td><?= h($exam['course_name']) ?></td>
                        <td><?= h($exam['points']) ?></td>
                        <td>
                            <span class="grade grade-<?= h($exam['grade']) ?>"><?= h($exam['grade']) ?></span>
                        </td>
                        <td class="actions">
                            <a class="button small secondary"
                               href="<?= h(buildUrl('exam_form.php', [
                                   'id' => $exam['ID'],
                                   'group' => $returnGroupId,
                               ])) ?>">Редактировать</a>
                            <a class="button small danger"
                               href="<?= h(buildUrl('exam_delete.php', [
                                   'id' => $exam['ID'],
                                   'group' => $returnGroupId,
                               ])) ?>">Удалить</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="bottom-actions">
            <a class="button primary" href="<?= h($addUrl) ?>">Добавить результат</a>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
