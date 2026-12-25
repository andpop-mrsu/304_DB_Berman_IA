<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$database = createDatabase();
$today = todayDate();
$todayString = $today->format('Y-m-d');
$maxCourse = maximumAvailableCourse($database, $today);
$groups = fetchGroups($database, $today);
$groupsById = [];
foreach ($groups as $group) {
    $groupsById[$group['ID']] = $group;
}

$flashes = pullFlashes();
$errors = [];
$generalError = null;

$examId = null;
$rawExamId = $_GET['id'] ?? null;
if ($rawExamId !== null && $rawExamId !== '') {
    $examId = parsePositiveInt($rawExamId);
    if ($examId === null) {
        setFlash('error', 'Некорректный идентификатор результата экзамена.');
        redirect(indexUrl());
    }
}

$editingExam = null;
if ($examId !== null) {
    $editingExam = fetchExamById($database, $examId);
    if ($editingExam === null || $editingExam['certification_type'] !== 'exam') {
        setFlash('error', 'Результат экзамена не найден.');
        redirect(indexUrl());
    }
}

$returnGroupId = parsePositiveInt($_GET['group'] ?? null);
if ($returnGroupId !== null && !isset($groupsById[$returnGroupId])) {
    $returnGroupId = null;
}

$prefillStudent = null;
if ($editingExam === null) {
    $rawStudentId = $_GET['student_id'] ?? null;
    if ($rawStudentId !== null && $rawStudentId !== '') {
        $prefillStudentId = parsePositiveInt($rawStudentId);
        if ($prefillStudentId === null) {
            setFlash('error', 'Некорректный идентификатор студента.');
            redirect(indexUrl($returnGroupId));
        }

        $prefillStudent = fetchStudentById($database, $prefillStudentId, $today);
        if ($prefillStudent === null) {
            setFlash('error', 'Студент не найден.');
            redirect(indexUrl($returnGroupId));
        }
    }
}

$actionUrl = buildUrl('exam_form.php', [
    'id' => $examId,
    'group' => $returnGroupId,
]);

$form = [
    'course' => (string)($editingExam['course'] ?? ''),
    'group_id' => (string)($editingExam['student_group_id'] ?? ''),
    'student_id' => (string)($editingExam['student_id'] ?? ''),
    'curriculum_id' => (string)($editingExam['course_id'] ?? ''),
    'assessment_date' => (string)($editingExam['assessment_date'] ?? $todayString),
    'points' => (string)($editingExam['points'] ?? ''),
];

if ($editingExam === null) {
    if ($prefillStudent !== null) {
        $studentCourse = max(1, min($maxCourse, $prefillStudent['group']['current_course']));
        $form['course'] = (string)$studentCourse;
        $form['group_id'] = (string)$prefillStudent['group_id'];
        $form['student_id'] = (string)$prefillStudent['ID'];
    } else {
        $defaultCourse = 1;
        if ($returnGroupId !== null) {
            $returnGroup = $groupsById[$returnGroupId];
            $defaultCourse = max(1, min($maxCourse, $returnGroup['current_course']));
        }
        $form['course'] = (string)$defaultCourse;
        $form['group_id'] = $returnGroupId !== null ? (string)$returnGroupId : '';
    }
}

$isRefreshRequest = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken();

    $action = $_POST['action'] ?? 'save';

    if ($action === 'refresh') {
        $isRefreshRequest = true;

        $form = [
            'course' => normalizeText($_POST['course'] ?? ''),
            'group_id' => normalizeText($_POST['group_id'] ?? ''),
            'student_id' => normalizeText($_POST['student_id'] ?? ''),
            'curriculum_id' => normalizeText($_POST['curriculum_id'] ?? ''),
            'assessment_date' => normalizeText($_POST['assessment_date'] ?? ''),
            'points' => normalizeText($_POST['points'] ?? ''),
        ];

        $submittedCourse = parsePositiveInt($form['course']);
        if ($submittedCourse === null || $submittedCourse > $maxCourse) {
            $form['course'] = '1';
        }
    } else {
        $validation = validateExamInput($database, $_POST, $examId, $today);
        $errors = $validation['errors'];
        $form = $validation['form'];

        if ($validation['data'] !== null) {
            $data = $validation['data'];

            try {
                if ($editingExam !== null) {
                    updateExam($database, $examId, $data);
                    setFlash('success', 'Результат экзамена обновлён.');
                } else {
                    createExam($database, $data);
                    setFlash('success', 'Результат экзамена добавлен.');
                }

                redirect(buildUrl('exam_results.php', [
                    'student_id' => $data['student_id'],
                    'group' => $returnGroupId,
                ]));
            } catch (PDOException $exception) {
                error_log('[Task08] ' . $exception->getMessage());
                $generalError = 'Не удалось сохранить результат экзамена. Проверьте выбранные значения и повторите попытку.';
            }
        }
    }
}

// Приводим выбранные значения к тем, которые реально доступны для текущего курса и группы.
$renderedCourse = parsePositiveInt($form['course']);
if ($renderedCourse === null || $renderedCourse > $maxCourse) {
    $renderedCourse = 1;
}

$availableGroups = fetchGroupsAvailableForCourse($database, $renderedCourse, $today);
$availableGroupsById = [];
foreach ($availableGroups as $group) {
    $availableGroupsById[$group['ID']] = $group;
}

$groupCandidate = parsePositiveInt($form['group_id']);
$selectedGroup = $groupCandidate !== null ? ($availableGroupsById[$groupCandidate] ?? null) : null;

$students = $selectedGroup !== null
    ? fetchStudentsByGroup($database, $selectedGroup['ID'])
    : [];
$studentsById = [];
foreach ($students as $student) {
    $studentsById[$student['ID']] = $student;
}

$studentCandidate = parsePositiveInt($form['student_id']);
$selectedStudent = $studentCandidate !== null ? ($studentsById[$studentCandidate] ?? null) : null;

$subjects = $selectedGroup !== null
    ? fetchExamCurriculumForDirectionAndCourse(
        $database,
        $selectedGroup['direction_id'],
        $renderedCourse
    )
    : [];
$subjectsById = [];
foreach ($subjects as $subject) {
    $subjectsById[$subject['ID']] = $subject;
}

$curriculumCandidate = parsePositiveInt($form['curriculum_id']);
$selectedCurriculum = $curriculumCandidate !== null ? ($subjectsById[$curriculumCandidate] ?? null) : null;

$assessmentDate = normalizeText($form['assessment_date']);
$points = normalizeText($form['points']);

$dateMin = null;
$dateMax = null;

if ($selectedGroup !== null) {
    $bounds = courseAcademicYearBounds($selectedGroup['group_year'], $renderedCourse);
    $dateMin = $bounds['start'];
    $dateMax = min($bounds['end'], $todayString);

    if (
        $isRefreshRequest
        && (
            !isValidIsoDate($assessmentDate)
            || $assessmentDate < $dateMin
            || $assessmentDate > $dateMax
        )
    ) {
        $assessmentDate = ($todayString >= $dateMin && $todayString <= $dateMax)
            ? $todayString
            : $dateMax;
    }
}

$backStudentId = $editingExam['student_id'] ?? $prefillStudent['ID'] ?? null;
$backUrl = $backStudentId !== null
    ? buildUrl('exam_results.php', ['student_id' => $backStudentId, 'group' => $returnGroupId])
    : indexUrl($returnGroupId);

$gradePreview = null;
if (preg_match('/^\d{1,3}$/', $points) && (int)$points <= 100) {
    $gradePreview = calculateGrade((int)$points);
}

$autoRefresh = "document.getElementById('refresh-button').click()";
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $editingExam !== null ? 'Редактирование экзамена' : 'Новый результат экзамена' ?> — Учёт успеваемости</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<main class="page narrow">
    <p><a class="back-link" href="<?= h($backUrl) ?>">← Назад</a></p>
    <header class="page-header">
        <div>
            <h1><?= $editingExam !== null ? 'Редактирование результата экзамена' : 'Добавление результата экзамена' ?></h1>
            <p class="muted">
                Списки заполняются из базы данных. Номер группы показан таким, каким он был на выбранном курсе.
            </p>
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
            <label for="course">Курс <span class="required">*</span></label>
            <select id="course" name="course" onchange="<?= h($autoRefresh) ?>">
                <?php for ($course = 1; $course <= $maxCourse; $course++): ?>
                    <option value="<?= h($course) ?>" <?= $renderedCourse === $course ? 'selected' : '' ?>>
                        <?= h($course) ?> курс
                    </option>
                <?php endfor; ?>
            </select>
            <?php if (isset($errors['course'])): ?>
                <p class="field-error"><?= h($errors['course']) ?></p>
            <?php endif; ?>
        </div>

        <div class="field">
            <label for="group_id">Группа на выбранном курсе <span class="required">*</span></label>
            <select id="group_id" name="group_id" onchange="<?= h($autoRefresh) ?>">
                <option value="">— выберите группу —</option>
                <?php foreach ($availableGroups as $group): ?>
                    <option value="<?= h($group['ID']) ?>"
                        <?= $selectedGroup !== null && $selectedGroup['ID'] === $group['ID'] ? 'selected' : '' ?>>
                        <?= h($group['number_at_course']) ?> — <?= h($group['direction']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if (isset($errors['group_id'])): ?>
                <p class="field-error"><?= h($errors['group_id']) ?></p>
            <?php endif; ?>
        </div>

        <div class="field">
            <label for="student_id">Студент (фамилия и имя) <span class="required">*</span></label>
            <select id="student_id" name="student_id" onchange="<?= h($autoRefresh) ?>"
                <?= $selectedGroup === null ? 'disabled' : '' ?>>
                <option value="">
                    <?= $selectedGroup === null ? 'Сначала выберите группу' : '— выберите студента —' ?>
                </option>
                <?php foreach ($students as $student): ?>
                    <option value="<?= h($student['ID']) ?>"
                        <?= $selectedStudent !== null && $selectedStudent['ID'] === $student['ID'] ? 'selected' : '' ?>>
                        <?= h($student['full_name']) ?> (билет №<?= h($student['ID']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if ($selectedGroup !== null && $students === []): ?>
                <p class="hint">В выбранной группе нет студентов.</p>
            <?php endif; ?>
            <?php if (isset($errors['student_id'])): ?>
                <p class="field-error"><?= h($errors['student_id']) ?></p>
            <?php endif; ?>
        </div>

        <div class="field">
            <label for="curriculum_id">Дисциплина <span class="required">*</span></label>
            <select id="curriculum_id" name="curriculum_id"
                <?= $selectedGroup === null ? 'disabled' : '' ?>>
                <option value="">
                    <?= $selectedGroup === null ? 'Сначала выберите группу' : '— выберите дисциплину —' ?>
                </option>
                <?php foreach ($subjects as $subject): ?>
                    <option value="<?= h($subject['ID']) ?>"
                        <?= $selectedCurriculum !== null && $selectedCurriculum['ID'] === $subject['ID'] ? 'selected' : '' ?>>
                        <?= h($subject['course_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if ($selectedGroup !== null && $subjects === []): ?>
                <p class="hint">Для этой группы на выбранном курсе нет экзаменационных дисциплин.</p>
            <?php endif; ?>
            <?php if (isset($errors['curriculum_id'])): ?>
                <p class="field-error"><?= h($errors['curriculum_id']) ?></p>
            <?php endif; ?>
        </div>

        <div class="field">
            <label for="assessment_date">Дата экзамена <span class="required">*</span></label>
            <input type="date" id="assessment_date" name="assessment_date"
                   value="<?= h($assessmentDate) ?>"
                   <?= $dateMin !== null ? 'min="' . h($dateMin) . '"' : '' ?>
                   <?= $dateMax !== null ? 'max="' . h($dateMax) . '"' : '' ?>>
            <?php if ($dateMin !== null && $dateMax !== null): ?>
                <p class="hint">Допустимый период: <?= h(formatDateRu($dateMin)) ?> — <?= h(formatDateRu($dateMax)) ?>.</p>
            <?php endif; ?>
            <?php if (isset($errors['assessment_date'])): ?>
                <p class="field-error"><?= h($errors['assessment_date']) ?></p>
            <?php endif; ?>
        </div>

        <div class="field">
            <label for="points">Баллы (0–100) <span class="required">*</span></label>
            <input type="number" id="points" name="points" min="0" max="100" step="1"
                   value="<?= h($points) ?>">
            <p class="hint">
                Оценка определяется автоматически: 86–100 → 5, 71–85 → 4, 51–70 → 3, 0–50 → 2.
                <?php if ($gradePreview !== null): ?>
                    Для введённых баллов получится оценка <strong><?= h($gradePreview) ?></strong>.
                <?php endif; ?>
            </p>
            <?php if (isset($errors['points'])): ?>
                <p class="field-error"><?= h($errors['points']) ?></p>
            <?php endif; ?>
        </div>

        <div class="form-actions">
            <button class="button primary" type="submit" name="action" value="save">Сохранить</button>
            <button class="button secondary" type="submit" id="refresh-button"
                    name="action" value="refresh">Обновить списки</button>
            <a class="button secondary" href="<?= h($backUrl) ?>">Отмена</a>
        </div>
    </form>
</main>
</body>
</html>
