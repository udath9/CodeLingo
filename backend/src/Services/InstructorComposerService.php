<?php

declare(strict_types=1);

namespace CodeLingo\Services;

use CodeLingo\Repositories\AiInteractionRepository;
use CodeLingo\Repositories\ComposerSessionRepository;
use CodeLingo\Repositories\InstructorExerciseRepository;
use CodeLingo\Repositories\InstructorQuizRepository;
use CodeLingo\Repositories\LessonRepository;
use CodeLingo\Services\Ai\AiClientInterface;
use CodeLingo\Services\Ai\AiFactory;
use CodeLingo\Services\Ai\AiUnavailableException;
use CodeLingo\Services\Ai\ComposerPatchValidator;
use CodeLingo\Services\Ai\ComposerPrompt;
use CodeLingo\Support\ApiException;
use CodeLingo\Support\Config;
use CodeLingo\Support\LanguageProfileRegistry;
use CodeLingo\Support\Validator;
use InvalidArgumentException;

/**
 * Manages AI Curriculum Composer sessions and multi-turn draft patching.
 * Verification in Judge0 and committing drafts to live tables arrive in Phase 11.
 */
final class InstructorComposerService
{
    private const DEFAULT_DAILY_LIMIT = 40;
    private const MAX_STORED_MESSAGES = 60;

    public function __construct(
        private ComposerSessionRepository $sessions = new ComposerSessionRepository(),
        private LessonRepository $lessons = new LessonRepository(),
        private InstructorQuizRepository $quizzes = new InstructorQuizRepository(),
        private InstructorExerciseRepository $exercises = new InstructorExerciseRepository(),
        private AiInteractionRepository $interactions = new AiInteractionRepository(),
        private ?AiClientInterface $ai = null
    ) {
    }

    /** @return array{sessions: list<array<string,mixed>>} */
    public function listSessions(array $actor): array
    {
        $rows = $this->sessions->listForActor((int) $actor['id'], $actor['role'] === 'admin');

        return [
            'sessions' => array_map([self::class, 'formatSummary'], $rows),
        ];
    }

    /** @return array{session: array<string,mixed>} */
    public function getSession(int $sessionId, array $actor): array
    {
        $session = $this->requireSessionAccess($sessionId, $actor);

        return ['session' => self::formatFull($session)];
    }

    /** @return array{session: array<string,mixed>} */
    public function createSession(array $actor, array $input): array
    {
        $v = new Validator($input);
        $pathId = $v->intRange('path_id', 1, 1000000, 'Learning path');
        $targetLessonId = array_key_exists('target_lesson_id', $input) && $input['target_lesson_id'] !== '' && $input['target_lesson_id'] !== null
            ? $v->intRange('target_lesson_id', 1, 1000000, 'Lesson')
            : null;
        $difficultyInput = array_key_exists('difficulty_level', $input) && $input['difficulty_level'] !== '' && $input['difficulty_level'] !== null
            ? $v->inList('difficulty_level', LanguageProfileRegistry::DIFFICULTY_LEVELS, 'Difficulty level')
            : null;
        $titleInput = $v->optionalText('title', 200, 'Session title');
        $v->throwIfFailed();

        $pathCtx = $this->sessions->findPathContext((int) $pathId);
        if ($pathCtx === null) {
            throw new ApiException('not_found', 'Learning path not found.', 404);
        }

        $difficultyLevel = $difficultyInput ?? (string) $pathCtx['difficulty_level'];
        $draft = ComposerPatchValidator::emptyDraft();
        $sessionTitle = ($titleInput !== null && trim($titleInput) !== '')
            ? trim($titleInput)
            : 'New ' . $pathCtx['language_name'] . ' lesson draft';

        if ($targetLessonId !== null) {
            $lesson = $this->lessons->findByIdForInstructor((int) $targetLessonId);
            if ($lesson === null) {
                throw new ApiException('not_found', 'Target lesson not found.', 404);
            }
            if ((int) $lesson['path_id'] !== (int) $pathId) {
                throw new ApiException(
                    'validation_failed',
                    'Please fix the highlighted fields.',
                    422,
                    ['target_lesson_id' => 'Selected lesson does not belong to that learning path.']
                );
            }
            $this->requireCanEdit($actor, (int) $lesson['created_by'], 'You can only revise lessons that you created.');

            $draft = $this->loadExistingBundle((int) $targetLessonId);
            if ($titleInput === null || trim($titleInput) === '') {
                $sessionTitle = (string) $lesson['title'];
            }
        } else {
            $this->requireCanEdit($actor, (int) $pathCtx['path_owner_id'], 'You can only compose lessons inside paths that you created.');
        }

        $sessionId = $this->sessions->create(
            (int) $pathId,
            $targetLessonId === null ? null : (int) $targetLessonId,
            (int) $pathCtx['language_id'],
            (string) $difficultyLevel,
            $sessionTitle,
            $draft,
            [],
            (int) $actor['id']
        );

        return ['session' => self::formatFull((array) $this->sessions->findWithContext($sessionId))];
    }

    public function deleteSession(int $sessionId, array $actor): void
    {
        $this->requireSessionAccess($sessionId, $actor);
        $this->sessions->delete($sessionId);
    }

    /** Sends one instructor message, patches the draft via AI, and saves the updated session. */
    public function sendMessage(int $sessionId, array $actor, array $input): array
    {
        $session = $this->requireSessionAccess($sessionId, $actor);

        $v = new Validator($input);
        $message = $v->text('message', 3, 2000, 'Message');
        $v->throwIfFailed();

        $actorId = (int) $actor['id'];
        $this->enforceQuotas($actorId);

        $ai = $this->ai ??= AiFactory::make();
        if (!$ai->isConfigured()) {
            throw new ApiException(
                'ai_unavailable',
                'AI Composer is not configured on this server.',
                503
            );
        }

        $languageProfile = LanguageProfileRegistry::forSlug(
            (string) $session['language_slug'],
            (string) $session['language_name']
        );
        $currentDraft = is_array($session['draft']) ? $session['draft'] : ComposerPatchValidator::emptyDraft();
        $messages = is_array($session['messages']) ? $session['messages'] : [];

        $systemPrompt = ComposerPrompt::systemPrompt($languageProfile, (string) $session['difficulty_level']);
        $userMessage = ComposerPrompt::userMessage(
            (string) $languageProfile['display_name'],
            (string) $session['difficulty_level'],
            (string) $session['path_title'],
            $currentDraft,
            $messages,
            (string) $message
        );

        $result = $this->callAiWithSingleRetry(
            $ai,
            $actorId,
            $session,
            $languageProfile,
            $systemPrompt,
            $userMessage,
            $currentDraft
        );

        $now = gmdate('Y-m-d H:i:s');
        $userEntry = [
            'id'         => 'u_' . bin2hex(random_bytes(4)),
            'role'       => 'user',
            'text'       => (string) $message,
            'created_at' => $now,
        ];
        $assistantEntry = [
            'id'               => 'a_' . bin2hex(random_bytes(4)),
            'role'             => 'assistant',
            'text'             => $result['reply'],
            'updated_sections' => $result['updated_sections'],
            'warnings'         => $result['warnings'],
            'model'            => $result['model'],
            'created_at'       => $now,
        ];

        $messages[] = $userEntry;
        $messages[] = $assistantEntry;
        if (count($messages) > self::MAX_STORED_MESSAGES) {
            $messages = array_slice($messages, -self::MAX_STORED_MESSAGES);
        }

        $nextTitle = isset($result['draft']['lesson']['title']) && is_string($result['draft']['lesson']['title'])
            ? $result['draft']['lesson']['title']
            : (string) $session['title'];

        $nextVerification = $result['invalidates_verification']
            ? null
            : ($session['last_verification'] ?? null);

        $this->sessions->updateDraftAndMessages(
            $sessionId,
            $nextTitle,
            $result['draft'],
            $messages,
            $nextVerification
        );

        return [
            'assistant_message' => $assistantEntry,
            'updated_sections'  => $result['updated_sections'],
            'warnings'          => $result['warnings'],
            'session'           => self::formatFull((array) $this->sessions->findWithContext($sessionId)),
        ];
    }

    /** Loads an existing lesson + its quiz + its first coding exercise and tests into draft form. */
    private function loadExistingBundle(int $lessonId): array
    {
        $draft = ComposerPatchValidator::emptyDraft();
        $lesson = $this->lessons->findByIdForInstructor($lessonId);
        if ($lesson !== null) {
            $draft['lesson'] = [
                'title'      => (string) $lesson['title'],
                'content_md' => (string) ($lesson['content_md'] ?? ''),
                'xp_reward'  => (int) ($lesson['xp_reward'] ?? 10),
            ];
        }

        $quiz = $this->quizzes->findByLessonId($lessonId);
        if ($quiz !== null) {
            $draft['quiz'] = [
                'title'        => (string) $quiz['title'],
                'pass_percent' => (int) $quiz['pass_percent'],
                'questions'    => $this->quizzes->listQuestionsWithOptions((int) $quiz['id']),
            ];
        }

        $exSummaries = $this->exercises->listByLesson($lessonId);
        if ($exSummaries !== []) {
            $ex = $this->exercises->findWithOwnerAndLanguage((int) $exSummaries[0]['id']);
            if ($ex !== null) {
                $draft['exercise'] = [
                    'title'              => (string) $ex['title'],
                    'instructions_md'    => (string) $ex['instructions_md'],
                    'starter_code'       => $ex['starter_code'],
                    'reference_solution' => $ex['reference_solution'],
                    'difficulty'         => (string) $ex['difficulty'],
                    'xp_reward'          => (int) $ex['xp_reward'],
                    'time_limit_ms'      => (int) $ex['time_limit_ms'],
                    'memory_limit_kb'    => (int) $ex['memory_limit_kb'],
                ];

                $draft['test_cases'] = array_map(
                    static fn (array $t): array => [
                        'stdin'           => (string) $t['stdin'],
                        'expected_stdout' => (string) $t['expected_stdout'],
                        'is_hidden'       => (int) $t['is_hidden'] === 1,
                        'compare_mode'    => (string) $t['compare_mode'],
                        'category'        => $t['category'],
                        'reason'          => '',
                        'weight'          => (int) $t['weight'],
                        'status'          => (string) $t['status'],
                        'source'          => (string) $t['source'],
                        'verified'        => false,
                    ],
                    $this->exercises->listTests((int) $ex['id'])
                );
            }
        }

        return $draft;
    }

    /**
     * Calls the AI once and retries once if the JSON cannot be parsed.
     *
     * @param array<string,mixed> $session
     * @param array<string,mixed> $languageProfile
     * @param array<string,mixed> $currentDraft
     * @return array<string,mixed>
     */
    private function callAiWithSingleRetry(
        AiClientInterface $ai,
        int $actorId,
        array $session,
        array $languageProfile,
        string $systemPrompt,
        string $userMessage,
        array $currentDraft
    ): array {
        $lastError = 'Invalid AI response.';

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                $response = $ai->generate($systemPrompt, $userMessage, [
                    'thinking'          => 'low',
                    'max_output_tokens' => 4096,
                ]);
            } catch (AiUnavailableException $e) {
                error_log('AI composer failed (' . $ai->model() . '): ' . $e->getMessage());
                $this->interactions->log(
                    $actorId,
                    null,
                    null,
                    'composer',
                    $ai->model(),
                    ComposerPrompt::VERSION,
                    0,
                    0,
                    'error',
                    [
                        'session_id' => (int) $session['id'],
                        'error'      => mb_substr($e->getMessage(), 0, 250),
                    ]
                );
                throw new ApiException(
                    'ai_unavailable',
                    'AI Composer is busy right now. Please try again in a minute.',
                    503
                );
            }

            $inputTokens = (int) ($response['input_tokens'] ?? 0);
            $outputTokens = (int) ($response['output_tokens'] ?? 0);

            try {
                $patched = ComposerPatchValidator::applyPatch(
                    (string) $response['text'],
                    $currentDraft,
                    $languageProfile
                );

                $this->interactions->log(
                    $actorId,
                    null,
                    null,
                    'composer',
                    $ai->model(),
                    ComposerPrompt::VERSION,
                    $inputTokens,
                    $outputTokens,
                    'ok',
                    [
                        'session_id'       => (int) $session['id'],
                        'language'         => $languageProfile['slug'],
                        'difficulty'       => (string) $session['difficulty_level'],
                        'updated_sections' => $patched['updated_sections'],
                        'warnings_count'   => count($patched['warnings']),
                    ]
                );

                return array_merge($patched, ['model' => $ai->model()]);
            } catch (InvalidArgumentException $e) {
                $lastError = $e->getMessage();
                $this->interactions->log(
                    $actorId,
                    null,
                    null,
                    'composer',
                    $ai->model(),
                    ComposerPrompt::VERSION,
                    $inputTokens,
                    $outputTokens,
                    'invalid',
                    [
                        'session_id' => (int) $session['id'],
                        'attempt'    => $attempt,
                        'error'      => $lastError,
                    ]
                );
            }
        }

        throw new ApiException(
            'ai_invalid_output',
            'The AI returned an unexpected format (' . $lastError . '). Please rephrase and try again.',
            502
        );
    }

    private function requireSessionAccess(int $sessionId, array $actor): array
    {
        $session = $this->sessions->findWithContext($sessionId);
        if ($session === null) {
            throw new ApiException('not_found', 'Composer session not found.', 404);
        }
        $this->requireCanEdit($actor, (int) $session['created_by'], 'You can only access your own composer sessions.');

        return $session;
    }

    private function requireCanEdit(array $actor, int $ownerId, string $message): void
    {
        if ($actor['role'] !== 'admin' && (int) $actor['id'] !== $ownerId) {
            throw new ApiException('forbidden', $message, 403);
        }
    }

    private function enforceQuotas(int $actorId): void
    {
        $monthlyCap = (int) (Config::get('AI_MONTHLY_CALL_CAP') ?: 0);
        if ($monthlyCap > 0) {
            $monthStart = gmdate('Y-m-01 00:00:00');
            if ($this->interactions->countAllCallsSince($monthStart) >= $monthlyCap) {
                throw new ApiException(
                    'ai_cap_reached',
                    'The monthly AI call cap has been reached.',
                    429
                );
            }
        }

        $dailyLimit = (int) (Config::get('AI_COMPOSER_DAILY_LIMIT') ?: self::DEFAULT_DAILY_LIMIT);
        if ($dailyLimit > 0) {
            $since = gmdate('Y-m-d H:i:s', time() - 86400);
            if ($this->interactions->countKindCallsSince($actorId, 'composer', $since) >= $dailyLimit) {
                throw new ApiException(
                    'too_many_requests',
                    "You have reached your daily limit of {$dailyLimit} AI Composer calls.",
                    429
                );
            }
        }
    }

    private static function formatSummary(array $row): array
    {
        return [
            'id'                  => (int) $row['id'],
            'path_id'             => (int) $row['path_id'],
            'path_title'          => $row['path_title'],
            'course_title'        => $row['course_title'],
            'target_lesson_id'    => $row['target_lesson_id'] === null ? null : (int) $row['target_lesson_id'],
            'committed_lesson_id' => $row['committed_lesson_id'] === null ? null : (int) $row['committed_lesson_id'],
            'language_id'         => (int) $row['language_id'],
            'language_name'       => $row['language_name'],
            'language_slug'       => $row['language_slug'],
            'difficulty_level'    => $row['difficulty_level'],
            'title'               => $row['title'],
            'status'              => $row['status'],
            'author_name'         => $row['author_name'],
            'updated_at'          => $row['updated_at'],
        ];
    }

    private static function formatFull(array $row): array
    {
        $profile = LanguageProfileRegistry::forSlug((string) $row['language_slug'], (string) $row['language_name']);

        return array_merge(self::formatSummary($row), [
            'code_fence'        => $profile['code_fence'],
            'draft'             => is_array($row['draft']) ? $row['draft'] : ComposerPatchValidator::emptyDraft(),
            'messages'          => is_array($row['messages']) ? $row['messages'] : [],
            'last_verification' => $row['last_verification'] ?? null,
        ]);
    }
}