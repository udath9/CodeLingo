<?php

declare(strict_types=1);

namespace CodeLingo\Services;

use CodeLingo\Repositories\AiInteractionRepository;
use CodeLingo\Repositories\ComposerSessionRepository;
use CodeLingo\Services\Ai\AiClientInterface;
use CodeLingo\Services\Ai\AiFactory;
use CodeLingo\Services\Ai\ComposerPatchValidator;
use CodeLingo\Services\Ai\ComposerVerifier;
use CodeLingo\Services\Judge\JudgeClientInterface;
use CodeLingo\Services\Judge\JudgeFactory;
use CodeLingo\Services\Judge\JudgeUnavailableException;
use CodeLingo\Support\ApiException;
use CodeLingo\Support\Config;
use CodeLingo\Support\ExerciseFormValidator;
use CodeLingo\Support\LanguageProfileRegistry;

/**
 * Coordinates composer session ownership checks, AI quota checks, Judge0 verification
 * (with optional 1-shot compile-error auto-repair), ai_interactions logging and session persistence.
 */
final class ComposerVerificationService
{
    private const DEFAULT_DAILY_LIMIT = 40;
    private const MAX_STORED_MESSAGES = 60;

    public function __construct(
        private ComposerSessionRepository $sessions = new ComposerSessionRepository(),
        private AiInteractionRepository $interactions = new AiInteractionRepository(),
        private ?JudgeClientInterface $judge = null,
        private ?AiClientInterface $ai = null
    ) {
    }

    public function verifySession(int $sessionId, array $actor): array
    {
        $session = $this->sessions->findWithContext($sessionId);
        if ($session === null) {
            throw new ApiException('not_found', 'Composer session not found.', 404);
        }

        $actorId = (int) $actor['id'];
        if ($actor['role'] !== 'admin' && $actorId !== (int) $session['created_by']) {
            throw new ApiException('forbidden', 'You can only verify your own composer sessions.', 403);
        }

        $draft = is_array($session['draft']) ? $session['draft'] : ComposerPatchValidator::emptyDraft();
        $messages = is_array($session['messages']) ? $session['messages'] : [];
        $languageProfile = LanguageProfileRegistry::forSlug(
            (string) $session['language_slug'],
            (string) $session['language_name']
        );

        $judge = $this->judge ??= JudgeFactory::make();
        $ai = $this->ai ??= AiFactory::make();
        $allowAiRepair = $this->canCallAi($actorId);

        $verifier = new ComposerVerifier($judge, $ai);

        try {
            $result = $verifier->verify(
                $draft,
                $languageProfile,
                (int) $session['judge0_language_id'],
                (string) $session['difficulty_level'],
                $allowAiRepair
            );
        } catch (JudgeUnavailableException $e) {
            throw new ApiException(
                'judge_unavailable',
                'The code runner is not available right now: ' . $e->getMessage(),
                503
            );
        }

        foreach ($result['ai_logs'] as $entry) {
            $payload = is_array($entry['response'] ?? null) ? $entry['response'] : [];
            $payload['session_id'] = $sessionId;

            $this->interactions->log(
                $actorId,
                null,
                null,
                'composer',
                (string) $entry['model'],
                (string) $entry['prompt_version'],
                (int) $entry['input_tokens'],
                (int) $entry['output_tokens'],
                (string) $entry['status'],
                $payload
            );
        }

        $assistantMessage = null;
        if ($result['verification']['repair_attempted'] && is_string($result['verification']['repair_summary'])) {
            $repaired = (bool) $result['verification']['auto_repaired'];
            $assistantMessage = [
                'id'               => 'a_' . bin2hex(random_bytes(4)),
                'role'             => 'assistant',
                'text'             => ($repaired ? 'Auto-repaired compile error: ' : 'Compile check: ')
                    . $result['verification']['repair_summary'],
                'updated_sections' => $repaired ? ['exercise', 'test_cases'] : [],
                'warnings'         => [],
                'auto_repaired'    => $repaired,
                'created_at'       => gmdate('Y-m-d H:i:s'),
            ];
            $messages[] = $assistantMessage;
            if (count($messages) > self::MAX_STORED_MESSAGES) {
                $messages = array_slice($messages, -self::MAX_STORED_MESSAGES);
            }
        }

        $nextTitle = isset($result['draft']['lesson']['title']) && is_string($result['draft']['lesson']['title'])
            ? $result['draft']['lesson']['title']
            : (string) $session['title'];

        $this->sessions->updateDraftAndMessages(
            $sessionId,
            $nextTitle,
            $result['draft'],
            $messages,
            $result['verification']
        );

        $fresh = (array) $this->sessions->findWithContext($sessionId);
        $formattedSession = [
            'id'                  => (int) $fresh['id'],
            'path_id'             => (int) $fresh['path_id'],
            'path_title'          => $fresh['path_title'],
            'course_title'        => $fresh['course_title'],
            'target_lesson_id'    => $fresh['target_lesson_id'] === null ? null : (int) $fresh['target_lesson_id'],
            'committed_lesson_id' => $fresh['committed_lesson_id'] === null ? null : (int) $fresh['committed_lesson_id'],
            'language_id'         => (int) $fresh['language_id'],
            'language_name'       => $fresh['language_name'],
            'language_slug'       => $fresh['language_slug'],
            'code_fence'          => $languageProfile['code_fence'],
            'difficulty_level'    => $fresh['difficulty_level'],
            'title'               => $fresh['title'],
            'status'              => $fresh['status'],
            'author_name'         => $fresh['author_name'],
            'updated_at'          => $fresh['updated_at'],
            'draft'               => is_array($fresh['draft']) ? $fresh['draft'] : ComposerPatchValidator::emptyDraft(),
            'messages'            => is_array($fresh['messages']) ? $fresh['messages'] : [],
            'last_verification'   => $fresh['last_verification'] ?? null,
        ];

        $checklist = ExerciseFormValidator::buildChecklist(
            $result['draft']['exercise']['reference_solution'] ?? null,
            $result['draft']['test_cases']
        );

        return [
            'verification'      => $result['verification'],
            'checklist'         => $checklist,
            'assistant_message' => $assistantMessage,
            'session'           => $formattedSession,
        ];
    }

    private function canCallAi(int $actorId): bool
    {
        $monthlyCap = (int) (Config::get('AI_MONTHLY_CALL_CAP') ?: 0);
        if ($monthlyCap > 0) {
            $monthStart = gmdate('Y-m-01 00:00:00');
            if ($this->interactions->countAllCallsSince($monthStart) >= $monthlyCap) {
                return false;
            }
        }

        $dailyLimit = (int) (Config::get('AI_COMPOSER_DAILY_LIMIT') ?: self::DEFAULT_DAILY_LIMIT);
        if ($dailyLimit > 0) {
            $since = gmdate('Y-m-d H:i:s', time() - 86400);
            if ($this->interactions->countKindCallsSince($actorId, 'composer', $since) >= $dailyLimit) {
                return false;
            }
        }

        return true;
    }
}