<?php

declare(strict_types=1);

namespace CodeLingo\Tests\Support;

use CodeLingo\Support\ApiException;
use CodeLingo\Support\Validator;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    public function testEmailIsTrimmedAndLowercased(): void
    {
        $v = new Validator(['email' => '  Sam@Example.COM ']);

        $this->assertSame('sam@example.com', $v->email('email'));
        $this->assertFalse($v->fails());
    }

    public function testBadEmailIsRejected(): void
    {
        $v = new Validator(['email' => 'not-an-email']);

        $this->assertNull($v->email('email'));
        $this->assertArrayHasKey('email', $v->errors());
    }

    public function testPasswordLengthRules(): void
    {
        $this->assertNull((new Validator(['password' => 'short']))->password('password'));
        $this->assertNull((new Validator(['password' => str_repeat('a', 73)]))->password('password'));
        $this->assertSame('abcdefgh', (new Validator(['password' => 'abcdefgh']))->password('password'));
        $this->assertSame(str_repeat('a', 72), (new Validator(['password' => str_repeat('a', 72)]))->password('password'));
    }

    public function testPasswordIsNotTrimmed(): void
    {
        $v = new Validator(['password' => '  spaced pass  ']);

        $this->assertSame('  spaced pass  ', $v->password('password'));
    }

    public function testDisplayNameRules(): void
    {
        $this->assertSame('cool_user-1', (new Validator(['d' => 'cool_user-1']))->displayName('d'));
        $this->assertNull((new Validator(['d' => '<b>x</b>']))->displayName('d'));
        $this->assertNull((new Validator(['d' => 'ab']))->displayName('d'));
    }

    public function testMissingOrNonStringFieldsAreErrors(): void
    {
        $v = new Validator(['name' => ['not', 'a', 'string']]);

        $this->assertNull($v->text('name', 2, 100, 'Name'));
        $this->assertNull($v->text('missing', 2, 100, 'Missing'));
        $this->assertArrayHasKey('name', $v->errors());
        $this->assertArrayHasKey('missing', $v->errors());
    }

    public function testThrowIfFailedThrowsApiExceptionWithFields(): void
    {
        $v = new Validator(['email' => 'bad']);
        $v->email('email');

        try {
            $v->throwIfFailed();
            $this->fail('Expected an ApiException');
        } catch (ApiException $e) {
            $this->assertSame(422, $e->status);
            $this->assertArrayHasKey('email', $e->fields);
        }
    }

    public function testInListAndIntRange(): void
    {
        $v = new Validator(['role' => 'instructor', 'xp' => '25']);
        $this->assertSame('instructor', $v->inList('role', ['learner', 'instructor', 'admin'], 'Role'));
        $this->assertSame(25, $v->intRange('xp', 0, 500, 'XP'));
        $this->assertFalse($v->fails());

        $bad = new Validator(['role' => 'superuser', 'xp' => 999]);
        $this->assertNull($bad->inList('role', ['learner', 'instructor', 'admin'], 'Role'));
        $this->assertNull($bad->intRange('xp', 0, 500, 'XP'));
        $this->assertArrayHasKey('role', $bad->errors());
        $this->assertArrayHasKey('xp', $bad->errors());
    }

    public function testBoolAndTimezoneAndOptionalText(): void
    {
        $v = new Validator(['show' => false, 'tz' => 'Asia/Colombo', 'icon' => '  ']);
        $this->assertFalse($v->bool('show', 'Show'));
        $this->assertSame('Asia/Colombo', $v->timezone('tz'));
        $this->assertNull($v->optionalText('icon', 50, 'Icon'));
        $this->assertFalse($v->fails());

        $bad = new Validator(['show' => 'yes', 'tz' => 'Mars/Olympus', 'icon' => str_repeat('x', 51)]);
        $this->assertNull($bad->bool('show', 'Show'));
        $this->assertNull($bad->timezone('tz'));
        $this->assertNull($bad->optionalText('icon', 50, 'Icon'));
        $this->assertCount(3, $bad->errors());
    }
}