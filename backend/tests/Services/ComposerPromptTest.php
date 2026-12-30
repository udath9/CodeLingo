<?php

declare(strict_types=1);

namespace CodeLingo\Tests\Services;

use CodeLingo\Services\Ai\ComposerPrompt;
use CodeLingo\Support\LanguageProfileRegistry;
use PHPUnit\Framework\TestCase;

final class ComposerPromptTest extends TestCase
{
    public function testSystemPromptAdaptsToNonJavaLanguage(): void
    {
        $python = LanguageProfileRegistry::forSlug('python', 'Python');
        $prompt = ComposerPrompt::systemPrompt($python, 'intermediate');
        $fence = str_repeat('`', 3);

        $this->assertStringContainsString('Python lesson bundle (intermediate level)', $prompt);
        $this->assertStringContainsString($fence . 'python', $prompt);
        $this->assertStringContainsString('input()', $prompt);
        $this->assertStringContainsString('Do NOT provide expected_stdout', $prompt);
        $this->assertStringNotContainsString('public class named Main', $prompt);
    }

    public function testUserMessageWrapsContextDraftChatAndRequest(): void
    {
        $msg = ComposerPrompt::userMessage(
            'Java',
            'beginner',
            'Java Beginner',
            ['lesson' => ['title' => 'Loops'], 'quiz' => null, 'exercise' => null, 'test_cases' => []],
            [
                ['role' => 'user', 'text' => 'Draft a loops lesson'],
                ['role' => 'assistant', 'text' => 'Created the draft lesson.'],
            ],
            'Add 2 quiz questions.'
        );

        $this->assertStringContainsString('<context>', $msg);
        $this->assertStringContainsString('Language: Java', $msg);
        $this->assertStringContainsString('<current_draft>', $msg);
        $this->assertStringContainsString('<recent_chat>', $msg);
        $this->assertStringContainsString('Add 2 quiz questions.', $msg);
    }
}