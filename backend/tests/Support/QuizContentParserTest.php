<?php

declare(strict_types=1);

namespace CodeLingo\Tests\Support;

use CodeLingo\Support\QuizContentParser;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class QuizContentParserTest extends TestCase
{
    private const SAMPLE = <<<'MD'
---
pass: 60
title: Sample quiz
---

Some text before the first question is ignored.

## single
Which keyword starts a counting loop?
- [ ] while
- [x] for
- [ ] loop
explanation: A `for` loop counts.
It has three parts.

## multi
Pick the odd numbers.
- [x] 1
- [ ] 2
- [x] 3

## fill
What goes in the blank?
```java
___ name = "Sam";
```
answer: String
case: sensitive
points: 2

## output
What does this print?
```java
System.out.println(1);
System.out.println(2);
```
answer: 1\n2
answer: 1 2
explanation: Two lines.
MD;

    public function testParsesAllFourQuestionTypes(): void
    {
        $quiz = QuizContentParser::parse(self::SAMPLE);

        $this->assertSame(60, $quiz['pass']);
        $this->assertSame('Sample quiz', $quiz['title']);
        $this->assertSame(
            ['mcq_single', 'mcq_multi', 'fill_blank', 'output_prediction'],
            array_column($quiz['questions'], 'type')
        );

        [$single, $multi, $fill, $output] = $quiz['questions'];

        $this->assertSame('Which keyword starts a counting loop?', $single['prompt_md']);
        $this->assertSame(['while', 'for', 'loop'], array_column($single['options'], 'text'));
        $this->assertSame([false, true, false], array_column($single['options'], 'correct'));
        $this->assertSame("A `for` loop counts.\nIt has three parts.", $single['explanation_md']);

        $this->assertSame([true, false, true], array_column($multi['options'], 'correct'));
        $this->assertNull($multi['explanation_md']);

        $this->assertSame('___ name = "Sam";', $fill['code_snippet']);
        $this->assertSame(['String'], $fill['accepted_answers']);
        $this->assertTrue($fill['case_sensitive']);
        $this->assertSame(2, $fill['points']);

        $this->assertSame(["1\n2", '1 2'], $output['accepted_answers']);
        $this->assertFalse($output['case_sensitive']);
        $this->assertSame(1, $output['points']);
    }

    public function testSingleChoiceNeedsExactlyOneCorrectOption(): void
    {
        $this->expectException(RuntimeException::class);

        QuizContentParser::parse("---\npass: 70\n---\n\n## single\nQuestion?\n- [x] a\n- [x] b\n");
    }

    public function testOutputQuestionNeedsACodeSnippet(): void
    {
        $this->expectException(RuntimeException::class);

        QuizContentParser::parse("---\npass: 70\n---\n\n## output\nWhat prints?\nanswer: 1\n");
    }

    public function testQuizWithoutQuestionsIsRejected(): void
    {
        $this->expectException(RuntimeException::class);

        QuizContentParser::parse("---\npass: 70\n---\n\nJust some text.\n");
    }

    public function testMissingHeaderIsRejected(): void
    {
        $this->expectException(RuntimeException::class);

        QuizContentParser::parse("## single\nQuestion?\n- [x] a\n- [ ] b\n");
    }
}