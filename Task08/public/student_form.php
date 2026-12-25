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

$rawId = $_GET['id'] ?? null;
$studentId = null;
if ($rawId !== null && $rawId !== '') {
    $studentId = parsePositiveInt($rawId);
    if ($studentId === null) {
        setFlash('error', 'Некорректный идентификатор студента.');
        redirect(indexUrl());
    }
}

$isEdit = $studentId !== null;
$existingStudent = null;

if ($isEdit) {
    $existingStudent = fetchStudentById($database, $studentId, $today);
    if ($existingStudent === null) {
        setFlash('error', 'Студент не найден.');
        redirect(indexUrl());
    }
}

$rawReturnGroup = $_GET['group'] ?? null;
$returnGroupId = $rawReturnGroup !== null ? parsePositiveInt($rawReturnGroup) : null;
if ($returnGroupId !== null && !isset($groupsById[$returnGroupId])) {
    $returnGroupId = null;
}

$actionUrl = buildUrl('student_form.php', [
    'id' => $studentId,
    'group' => $returnGroupId,
]);

$form = [
    'second_name' => $existingStudent['second_name'] ?? '',
    'first_name' => $existingStudent['first_name'] ?? '',
    'middle_name' => $existingStudent['middle_name'] ?? '',
    'birthday' => $existingStudent['birthday'] ?? '',
    'gender' => $existingStudent['gender'] ?? '',
    'group_id' => (string)($existingStudent['group_id'] ?? ($returnGroupId ?? ($groups[0]['ID'] ?? ''))),
];
$errors = [];
$generalError = null;
$flashes = pullFlashes();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken();

    $validation = validateStudentInput($database, $_POST, $existingStudent, $today);
    $form = $validation['form'];
    $errors = $validation['errors'];

    if ($validation['data'] !== null) {
        try {
            if ($isEdit) {
                updateStudent($database, $studentId, $validation['data']);
                setFlash('success', 'Данные студента обновлены.');
            } else {
                createStudent($database, $validation['data']);
                setFlash('success', 'Студент добавлен.');
            }

            redirect(indexUrl($returnGroupId));
        } catch (PDOException $exception) {
            error_log('[Task08] ' . $exception->getMessage());
            $generalError = 'Не удалось сохранить данные студента. Проверьте введённые значения и повторите попытку.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $isEdit ? 'Редактирование студента' : 'Новый студент' ?> — Учёт успеваемости</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<main class="page narrow">
    <p><a class="back-link" href="<?= h(indexUrl($returnGroupId)) ?>">← К списку студентов</a></p>
    <header class="page-header">
        <div>
            <h1><?= $isEdit ? 'Редактирование студента' : 'Добавление студента' ?></h1>
            <?php if ($isEdit): ?>
                <p class="muted">Студенческий билет № <?= h($existingStudent['ID']) ?></p>
            <?php endif; ?>
        </div>
    </header>

    <?php foreach ($flashes as $flash): ?>
        <div class="alert <?= $flash['type'] === 'error' ? 'error' : 'success' ?>">
            <?= h($flash['message']) ?>
        </div>
    <?php endforeach; ?>

    <?php if ($generalError !== null): ?>
        <div class="alert error"><?= h($generalError) ?></div>
    <?php endif; ?>

    <?php if ($errors !== []): ?>
        <div class="alert error">
            Исправьте ошибки в форме:
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= h($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form class="card form-grid" method="post" action="<?= h($actionUrl) ?>" novalidate>
        <?= csrfField() ?>

        <div class="field">
            <label for="second_name">Фамилия <span class="required">*</span></label>
            <input type="text" id="second_name" name="second_name" maxlength="100" required
                   value="<?= h($form['second_name']) ?>">
            <?php if (isset($errors['second_name'])): ?>
                <p class="field-error"><?= h($errors['second_name']) ?></p>
            <?php endif; ?>
        </div>

        <div class="field">
            <label for="first_name">Имя <span class="required">*</span></label>
            <input type="text" id="first_name" name="first_name" maxlength="100" required
                   value="<?= h($form['first_name']) ?>">
            <?php if (isset($errors['first_name'])): ?>
                <p class="field-error"><?= h($errors['first_name']) ?></p>
            <?php endif; ?>
        </div>

        <div class="field">
            <label for="middle_name">Отчество</label>
            <input type="text" id="middle_name" name="middle_name" maxlength="100"
                   value="<?= h($form['middle_name']) ?>">
            <?php if (isset($errors['middle_name'])): ?>
                <p class="field-error"><?= h($errors['middle_name']) ?></p>
            <?php endif; ?>
        </div>

        <div class="field">
            <label for="birthday">Дата рождения <span class="required">*</span></label>
            <input type="date" id="birthday" name="birthday" max="<?= h($today->format('Y-m-d')) ?>" required
                   value="<?= h($form['birthday']) ?>">
            <?php if (isset($errors['birthday'])): ?>
                <p class="field-error"><?= h($errors['birthday']) ?></p>
            <?php endif; ?>
        </div>

        <fieldset class="field radio-group">
            <legend>Пол <span class="required">*</span></legend>
            <label class="radio-label">
                <input type="radio" name="gender" value="male"
                    <?= $form['gender'] === 'male' ? 'checked' : '' ?>>
                Мужской
            </label>
            <label class="radio-label">
                <input type="radio" name="gender" value="female"
                    <?= $form['gender'] === 'female' ? 'checked' : '' ?>>
                Женский
            </label>
            <?php if (isset($errors['gender'])): ?>
                <p class="field-error"><?= h($errors['gender']) ?></p>
            <?php endif; ?>
        </fieldset>

        <div class="field">
            <label for="group_id">Группа <span class="required">*</span></label>
            <select id="group_id" name="group_id" required>
                <option value="">— выберите группу —</option>
                <?php foreach ($groups as $group): ?>
                    <option value="<?= h($group['ID']) ?>"
                        <?= $form['group_id'] === (string)$group['ID'] ? 'selected' : '' ?>>
                        <?= h($group['current_number'] ?? ('набор ' . $group['group_year'])) ?>
                        — <?= h($group['direction']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if (isset($errors['group_id'])): ?>
                <p class="field-error"><?= h($errors['group_id']) ?></p>
            <?php endif; ?>
        </div>

        <div class="form-actions">
            <button class="button primary" type="submit">Сохранить</button>
            <a class="button secondary" href="<?= h(indexUrl($returnGroupId)) ?>">Отмена</a>
        </div>
    </form>
</main>
</body>
</html>
