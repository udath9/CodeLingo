<?php

declare(strict_types=1);

namespace CodeLingo\Repositories;

use CodeLingo\Support\Database;
use Throwable;

/** All SQL about quizzes, questions and attempts. */
final class QuizRepository
{
    /** A quiz whose lesson and path are published, with the lesson title. */
    public function findPublishedQuiz(int $quizId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT q.id, q.lesson_id, q.title, q.pass_percent, l.title AS lesson_title
               FROM quizzes q
               JOIN lessons l ON l.id = q.lesson_id AND l.is_published = 1
               JOIN learning_paths p ON p.id = l.path_id AND p.is_published = 1
              WHERE q.id = :id
              LIMIT 1'
        );
        $stmt->execute(['id' => $quizId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * All questions of a quiz in order, each with its options. This includes the correct answers,
     * so only the service may use it; the API strips them before anything reaches the browser.
     */
    public function questionsWithOptions(int $quizId): array
    {
        $pdo = Database::connection();

        $stmt = $pdo->prepare(
            'SELECT id, type, prompt_md, code_snippet, accepted_answers, case_sensitive, explanation_md, points
               FROM questions
              WHERE quiz_id = :quiz_id
              ORDER BY order_no, id'
        );
        $stmt->execute(['quiz_id' => $quizId]);
        $questions = $stmt->fetchAll();

        $stmt = $pdo->prepare(
            'SELECT o.id, o.question_id, o.option_text, o.is_correct
               FROM question_options o
               JOIN questions q ON q.id = o.question_id
              WHERE q.quiz_id = :quiz_id
              ORDER BY q.order_no, q.id, o.order_no, o.id'
        );
        $stmt->execute(['quiz_id' => $quizId]);

        $optionsByQuestion = [];
        foreach ($stmt->fetchAll() as $option) {
            $optionsByQuestion[(int) $option['question_id']][] = [
                'id'         => (int) $option['id'],
                'text'       => $option['option_text'],
                'is_correct' => (int) $option['is_correct'] === 1,
            ];
        }

        foreach ($questions as $i => $question) {
            $decoded = $question['accepted_answers'] === null
                ? []
                : json_decode((string) $question['accepted_answers'], true);

            $questions[$i]['id'] = (int) $question['id'];
            $questions[$i]['points'] = (int) $question['points'];
            $questions[$i]['case_sensitive'] = (int) $question['case_sensitive'] === 1;
            $questions[$i]['accepted_answers'] = is_array($decoded) ? $decoded : [];
            $questions[$i]['options'] = $optionsByQuestion[(int) $question['id']] ?? [];
        }

        return $questions;
    }

    /** The learner's best attempt (highest percent, earliest if tied), or null. */
    public function bestAttempt(int $userId, int $quizId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, score, total, percent, passed
               FROM quiz_attempts
              WHERE user_id = :user_id AND quiz_id = :quiz_id
              ORDER BY percent DESC, id ASC
              LIMIT 1'
        );
        $stmt->execute(['user_id' => $userId, 'quiz_id' => $quizId]);
        $row = $stmt->fetch();

        if ($row === false) {
            return null;
        }

        return [
            'id'      => (int) $row['id'],
            'score'   => (int) $row['score'],
            'total'   => (int) $row['total'],
            'percent' => (float) $row['percent'],
            'passed'  => (int) $row['passed'] === 1,
        ];
    }

    /** Saves an attempt and its answers together (all or nothing). Returns the attempt id. */
    public function saveAttempt(int $userId, int $quizId, array $graded): int
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'INSERT INTO quiz_attempts (user_id, quiz_id, score, total, percent, passed, submitted_at)
                 VALUES (:user_id, :quiz_id, :score, :total, :percent, :passed, :submitted_at)'
            );
            $stmt->execute([
                'user_id'      => $userId,
                'quiz_id'      => $quizId,
                'score'        => $graded['score'],
                'total'        => $graded['total'],
                'percent'      => $graded['percent'],
                'passed'       => $graded['passed'] ? 1 : 0,
                'submitted_at' => gmdate('Y-m-d H:i:s'),
            ]);
            $attemptId = (int) $pdo->lastInsertId();

            $answer = $pdo->prepare(
                'INSERT INTO quiz_attempt_answers (attempt_id, question_id, answer_json, is_correct, points_awarded)
                 VALUES (:attempt_id, :question_id, :answer_json, :is_correct, :points_awarded)'
            );
            foreach ($graded['results'] as $result) {
                $answer->execute([
                    'attempt_id'     => $attemptId,
                    'question_id'    => $result['question_id'],
                    'answer_json'    => json_encode($result['answer'], JSON_THROW_ON_ERROR),
                    'is_correct'     => $result['is_correct'] ? 1 : 0,
                    'points_awarded' => $result['points_awarded'],
                ]);
            }

            $pdo->commit();

            return $attemptId;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Used by the content importer: creates or updates the lesson's quiz and replaces all its questions.
     * (Old answer details of earlier attempts for this quiz are removed with the old questions.)
     *
     * @param list<array<string,mixed>> $questions
     */
    public function replaceQuiz(int $lessonId, string $title, int $passPercent, array $questions): int
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $totalMarks = (int) array_sum(array_column($questions, 'points'));

            $find = $pdo->prepare('SELECT id FROM quizzes WHERE lesson_id = :lesson_id LIMIT 1');
            $find->execute(['lesson_id' => $lessonId]);
            $quizId = $find->fetchColumn();

            if ($quizId === false) {
                $insert = $pdo->prepare(
                    'INSERT INTO quizzes (lesson_id, title, pass_percent, total_marks)
                     VALUES (:lesson_id, :title, :pass_percent, :total_marks)'
                );
                $insert->execute([
                    'lesson_id'    => $lessonId,
                    'title'        => $title,
                    'pass_percent' => $passPercent,
                    'total_marks'  => $totalMarks,
                ]);
                $quizId = (int) $pdo->lastInsertId();
            } else {
                $quizId = (int) $quizId;
                $update = $pdo->prepare(
                    'UPDATE quizzes SET title = :title, pass_percent = :pass_percent, total_marks = :total_marks
                      WHERE id = :id'
                );
                $update->execute([
                    'title'        => $title,
                    'pass_percent' => $passPercent,
                    'total_marks'  => $totalMarks,
                    'id'           => $quizId,
                ]);

                $delete = $pdo->prepare('DELETE FROM questions WHERE quiz_id = :quiz_id');
                $delete->execute(['quiz_id' => $quizId]);
            }

            $insertQuestion = $pdo->prepare(
                'INSERT INTO questions
                    (quiz_id, type, prompt_md, code_snippet, accepted_answers, case_sensitive, explanation_md, points, order_no)
                 VALUES
                    (:quiz_id, :type, :prompt_md, :code_snippet, :accepted_answers, :case_sensitive, :explanation_md, :points, :order_no)'
            );
            $insertOption = $pdo->prepare(
                'INSERT INTO question_options (question_id, option_text, is_correct, order_no)
                 VALUES (:question_id, :option_text, :is_correct, :order_no)'
            );

            foreach ($questions as $index => $question) {
                $insertQuestion->execute([
                    'quiz_id'          => $quizId,
                    'type'             => $question['type'],
                    'prompt_md'        => $question['prompt_md'],
                    'code_snippet'     => $question['code_snippet'],
                    'accepted_answers' => $question['accepted_answers'] === []
                        ? null
                        : json_encode($question['accepted_answers'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'case_sensitive'   => $question['case_sensitive'] ? 1 : 0,
                    'explanation_md'   => $question['explanation_md'],
                    'points'           => $question['points'],
                    'order_no'         => $index + 1,
                ]);
                $questionId = (int) $pdo->lastInsertId();

                foreach ($question['options'] as $o => $option) {
                    $insertOption->execute([
                        'question_id' => $questionId,
                        'option_text' => $option['text'],
                        'is_correct'  => $option['correct'] ? 1 : 0,
                        'order_no'    => $o + 1,
                    ]);
                }
            }

            $pdo->commit();

            return $quizId;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}