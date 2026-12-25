<?php

declare(strict_types=1);

/**
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function mapExamRow(array $row): array
{
    $course = (int)$row['course'];
    $suffix = (int)$row['group_suffix'];

    return [
        'ID' => (int)$row['ID'],
        'student_id' => (int)$row['student_id'],
        'course_id' => (int)$row['course_id'],
        'course' => $course,
        'assessment_date' => (string)$row['assessment_date'],
        'assessment_date_ru' => formatDateRu((string)$row['assessment_date']),
        'points' => (int)$row['points'],
        'grade' => $row['grade'] !== null ? (int)$row['grade'] : null,
        'is_passed' => $row['is_passed'] !== null ? (int)$row['is_passed'] : null,
        'course_name' => (string)$row['course_name'],
        'certification_type' => (string)$row['certification_type'],
        'student_full_name' => studentFullName($row),
        'student_group_id' => (int)$row['group_id'],
        'direction_id' => (int)$row['direction_id'],
        'direction' => (string)$row['direction'],
        'group_suffix' => $suffix,
        'group_year' => (int)$row['group_year'],
        'group_at_exam' => formatGroupNumber($course, $suffix),
    ];
}

/**
 * Экзамены студента в хронологическом порядке: от ранних к поздним.
 *
 * @return list<array<string, mixed>>
 */
function fetchExamResults(PDO $database, int $studentId): array
{
    $statement = $database->prepare(
        "SELECT gr.ID,
                gr.student_id,
                gr.course_id,
                gr.course,
                gr.assessment_date,
                gr.points,
                gr.grade,
                gr.is_passed,
                c.course_name,
                c.certification_type,
                s.first_name,
                s.second_name,
                s.middle_name,
                s.group_id,
                g.group_suffix,
                g.group_year,
                g.direction_id,
                d.field_name AS direction
         FROM Grades AS gr
         INNER JOIN Curriculum AS c ON c.ID = gr.course_id
         INNER JOIN Students AS s ON s.ID = gr.student_id
         INNER JOIN Groups AS g ON g.ID = s.group_id
         INNER JOIN Directions AS d ON d.ID = g.direction_id
         WHERE gr.student_id = :student_id
           AND c.certification_type = 'exam'
         ORDER BY gr.assessment_date ASC, gr.ID ASC"
    );
    $statement->bindValue(':student_id', $studentId, PDO::PARAM_INT);
    $statement->execute();

    $exams = [];
    foreach ($statement->fetchAll() as $row) {
        $exams[] = mapExamRow($row);
    }

    return $exams;
}

/**
 * @return array<string, mixed>|null
 */
function fetchExamById(PDO $database, int $examId): ?array
{
    $statement = $database->prepare(
        "SELECT gr.ID,
                gr.student_id,
                gr.course_id,
                gr.course,
                gr.assessment_date,
                gr.points,
                gr.grade,
                gr.is_passed,
                c.course_name,
                c.certification_type,
                s.first_name,
                s.second_name,
                s.middle_name,
                s.group_id,
                g.group_suffix,
                g.group_year,
                g.direction_id,
                d.field_name AS direction
         FROM Grades AS gr
         INNER JOIN Curriculum AS c ON c.ID = gr.course_id
         INNER JOIN Students AS s ON s.ID = gr.student_id
         INNER JOIN Groups AS g ON g.ID = s.group_id
         INNER JOIN Directions AS d ON d.ID = g.direction_id
         WHERE gr.ID = :id"
    );
    $statement->bindValue(':id', $examId, PDO::PARAM_INT);
    $statement->execute();

    $row = $statement->fetch();

    return $row === false ? null : mapExamRow($row);
}

/**
 * @param array{student_id: int, course_id: int, course: int, assessment_date: string, points: int, grade: int} $data
 */
function createExam(PDO $database, array $data): int
{
    $statement = $database->prepare(
        'INSERT INTO Grades (student_id, course_id, course, assessment_date, points, grade, is_passed)
         VALUES (:student_id, :course_id, :course, :assessment_date, :points, :grade, NULL)'
    );
    $statement->bindValue(':student_id', $data['student_id'], PDO::PARAM_INT);
    $statement->bindValue(':course_id', $data['course_id'], PDO::PARAM_INT);
    $statement->bindValue(':course', $data['course'], PDO::PARAM_INT);
    $statement->bindValue(':assessment_date', $data['assessment_date']);
    $statement->bindValue(':points', $data['points'], PDO::PARAM_INT);
    $statement->bindValue(':grade', $data['grade'], PDO::PARAM_INT);
    $statement->execute();

    return (int)$database->lastInsertId();
}

/**
 * @param array{student_id: int, course_id: int, course: int, assessment_date: string, points: int, grade: int} $data
 */
function updateExam(PDO $database, int $examId, array $data): void
{
    $statement = $database->prepare(
        'UPDATE Grades
         SET student_id = :student_id,
             course_id = :course_id,
             course = :course,
             assessment_date = :assessment_date,
             points = :points,
             grade = :grade,
             is_passed = NULL
         WHERE ID = :id'
    );
    $statement->bindValue(':student_id', $data['student_id'], PDO::PARAM_INT);
    $statement->bindValue(':course_id', $data['course_id'], PDO::PARAM_INT);
    $statement->bindValue(':course', $data['course'], PDO::PARAM_INT);
    $statement->bindValue(':assessment_date', $data['assessment_date']);
    $statement->bindValue(':points', $data['points'], PDO::PARAM_INT);
    $statement->bindValue(':grade', $data['grade'], PDO::PARAM_INT);
    $statement->bindValue(':id', $examId, PDO::PARAM_INT);
    $statement->execute();
}

function deleteExam(PDO $database, int $examId): void
{
    $statement = $database->prepare('DELETE FROM Grades WHERE ID = :id');
    $statement->bindValue(':id', $examId, PDO::PARAM_INT);
    $statement->execute();
}

function duplicateExamExists(
    PDO $database,
    int $studentId,
    int $curriculumId,
    ?int $exceptExamId = null
): bool {
    $query = 'SELECT 1 FROM Grades
              WHERE student_id = :student_id
                AND course_id = :course_id';
    if ($exceptExamId !== null) {
        $query .= ' AND ID != :except_id';
    }
    $query .= ' LIMIT 1';

    $statement = $database->prepare($query);
    $statement->bindValue(':student_id', $studentId, PDO::PARAM_INT);
    $statement->bindValue(':course_id', $curriculumId, PDO::PARAM_INT);
    if ($exceptExamId !== null) {
        $statement->bindValue(':except_id', $exceptExamId, PDO::PARAM_INT);
    }
    $statement->execute();

    return $statement->fetchColumn() !== false;
}
