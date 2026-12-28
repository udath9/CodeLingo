<?php

declare(strict_types=1);

namespace CodeLingo\Tests\Support;

use CodeLingo\Support\ApiException;
use CodeLingo\Support\ExerciseFormValidator;
use PHPUnit\Framework\TestCase;

final class ExerciseFormValidatorTest extends TestCase
{
    public function testValidExercisePreservesIndentationAndAppliesDefaults(): void
    {
        $clean = ExerciseFormValidator::validateExercise([
            'lesson_id'          => 2,
            'title'              => 'Sum of Evens',
            'instructions_md'    => 'Read an integer N and print the sum of even numbers from 1 to N.',
            'starter_code'       => "  public class Main {\r\n    public static void main(String[] args) {}\r\n  }",
            'reference_solution' => "import java.util.Scanner;\npublic class Main {}",
        ]);

        $this->assertSame(2, $clean['lesson_id']);
        $this->assertSame('easy', $clean['difficulty']);
        $this->assertSame(25, $clean['xp_reward']);
        $this->assertSame(5000, $clean['time_limit_ms']);
        $this->assertSame(262144, $clean['memory_limit_kb']);
        $this->assertSame("  public class Main {\n    public static void main(String[] args) {}\n  }", $clean['starter_code']);
    }

    public function testInvalidExerciseLimitsAndDifficultyRejected(): void
    {
        try {
            ExerciseFormValidator::validateExercise([
                'lesson_id'       => 1,
                'title'           => 'Hi',
                'instructions_md' => 'Short',
                'difficulty'      => 'expert',
                'time_limit_ms'   => 100,
                'memory_limit_kb' => 1024,
            ]);
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame(422, $e->status);
            $this->assertArrayHasKey('title', $e->fields);
            $this->assertArrayHasKey('instructions_md', $e->fields);
            $this->assertArrayHasKey('difficulty', $e->fields);
            $this->assertArrayHasKey('time_limit_ms', $e->fields);
            $this->assertArrayHasKey('memory_limit_kb', $e->fields);
        }
    }

    public function testValidTestCaseAllowsEmptyStdinAndPreservesTrailingSpace(): void
    {
        $clean = ExerciseFormValidator::validateTestCase([
            'stdin'           => '',
            'expected_stdout' => "Hello \r\n",
            'is_hidden'       => true,
            'compare_mode'    => 'exact',
            'category'        => 'boundary',
            'status'          => 'draft',
            'weight'          => 2,
        ]);

        $this->assertSame('', $clean['stdin']);
        $this->assertSame("Hello \n", $clean['expected_stdout']);
        $this->assertTrue($clean['is_hidden']);
        $this->assertSame('exact', $clean['compare_mode']);
        $this->assertSame('boundary', $clean['category']);
        $this->assertSame('draft', $clean['status']);
        $this->assertSame(2, $clean['weight']);
    }

    public function testBadTestCaseCategoryAndModeRejected(): void
    {
        try {
            ExerciseFormValidator::validateTestCase([
                'stdin'           => '1',
                'expected_stdout' => '1',
                'compare_mode'    => 'regex',
                'category'        => 'random',
                'status'          => 'live',
            ]);
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame(422, $e->status);
            $this->assertArrayHasKey('compare_mode', $e->fields);
            $this->assertArrayHasKey('category', $e->fields);
            $this->assertArrayHasKey('status', $e->fields);
        }
    }

    public function testChecklistEnforcesMinimumThreeApprovedTestsAndReference(): void
    {
        $twoApproved = [
            ['status' => 'approved', 'is_hidden' => false, 'category' => 'typical'],
            ['status' => 'approved', 'is_hidden' => true, 'category' => 'boundary'],
            ['status' => 'draft', 'is_hidden' => true, 'category' => 'edge'],
        ];

        $notEnough = ExerciseFormValidator::buildChecklist('class Main {}', $twoApproved);
        $this->assertFalse($notEnough['meets_minimum']);
        $this->assertSame(2, $notEnough['approved_count']);
        $this->assertSame(1, $notEnough['draft_count']);
        $this->assertSame(50, $notEnough['hidden_percent']);
        $this->assertTrue($notEnough['has_boundary_case']);

        $threeApproved = [
            ...$twoApproved,
            ['status' => 'approved', 'is_hidden' => true, 'category' => 'tricky'],
        ];

        $missingRef = ExerciseFormValidator::buildChecklist('   ', $threeApproved);
        $this->assertFalse($missingRef['meets_minimum']);

        $ready = ExerciseFormValidator::buildChecklist('class Main {}', $threeApproved);
        $this->assertTrue($ready['meets_minimum']);
        $this->assertSame(3, $ready['approved_count']);
        $this->assertSame(67, $ready['hidden_percent']);
    }
}