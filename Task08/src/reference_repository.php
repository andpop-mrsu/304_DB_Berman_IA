<?php

declare(strict_types=1);

/**
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function mapGroupRow(array $row, ?DateTimeImmutable $today = null): array
{
    $groupYear = (int)$row['group_year'];
    $suffix = (int)$row['group_suffix'];
    $currentCourse = currentCourseForGroupYear($groupYear, $today);

    return [
        'ID' => (int)$row['ID'],
        'direction_id' => (int)$row['direction_id'],
        'direction' => (string)$row['direction'],
        'group_suffix' => $suffix,
        'group_year' => $groupYear,
        'current_course' => $currentCourse,
        'current_number' => $currentCourse >= 1 ? formatGroupNumber($currentCourse, $suffix) : null,
    ];
}

/**
 * @return list<array<string, mixed>>
 */
function fetchGroups(PDO $database, ?DateTimeImmutable $today = null): array
{
    $statement = $database->query(
        'SELECT g.ID,
                g.direction_id,
                g.group_suffix,
                g.group_year,
                d.field_name AS direction
         FROM Groups AS g
         INNER JOIN Directions AS d ON d.ID = g.direction_id
         ORDER BY g.group_year DESC, g.group_suffix ASC, d.field_name ASC'
    );

    $groups = [];
    foreach ($statement->fetchAll() as $row) {
        $groups[] = mapGroupRow($row, $today);
    }

    return $groups;
}

/**
 * @return array<string, mixed>|null
 */
function fetchGroupById(PDO $database, int $groupId, ?DateTimeImmutable $today = null): ?array
{
    $statement = $database->prepare(
        'SELECT g.ID,
                g.direction_id,
                g.group_suffix,
                g.group_year,
                d.field_name AS direction
         FROM Groups AS g
         INNER JOIN Directions AS d ON d.ID = g.direction_id
         WHERE g.ID = :id'
    );
    $statement->bindValue(':id', $groupId, PDO::PARAM_INT);
    $statement->execute();

    $row = $statement->fetch();

    return $row === false ? null : mapGroupRow($row, $today);
}

/**
 * Группы, которые к текущему моменту уже дошли до указанного курса.
 * Номер группы показывается таким, каким он был на этом курсе.
 *
 * @return list<array<string, mixed>>
 */
function fetchGroupsAvailableForCourse(PDO $database, int $course, ?DateTimeImmutable $today = null): array
{
    if ($course < 1 || $course > 6) {
        return [];
    }

    $currentAcademicStart = currentAcademicStartYear($today);
    $groups = [];

    foreach (fetchGroups($database, $today) as $group) {
        if ($group['group_year'] + $course - 1 > $currentAcademicStart) {
            continue;
        }

        $group['number_at_course'] = formatGroupNumber($course, $group['group_suffix']);
        $groups[] = $group;
    }

    usort(
        $groups,
        static fn (array $left, array $right): int =>
            [$left['number_at_course'], $left['direction'], $left['group_year']]
            <=> [$right['number_at_course'], $right['direction'], $right['group_year']]
    );

    return $groups;
}

/**
 * @return list<array<string, mixed>>
 */
function fetchStudentsByGroup(PDO $database, int $groupId): array
{
    $statement = $database->prepare(
        'SELECT ID, group_id, first_name, second_name, middle_name, birthday, gender
         FROM Students
         WHERE group_id = :group_id
         ORDER BY second_name, first_name, middle_name, ID'
    );
    $statement->bindValue(':group_id', $groupId, PDO::PARAM_INT);
    $statement->execute();

    $students = [];
    foreach ($statement->fetchAll() as $row) {
        $row['ID'] = (int)$row['ID'];
        $row['group_id'] = (int)$row['group_id'];
        $row['full_name'] = studentFullName($row);
        $students[] = $row;
    }

    return $students;
}

/**
 * @return list<array<string, mixed>>
 */
function fetchExamCurriculumForDirectionAndCourse(PDO $database, int $directionId, int $course): array
{
    $statement = $database->prepare(
        "SELECT ID, direction_id, course, course_name, lecture_hours, practic_hours
         FROM Curriculum
         WHERE direction_id = :direction_id
           AND course = :course
           AND certification_type = 'exam'
         ORDER BY course_name, ID"
    );
    $statement->bindValue(':direction_id', $directionId, PDO::PARAM_INT);
    $statement->bindValue(':course', $course, PDO::PARAM_INT);
    $statement->execute();

    $subjects = [];
    foreach ($statement->fetchAll() as $row) {
        $row['ID'] = (int)$row['ID'];
        $row['direction_id'] = (int)$row['direction_id'];
        $row['course'] = (int)$row['course'];
        $subjects[] = $row;
    }

    return $subjects;
}

/**
 * @return array<string, mixed>|null
 */
function fetchCurriculumById(PDO $database, int $curriculumId): ?array
{
    $statement = $database->prepare(
        'SELECT ID, direction_id, course, course_name, certification_type
         FROM Curriculum
         WHERE ID = :id'
    );
    $statement->bindValue(':id', $curriculumId, PDO::PARAM_INT);
    $statement->execute();

    $row = $statement->fetch();

    if ($row === false) {
        return null;
    }

    $row['ID'] = (int)$row['ID'];
    $row['direction_id'] = (int)$row['direction_id'];
    $row['course'] = (int)$row['course'];

    return $row;
}

function maximumAvailableCourse(PDO $database, ?DateTimeImmutable $today = null): int
{
    $maximum = 0;

    foreach (fetchGroups($database, $today) as $group) {
        $maximum = max($maximum, $group['current_course']);
    }

    return max(1, $maximum);
}
