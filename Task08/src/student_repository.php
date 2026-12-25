<?php

declare(strict_types=1);

/**
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function mapStudentRow(array $row, ?DateTimeImmutable $today = null): array
{
    $group = mapGroupRow([
        'ID' => $row['group_id'],
        'direction_id' => $row['direction_id'],
        'direction' => $row['direction'],
        'group_suffix' => $row['group_suffix'],
        'group_year' => $row['group_year'],
    ], $today);

    return [
        'ID' => (int)$row['ID'],
        'group_id' => (int)$row['group_id'],
        'first_name' => (string)$row['first_name'],
        'second_name' => (string)$row['second_name'],
        'middle_name' => $row['middle_name'] !== null ? (string)$row['middle_name'] : null,
        'birthday' => (string)$row['birthday'],
        'gender' => (string)$row['gender'],
        'full_name' => studentFullName($row),
        'group' => $group,
        'direction' => $group['direction'],
        'group_number' => $group['current_number'],
    ];
}

/**
 * @return list<array<string, mixed>>
 */
function fetchStudentsForList(
    PDO $database,
    ?int $groupId = null,
    ?DateTimeImmutable $today = null
): array {
    $today ??= todayDate();
    $academicStart = currentAcademicStartYear($today);

    $query = 'SELECT s.ID,
                     s.group_id,
                     s.first_name,
                     s.second_name,
                     s.middle_name,
                     s.birthday,
                     s.gender,
                     g.direction_id,
                     g.group_suffix,
                     g.group_year,
                     d.field_name AS direction
              FROM Students AS s
              INNER JOIN Groups AS g ON g.ID = s.group_id
              INNER JOIN Directions AS d ON d.ID = g.direction_id';

    if ($groupId !== null) {
        $query .= ' WHERE s.group_id = :group_id';
    }

    $query .= ' ORDER BY (:academic_start - g.group_year + 1) ASC,
                         g.group_suffix ASC,
                         s.second_name ASC,
                         s.first_name ASC,
                         s.middle_name ASC,
                         s.ID ASC';

    $statement = $database->prepare($query);
    $statement->bindValue(':academic_start', $academicStart, PDO::PARAM_INT);

    if ($groupId !== null) {
        $statement->bindValue(':group_id', $groupId, PDO::PARAM_INT);
    }

    $statement->execute();

    $students = [];
    foreach ($statement->fetchAll() as $row) {
        $students[] = mapStudentRow($row, $today);
    }

    return $students;
}

/**
 * @return array<string, mixed>|null
 */
function fetchStudentById(PDO $database, int $studentId, ?DateTimeImmutable $today = null): ?array
{
    $statement = $database->prepare(
        'SELECT s.ID,
                s.group_id,
                s.first_name,
                s.second_name,
                s.middle_name,
                s.birthday,
                s.gender,
                g.direction_id,
                g.group_suffix,
                g.group_year,
                d.field_name AS direction
         FROM Students AS s
         INNER JOIN Groups AS g ON g.ID = s.group_id
         INNER JOIN Directions AS d ON d.ID = g.direction_id
         WHERE s.ID = :id'
    );
    $statement->bindValue(':id', $studentId, PDO::PARAM_INT);
    $statement->execute();

    $row = $statement->fetch();

    return $row === false ? null : mapStudentRow($row, $today);
}

/**
 * @param array{group_id: int, first_name: string, second_name: string, middle_name: ?string, birthday: string, gender: string} $data
 */
function createStudent(PDO $database, array $data): int
{
    $statement = $database->prepare(
        'INSERT INTO Students (group_id, first_name, second_name, middle_name, birthday, gender)
         VALUES (:group_id, :first_name, :second_name, :middle_name, :birthday, :gender)'
    );
    $statement->bindValue(':group_id', $data['group_id'], PDO::PARAM_INT);
    $statement->bindValue(':first_name', $data['first_name']);
    $statement->bindValue(':second_name', $data['second_name']);
    $statement->bindValue(':middle_name', $data['middle_name'], $data['middle_name'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $statement->bindValue(':birthday', $data['birthday']);
    $statement->bindValue(':gender', $data['gender']);
    $statement->execute();

    return (int)$database->lastInsertId();
}

/**
 * @param array{group_id: int, first_name: string, second_name: string, middle_name: ?string, birthday: string, gender: string} $data
 */
function updateStudent(PDO $database, int $studentId, array $data): void
{
    $statement = $database->prepare(
        'UPDATE Students
         SET group_id = :group_id,
             first_name = :first_name,
             second_name = :second_name,
             middle_name = :middle_name,
             birthday = :birthday,
             gender = :gender
         WHERE ID = :id'
    );
    $statement->bindValue(':group_id', $data['group_id'], PDO::PARAM_INT);
    $statement->bindValue(':first_name', $data['first_name']);
    $statement->bindValue(':second_name', $data['second_name']);
    $statement->bindValue(':middle_name', $data['middle_name'], $data['middle_name'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $statement->bindValue(':birthday', $data['birthday']);
    $statement->bindValue(':gender', $data['gender']);
    $statement->bindValue(':id', $studentId, PDO::PARAM_INT);
    $statement->execute();
}

function deleteStudent(PDO $database, int $studentId): void
{
    $statement = $database->prepare('DELETE FROM Students WHERE ID = :id');
    $statement->bindValue(':id', $studentId, PDO::PARAM_INT);
    $statement->execute();
}

function countStudentGrades(PDO $database, int $studentId): int
{
    $statement = $database->prepare('SELECT COUNT(*) FROM Grades WHERE student_id = :student_id');
    $statement->bindValue(':student_id', $studentId, PDO::PARAM_INT);
    $statement->execute();

    return (int)$statement->fetchColumn();
}

function countStudentExams(PDO $database, int $studentId): int
{
    $statement = $database->prepare(
        "SELECT COUNT(*)
         FROM Grades AS gr
         INNER JOIN Curriculum AS c ON c.ID = gr.course_id
         WHERE gr.student_id = :student_id
           AND c.certification_type = 'exam'"
    );
    $statement->bindValue(':student_id', $studentId, PDO::PARAM_INT);
    $statement->execute();

    return (int)$statement->fetchColumn();
}
