<?php

declare(strict_types=1);

namespace CodeLingo\Services;

use CodeLingo\Middleware\RateLimiter;
use CodeLingo\Repositories\QuizRepository;
use CodeLingo\Support\ApiException;

/** Business rules for taking quizzes. The server is the only place answers are graded. */
final class QuizService
{
    private const SUBMITS_PER_HOUR = 60;
    private const CHECKS_PER_HOUR = 600;

    public function __construct(
        private QuizRepository $quizzes = new QuizRepository(),
        private LearningService $learning = new LearningService(),
        private RateLimiter $limiter = new RateLimiter()
    ) {
    }

    /** The quiz as the learner sees it: questions and options, never answers or explanations. */
    public function getQuiz(int $quizId, int $userId): array
    {
        $quiz = $this->requireQuiz($quizId);
        $this->learning->lessonContext((int) $quiz['lesson_id'], $userId);
        $questions = $this->questionsOrFail($quizId);

        $totalMarks = 0;
        $public = [];
        foreach ($questions as $question) {
            $totalMarks += $question['points'];
            $isChoice = in_array($question['type'], ['mcq_single', 'mcq_multi'], true);

            $public[] = [
                'id'           => $question['id'],
                'type'         => $question['type'],
                'prompt_md'    => $question['prompt_md'],
                'code_snippet' => $question['code_snippet'],
                'points'       => $question['points'],
                'options'      => $isChoice
                    ? array_map(static fn (array $o): array => ['id' => $o['id'], 'text' => $o['text']], $question['options'])
                    : [],
            ];
        }

        return [
            'quiz' => [
                'id'             => (int) $quiz['id'],
                'lesson_id'      => (int) $quiz['lesson_id'],
                'title'          => $quiz['title'],
                'pass_percent'   => (int) $quiz['pass_percent'],
                'total_marks'    => $totalMarks,
                'question_count' => count($public),
            ],
            'lesson'    => ['id' => (int) $quiz['lesson_id'], 'title' => $quiz['lesson_title']],
            'questions' => $public,
            'best'      => $this->quizzes->bestAttempt($userId, $quizId),
        ];
    }

    /** Instant feedback for one question: right or wrong, plus the explanation. Not saved. */
    public function checkAnswer(int $quizId, int $userId, array $input): array
    {
        $quiz = $this->requireQuiz($quizId);
        $this->learning->lessonContext((int) $quiz['lesson_id'], $userId);
        $this->throttle('quizcheck:' . $userId, self::CHECKS_PER_HOUR);

        $questionId = $input['question_id'] ?? null;
        if (!is_int($questionId)) {
            throw new ApiException('validation_failed', 'Please fix the highlighted fields.', 422, ['question_id' => 'Question is required.']);
        }

        foreach ($this->questionsOrFail($quizId) as $question) {
            if ($question['id'] === $questionId) {
                return [
                    'question_id'    => $questionId,
                    'is_correct'     => QuizGrader::isCorrect($question, $input['answer'] ?? null),
                    'explanation_md' => $question['explanation_md'],
                ];
            }
        }

        throw new ApiException('not_found', 'Question not found.', 404);
    }

    /**
     * Grades a whole attempt and saves it. If it passes, the quiz XP (first pass only) and the lesson XP
     * (if the lesson is now complete) are paid together and returned as "rewards".
     */
    public function submit(int $quizId, int $userId, array $input): array
    {
        $quiz = $this->requireQuiz($quizId);
        $lessonId = (int) $quiz['lesson_id'];
        $context = $this->learning->lessonContext($lessonId, $userId);
        $this->throttle('quizsubmit:' . $userId, self::SUBMITS_PER_HOUR);

        $answers = $input['answers'] ?? null;
        if (!is_array($answers)) {
            throw new ApiException('validation_failed', 'Please fix the highlighted fields.', 422, ['answers' => 'Answers are required.']);
        }

        $questions = $this->questionsOrFail($quizId);
        $graded = QuizGrader::grade($questions, $answers, (int) $quiz['pass_percent']);
        $attemptId = $this->quizzes->saveAttempt($userId, $quizId, $graded);

        $lessonCompleted = $context['entry']['status'] === 'completed';
        $nextLessonId = $context['next_lesson_id'];
        $rewards = null;

        if ($graded['passed']) {
            $done = $this->learning->completeIfRequirementsMet($lessonId, $userId, [
                GamificationService::quizEvent($quizId, $graded['perfect']),
            ]);
            $lessonCompleted = $done['completed'];
            $nextLessonId = $done['next_lesson_id'];
            $rewards = $done['rewards'];
        }

        // Now that the attempt is saved, it is safe to reveal the right answers and explanations.
        $byId = [];
        foreach ($questions as $question) {
            $byId[$question['id']] = $question;
        }

        $results = [];
        foreach ($graded['results'] as $result) {
            $question = $byId[$result['question_id']];
            $row = [
                'question_id'    => $result['question_id'],
                'is_correct'     => $result['is_correct'],
                'points_awarded' => $result['points_awarded'],
                'explanation_md' => $question['explanation_md'],
            ];

            if (in_array($question['type'], ['mcq_single', 'mcq_multi'], true)) {
                $row['correct_option_ids'] = array_values(array_map(
                    static fn (array $o): int => $o['id'],
                    array_filter($question['options'], static fn (array $o): bool => $o['is_correct'])
                ));
            } else {
                $row['accepted_answers'] = $question['accepted_answers'];
            }

            $results[] = $row;
        }

        return [
            'attempt' => [
                'id'      => $attemptId,
                'score'   => $graded['score'],
                'total'   => $graded['total'],
                'percent' => $graded['percent'],
                'passed'  => $graded['passed'],
                'perfect' => $graded['perfect'],
            ],
            'pass_percent' => (int) $quiz['pass_percent'],
            'results'      => $results,
            'best'         => $this->quizzes->bestAttempt($userId, $quizId),
            'lesson'       => [
                'id'             => $lessonId,
                'completed'      => $lessonCompleted,
                'next_lesson_id' => $nextLessonId,
            ],
            'rewards'      => $rewards,
        ];
    }

    private function requireQuiz(int $quizId): array
    {
        $quiz = $this->quizzes->findPublishedQuiz($quizId);
        if ($quiz === null) {
            throw new ApiException('not_found', 'Quiz not found.', 404);
        }

        return $quiz;
    }

    private function questionsOrFail(int $quizId): array
    {
        $questions = $this->quizzes->questionsWithOptions($quizId);
        if ($questions === []) {
            throw new ApiException('not_found', 'Quiz not found.', 404);
        }

        return $questions;
    }

    private function throttle(string $bucket, int $max): void
    {
        if ($this->limiter->tooMany($bucket, $max, 3600)) {
            throw new ApiException('too_many_requests', 'You are going very fast. Please try again in a little while.', 429);
        }
        $this->limiter->hit($bucket);
    }
}