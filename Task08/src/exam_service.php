<?php

declare(strict_types=1);

/**
 * @param array<string, mixed> $raw
 * @return array{
 *     data: array{student_id: int, course_id: int, course: int, assessment_date: string, points: int, grade: int}|null,
 *     errors: array<string, string>,
 *     form: array<string, string>
 * }
 */
function validateExamInput(
    PDO $database,
    array $raw,
    ?int $editingExamId = null,
    ?DateTimeImmutable $today = null
): array {
    $today ??= todayDate();
    $todayString = $today->format('Y-m-d');
    $academicStart = currentAcademicStartYear($today);

    $form = [
        'course' => normalizeText($raw['course'] ?? ''),
        'group_id' => normalizeText($raw['group_id'] ?? ''),
        'student_id' => normalizeText($raw['student_id'] ?? ''),
        'curriculum_id' => normalizeText($raw['curriculum_id'] ?? ''),
        'assessment_date' => normalizeText($raw['assessment_date'] ?? ''),
        'points' => normalizeText($raw['points'] ?? ''),
    ];

    $errors = [];

    $course = parsePositiveInt($form['course']);
    if ($course === null || $course > 6) {
        $errors['course'] = 'Выберите курс с 1 по 6.';
        $course = null;
    }

    $groupId = parsePositiveInt($form['group_id']);
    $group = null;
    if ($groupId === null) {
        $errors['group_id'] = 'Выберите группу из списка.';
    } else {
        $group = fetchGroupById($database, $groupId, $today);
        if ($group === null) {
            $errors['group_id'] = 'Группа не найдена.';
        }
    }

    $studentId = parsePositiveInt($form['student_id']);
    $student = null;
    if ($studentId === null) {
        $errors['student_id'] = 'Выберите студента из списка.';
    } else {
        $student = fetchStudentById($database, $studentId, $today);
        if ($student === null) {
            $errors['student_id'] = 'Студент не найден.';
        }
    }

    if ($group !== null && $student !== null && $student['group_id'] !== $group['ID']) {
        $errors['student_id'] = 'Студент не относится к выбранной группе.';
    }

    if (
        $group !== null
        && $course !== null
        && $group['group_year'] + $course - 1 > $academicStart
    ) {
        $errors['group_id'] = 'Эта группа ещё не училась на выбранном курсе.';
    }

    $curriculumId = parsePositiveInt($form['curriculum_id']);
    $curriculum = null;
    if ($curriculumId === null) {
        $errors['curriculum_id'] = 'Выберите дисциплину из списка.';
    } else {
        $curriculum = fetchCurriculumById($database, $curriculumId);
        if ($curriculum === null) {
            $errors['curriculum_id'] = 'Дисциплина не найдена.';
        } else {
            if ($curriculum['certification_type'] !== 'exam') {
                $errors['curriculum_id'] = 'В этом разделе можно сохранять только результаты экзаменов, а не зачётов.';
            }
            if ($group !== null && $curriculum['direction_id'] !== $group['direction_id']) {
                $errors['curriculum_id'] = 'Дисциплина не относится к направлению выбранной группы.';
            }
            if ($course !== null && $curriculum['course'] !== $course) {
                $errors['curriculum_id'] = 'Дисциплина не относится к выбранному курсу.';
            }
        }
    }

    if (!isValidIsoDate($form['assessment_date'])) {
        $errors['assessment_date'] = 'Укажите дату экзамена в формате ГГГГ-ММ-ДД.';
    } elseif ($form['assessment_date'] > $todayString) {
        $errors['assessment_date'] = 'Дата экзамена не может быть в будущем.';
    } elseif ($group !== null && $course !== null) {
        $bounds = courseAcademicYearBounds($group['group_year'], $course);
        if ($form['assessment_date'] < $bounds['start'] || $form['assessment_date'] > $bounds['end']) {
            $startYear = $group['group_year'] + $course - 1;
            $errors['assessment_date'] = sprintf(
                'Для %d курса этой группы дата должна входить в учебный год %s (%s — %s).',
                $course,
                formatAcademicYear($startYear),
                formatDateRu($bounds['start']),
                formatDateRu($bounds['end'])
            );
        }
    }

    $points = null;
    if (!preg_match('/^\d{1,3}$/', $form['points'])) {
        $errors['points'] = 'Введите целое число баллов от 0 до 100.';
    } else {
        $points = (int)$form['points'];
        if ($points < 0 || $points > 100) {
            $errors['points'] = 'Баллы должны быть в диапазоне от 0 до 100.';
            $points = null;
        }
    }

    if (
        $student !== null
        && $group !== null
        && $curriculum !== null
        && $student['group_id'] === $group['ID']
        && $curriculum['certification_type'] === 'exam'
        && duplicateExamExists($database, $student['ID'], $curriculum['ID'], $editingExamId)
    ) {
        $errors['curriculum_id'] = 'У этого студента уже есть результат по выбранной дисциплине. Отредактируйте существующую запись.';
    }

    if ($errors !== [] || $student === null || $curriculum === null || $course === null || $points === null) {
        return ['data' => null, 'errors' => $errors, 'form' => $form];
    }

    return [
        'data' => [
            'student_id' => $student['ID'],
            'course_id' => $curriculum['ID'],
            'course' => $course,
            'assessment_date' => $form['assessment_date'],
            'points' => $points,
            'grade' => calculateGrade($points),
        ],
        'errors' => [],
        'form' => $form,
    ];
}
