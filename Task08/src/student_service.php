<?php

declare(strict_types=1);

/**
 * @param array<string, mixed> $raw
 * @param array<string, mixed>|null $existingStudent
 * @return array{
 *     data: array{group_id: int, first_name: string, second_name: string, middle_name: ?string, birthday: string, gender: string}|null,
 *     errors: array<string, string>,
 *     form: array<string, string>
 * }
 */
function validateStudentInput(
    PDO $database,
    array $raw,
    ?array $existingStudent = null,
    ?DateTimeImmutable $today = null
): array {
    $today ??= todayDate();

    $form = [
        'second_name' => normalizeText($raw['second_name'] ?? ''),
        'first_name' => normalizeText($raw['first_name'] ?? ''),
        'middle_name' => normalizeText($raw['middle_name'] ?? ''),
        'birthday' => normalizeText($raw['birthday'] ?? ''),
        'gender' => normalizeText($raw['gender'] ?? ''),
        'group_id' => normalizeText($raw['group_id'] ?? ''),
    ];

    $errors = [];

    if (!isValidNamePart($form['second_name'])) {
        $errors['second_name'] = 'Укажите фамилию (непустая строка до 100 символов).';
    }

    if (!isValidNamePart($form['first_name'])) {
        $errors['first_name'] = 'Укажите имя (непустая строка до 100 символов).';
    }

    if ($form['middle_name'] !== '' && !isValidNamePart($form['middle_name'])) {
        $errors['middle_name'] = 'Отчество должно быть строкой до 100 символов или оставьте поле пустым.';
    }

    if (!isValidIsoDate($form['birthday'])) {
        $errors['birthday'] = 'Укажите дату рождения в формате ГГГГ-ММ-ДД.';
    } elseif ($form['birthday'] > $today->format('Y-m-d')) {
        $errors['birthday'] = 'Дата рождения не может быть в будущем.';
    } elseif ($form['birthday'] < '1900-01-01') {
        $errors['birthday'] = 'Проверьте дату рождения: она слишком ранняя.';
    }

    if (!in_array($form['gender'], ['male', 'female'], true)) {
        $errors['gender'] = 'Выберите пол.';
    }

    $groupId = parsePositiveInt($form['group_id']);
    $group = null;

    if ($groupId === null) {
        $errors['group_id'] = 'Выберите группу из списка.';
    } else {
        $group = fetchGroupById($database, $groupId, $today);

        if ($group === null) {
            $errors['group_id'] = 'Выбранная группа не найдена в справочнике.';
        }
    }

    if (
        $group !== null
        && $existingStudent !== null
        && (int)$existingStudent['group_id'] !== $groupId
        && countStudentGrades($database, (int)$existingStudent['ID']) > 0
    ) {
        $oldGroup = $existingStudent['group'];

        if (
            $oldGroup['direction_id'] !== $group['direction_id']
            || $oldGroup['group_year'] !== $group['group_year']
        ) {
            $errors['group_id'] = 'Нельзя сменить направление или год набора студенту, у которого уже есть результаты экзаменов.';
        }
    }

    if ($errors !== []) {
        return ['data' => null, 'errors' => $errors, 'form' => $form];
    }

    return [
        'data' => [
            'group_id' => $groupId,
            'first_name' => $form['first_name'],
            'second_name' => $form['second_name'],
            'middle_name' => $form['middle_name'] === '' ? null : $form['middle_name'],
            'birthday' => $form['birthday'],
            'gender' => $form['gender'],
        ],
        'errors' => [],
        'form' => $form,
    ];
}
