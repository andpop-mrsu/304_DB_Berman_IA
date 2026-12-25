<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$database = createDatabase();
$today = todayDate();
$groups = fetchGroups($database, $today);
$groupsById = [];
foreach ($groups as $group) {
    $groupsById[$group['ID']] = $group;
}

$flashes = pullFlashes();
$errorMessage = null;
$selectedGroupId = null;
$requestedGroup = $_GET['group'] ?? null;

if (is_string($requestedGroup) && trim($requestedGroup) !== '') {
    $parsedGroupId = parsePositiveInt(trim($requestedGroup));
    if ($parsedGroupId !== null && isset($groupsById[$parsedGroupId])) {
        $selectedGroupId = $parsedGroupId;
    } else {
        $errorMessage = 'Некорректный номер группы в фильтре. Показаны все студенты.';
    }
}

$students = fetchStudentsForList($database, $selectedGroupId, $today);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Студенты — Учёт успеваемости</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<main class="page">
    <header class="page-header">
        <div>
            <h1>Студенты</h1>
            <p class="muted">Состав групп и результаты экзаменов</p>
        </div>
    </header>

    <?php foreach ($flashes as $flash): ?>
        <div class="alert <?= $flash['type'] === 'error' ? 'error' : 'success' ?>">
            <?= h($flash['message']) ?>
        </div>
    <?php endforeach; ?>

    <?php if ($errorMessage !== null): ?>
        <div class="alert error"><?= h($errorMessage) ?></div>
    <?php endif; ?>

    <form class="filter" method="get" action="index.php">
        <label for="group">Фильтр по группе:</label>
        <select name="group" id="group" onchange="this.form.submit()">
            <option value="">Все группы</option>
            <?php foreach ($groups as $group): ?>
                <option value="<?= h($group['ID']) ?>"
                    <?= $selectedGroupId === $group['ID'] ? 'selected' : '' ?>>
                    <?= h($group['current_number'] ?? ('набор ' . $group['group_year'])) ?>
                    — <?= h($group['direction']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button class="button" type="submit">Показать</button>
    </form>

    <?php if ($students === []): ?>
        <div class="empty-state">
            <p>Студенты не найдены.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Группа</th>
                    <th>Направление подготовки</th>
                    <th>ФИО</th>
                    <th>Пол</th>
                    <th>Дата рождения</th>
                    <th>Студенческий билет</th>
                    <th>Действия</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($students as $student): ?>
                    <tr>
                        <td><?= h($student['group_number'] ?? ('набор ' . $student['group']['group_year'])) ?></td>
                        <td><?= h($student['direction']) ?></td>
                        <td><?= h($student['full_name']) ?></td>
                        <td><?= h(formatGender($student['gender'])) ?></td>
                        <td><?= h(formatDateRu($student['birthday'])) ?></td>
                        <td><?= h($student['ID']) ?></td>
                        <td class="actions">
                            <a class="button small"
                               href="<?= h(buildUrl('exam_results.php', [
                                   'student_id' => $student['ID'],
                                   'group' => $selectedGroupId,
                               ])) ?>">Результаты экзаменов</a>
                            <a class="button small secondary"
                               href="<?= h(buildUrl('student_form.php', [
                                   'id' => $student['ID'],
                                   'group' => $selectedGroupId,
                               ])) ?>">Редактировать</a>
                            <a class="button small danger"
                               href="<?= h(buildUrl('student_delete.php', [
                                   'id' => $student['ID'],
                                   'group' => $selectedGroupId,
                               ])) ?>">Удалить</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <div class="bottom-actions">
        <a class="button primary"
           href="<?= h(buildUrl('student_form.php', ['group' => $selectedGroupId])) ?>">Добавить студента</a>
    </div>
</main>
</body>
</html>
