<?php

declare(strict_types=1);

namespace CodeLingo\Repositories;

use CodeLingo\Support\Database;
use PDO;
use Throwable;

/** All SQL for instructor management of quizzes, questions and options. */
final class InstructorQuizRepository
{
    public function findByLessonId(int $lessonId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, lesson_id, title, pass_percent, total_marks
               FROM quizzes
              WHERE lesson_id = :lesson_id
              LIMIT 1'
        );
        $stmt->execute(['lesson_id' => $lessonId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** Quiz together with its parent lesson owner for authorisation checks. */
    public function findQuizWithOwner(int $quizId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT q.id, q.lesson_id, q.title, q.pass_percent, q.total_marks,
                    l.title AS lesson_title, l.created_by
               FROM quizzes q
               JOIN lessons l ON l.id = q.lesson_id
              WHERE q.id = :id
              LIMIT 1'
        );
        $stmt->execute(['id' => $quizId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** Question together with its quiz and parent lesson owner. */
    public function findQuestionWithOwner(int $questionId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT qu.id, qu.quiz_id, qu.type, qu.prompt_md, qu.code_snippet,
                    qu.accepted_answers, qu.case_sensitive, qu.explanation_md,
                    qu.points, qu.order_no,
                    q.lesson_id, q.title AS quiz_title,
                    l.created_by
               FROM questions qu
               JOIN quizzes q ON q.id = qu.quiz_id
               JOIN lessons l ON l.id = q.lesson_id
              WHERE qu.id = :id
              LIMIT 1'
        );
        $stmt->execute(['id' => $questionId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** All questions of a quiz in order, including options and correct answers (instructor-only). */
    public function listQuestionsWithOptions(int $quizId): array
    {
        $pdo = Database::connection();

        $stmt = $pdo->prepare(
            'SELECT id, quiz_id, type, prompt_md, code_snippet, accepted_answers,
                    case_sensitive, explanation_md, points, order_no
               FROM questions
              WHERE quiz_id = :quiz_id
              ORDER BY order_no ASC, id ASC'
        );
        $stmt->execute(['quiz_id' => $quizId]);
        $questions = $stmt->fetchAll();

        $optStmt = $pdo->prepare(
            'SELECT o.id, o.question_id, o.option_text, o.is_correct, o.order_no
               FROM question_options o
               JOIN questions q ON q.id = o.question_id
              WHERE q.quiz_id = :quiz_id
              ORDER BY q.order_no ASC, q.id ASC, o.order_no ASC, o.id ASC'
        );
        $optStmt->execute(['quiz_id' => $quizId]);

        $byQuestion = [];
        foreach ($optStmt->fetchAll() as $opt) {
            $byQuestion[(int) $opt['question_id']][] = [
                'id'         => (int) $opt['id'],
                'text'       => $opt['option_text'],
                'is_correct' => (int) $opt['is_correct'] === 1,
                'order_no'   => (int) $opt['order_no'],
            ];
        }

        return array_map(
            static fn (array $row): array => self::hydrateQuestion($row, $byQuestion[(int) $row['id']] ?? []),
            $questions
        );
    }

    /** One question with its options. */
    public function findQuestionFull(int $questionId): ?array
    {
        $pdo = Database::connection();

        $stmt = $pdo->prepare(
            'SELECT id, quiz_id, type, prompt_md, code_snippet, accepted_answers,
                    case_sensitive, explanation_md, points, order_no
               FROM questions
              WHERE id = :id
              LIMIT 1'
        );
        $stmt->execute(['id' => $questionId]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        $optStmt = $pdo->prepare(
            'SELECT id, option_text, is_correct, order_no
               FROM question_options
              WHERE question_id = :question_id
              ORDER BY order_no ASC, id ASC'
        );
        $optStmt->execute(['question_id' => $questionId]);
        $options = array_map(static fn (array $opt): array => [
            'id'         => (int) $opt['id'],
            'text'       => $opt['option_text'],
            'is_correct' => (int) $opt['is_correct'] === 1,
            'order_no'   => (int) $opt['order_no'],
        ], $optStmt->fetchAll());

        return self::hydrateQuestion($row, $options);
    }

    public function createQuiz(int $lessonId, string $title, int $passPercent): int
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO quizzes (lesson_id, title, pass_percent, total_marks)
             VALUES (:lesson_id, :title, :pass_percent, 0)'
        );
        $stmt->execute([
            'lesson_id'    => $lessonId,
            'title'        => $title,
            'pass_percent' => $passPercent,
        ]);

        return (int) $pdo->lastInsertId();
    }

    public function updateQuiz(int $quizId, string $title, int $passPercent): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE quizzes SET title = :title, pass_percent = :pass_percent WHERE id = :id'
        );
        $stmt->execute([
            'title'        => $title,
            'pass_percent' => $passPercent,
            'id'           => $quizId,
        ]);
    }

    public function deleteQuiz(int $quizId): bool
    {
        $stmt = Database::connection()->prepare('DELETE FROM quizzes WHERE id = :id');
        $stmt->execute(['id' => $quizId]);

        return $stmt->rowCount() > 0;
    }

    public function nextQuestionOrderNo(int $quizId): int
    {
        $stmt = Database::connection()->prepare(
            'SELECT COALESCE(MAX(order_no), 0) + 1 FROM questions WHERE quiz_id = :quiz_id'
        );
        $stmt->execute(['quiz_id' => $quizId]);

        return (int) $stmt->fetchColumn();
    }

    /** Inserts a question, its options, and recalculates quizzes.total_marks in one transaction. */
    public function createQuestion(int $quizId, array $data, int $orderNo): int
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'INSERT INTO questions
                    (quiz_id, type, prompt_md, code_snippet, accepted_answers, case_sensitive, explanation_md, points, order_no)
                 VALUES
                    (:quiz_id, :type, :prompt_md, :code_snippet, :accepted_answers, :case_sensitive, :explanation_md, :points, :order_no)'
            );
            $stmt->execute([
                'quiz_id'          => $quizId,
                'type'             => $data['type'],
                'prompt_md'        => $data['prompt_md'],
                'code_snippet'     => $data['code_snippet'],
                'accepted_answers' => $data['accepted_answers'] === []
                    ? null
                    : json_encode($data['accepted_answers'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'case_sensitive'   => $data['case_sensitive'] ? 1 : 0,
                'explanation_md'   => $data['explanation_md'],
                'points'           => $data['points'],
                'order_no'         => $orderNo,
            ]);
            $questionId = (int) $pdo->lastInsertId();

            $this->insertOptions($pdo, $questionId, $data['options']);
            $this->syncTotalMarks($pdo, $quizId);

            $pdo->commit();

            return $questionId;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Updates a question, replaces its options, and recalculates quizzes.total_marks in one transaction. */
    public function updateQuestion(int $questionId, int $quizId, array $data, int $orderNo): void
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'UPDATE questions
                    SET type = :type,
                        prompt_md = :prompt_md,
                        code_snippet = :code_snippet,
                        accepted_answers = :accepted_answers,
                        case_sensitive = :case_sensitive,
                        explanation_md = :explanation_md,
                        points = :points,
                        order_no = :order_no
                  WHERE id = :id'
            );
            $stmt->execute([
                'type'             => $data['type'],
                'prompt_md'        => $data['prompt_md'],
                'code_snippet'     => $data['code_snippet'],
                'accepted_answers' => $data['accepted_answers'] === []
                    ? null
                    : json_encode($data['accepted_answers'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'case_sensitive'   => $data['case_sensitive'] ? 1 : 0,
                'explanation_md'   => $data['explanation_md'],
                'points'           => $data['points'],
                'order_no'         => $orderNo,
                'id'               => $questionId,
            ]);

            $del = $pdo->prepare('DELETE FROM question_options WHERE question_id = :question_id');
            $del->execute(['question_id' => $questionId]);

            $this->insertOptions($pdo, $questionId, $data['options']);
            $this->syncTotalMarks($pdo, $quizId);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Deletes a question and updates quizzes.total_marks in one transaction. */
    public function deleteQuestion(int $questionId, int $quizId): bool
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare('DELETE FROM questions WHERE id = :id');
            $stmt->execute(['id' => $questionId]);
            $deleted = $stmt->rowCount() > 0;

            if ($deleted) {
                $this->syncTotalMarks($pdo, $quizId);
            }

            $pdo->commit();

            return $deleted;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** @param list<array{text: string, is_correct: bool}> $options */
    private function insertOptions(PDO $pdo, int $questionId, array $options): void
    {
        if ($options === []) {
            return;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO question_options (question_id, option_text, is_correct, order_no)
             VALUES (:question_id, :option_text, :is_correct, :order_no)'
        );
        foreach ($options as $index => $option) {
            $stmt->execute([
                'question_id' => $questionId,
                'option_text' => $option['text'],
                'is_correct'  => $option['is_correct'] ? 1 : 0,
                'order_no'    => $index + 1,
            ]);
        }
    }

    private function syncTotalMarks(PDO $pdo, int $quizId): void
    {
        $sumStmt = $pdo->prepare('SELECT COALESCE(SUM(points), 0) FROM questions WHERE quiz_id = :quiz_id');
        $sumStmt->execute(['quiz_id' => $quizId]);
        $total = (int) $sumStmt->fetchColumn();

        $update = $pdo->prepare('UPDATE quizzes SET total_marks = :total WHERE id = :id');
        $update->execute(['total' => $total, 'id' => $quizId]);
    }

    /** @param list<array<string,mixed>> $options */
    private static function hydrateQuestion(array $row, array $options): array
    {
        $decoded = $row['accepted_answers'] === null
            ? []
            : json_decode((string) $row['accepted_answers'], true);

        return [
            'id'               => (int) $row['id'],
            'quiz_id'          => (int) $row['quiz_id'],
            'type'             => $row['type'],
            'prompt_md'        => $row['prompt_md'],
            'code_snippet'     => $row['code_snippet'],
            'options'          => $options,
            'accepted_answers' => is_array($decoded) ? $decoded : [],
            'case_sensitive'   => (int) $row['case_sensitive'] === 1,
            'explanation_md'   => $row['explanation_md'],
            'points'           => (int) $row['points'],
            'order_no'         => (int) $row['order_no'],
        ];
    }
}