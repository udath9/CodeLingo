<?php

declare(strict_types=1);

namespace CodeLingo\Tests\Services;

use CodeLingo\Services\Ai\HintValidator;
use PHPUnit\Framework\TestCase;

final class HintValidatorTest extends TestCase
{
    private function json(string $hint, string $category = 'logic'): string
    {
        return json_encode(['hint' => $hint, 'concept_to_review' => 'Loops', 'mistake_category' => $category], JSON_THROW_ON_ERROR);
    }

    public function testAcceptsAGoodHint(): void
    {
        $parsed = HintValidator::parse($this->json('Look at where your loop starts. What is the first value of `i`?'));

        $this->assertSame('Look at where your loop starts. What is the first value of `i`?', $parsed['hint']);
        $this->assertSame('Loops', $parsed['concept_to_review']);
        $this->assertSame('logic', $parsed['mistake_category']);
    }

    public function testStripsAccidentalCodeFences(): void
    {
        $parsed = HintValidator::parse("```json\n" . $this->json('Check your output format.') . "\n```");

        $this->assertNotNull($parsed);
    }

    public function testUnknownCategoriesBecomeOther(): void
    {
        $parsed = HintValidator::parse($this->json('Check your output.', 'banana'));

        $this->assertSame('other', $parsed['mistake_category']);
    }

    public function testRejectsInvalidJsonAndMissingFields(): void
    {
        $this->assertNull(HintValidator::parse('not json at all'));
        $this->assertNull(HintValidator::parse('{"hint": "only a hint"}'));
        $this->assertNull(HintValidator::parse('{"hint": "", "concept_to_review": "x"}'));
        $this->assertNull(HintValidator::parse('{"hint": 5, "concept_to_review": "x"}'));
        $this->assertNull(HintValidator::parse(''));
    }

    public function testRejectsHintsLongerThan150Words(): void
    {
        $this->assertNull(HintValidator::parse($this->json(str_repeat('word ', 151))));
        $this->assertNotNull(HintValidator::parse($this->json(str_repeat('word ', 150))));
    }

    public function testRejectsMoreThanTwoLinesOfCode(): void
    {
        $solution = "Try this:\n```java\nint sum = 0;\nfor (int i = 2; i <= n; i += 2) {\n    sum += i;\n}\n```";

        $this->assertNull(HintValidator::parse($this->json($solution)));
    }

    public function testAllowsUpToTwoLinesOfCode(): void
    {
        $this->assertNotNull(HintValidator::parse($this->json("Use this:\n```java\nSystem.out.println(sum);\n```")));
        $this->assertNotNull(HintValidator::parse($this->json("One line:\nint sum = 0;\nand then think.")));
        $this->assertNull(HintValidator::parse($this->json("a;\nb;\nc;")));
    }
}