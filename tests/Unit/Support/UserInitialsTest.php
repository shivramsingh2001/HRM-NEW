<?php

namespace Tests\Unit\Support;

use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Avatar initials: a name with extra spaces broke the Meetings page on the live server (2026-12-28). */
class UserInitialsTest extends TestCase
{
    #[DataProvider('names')]
    public function test_initials(?string $name, string $expected): void
    {
        $this->assertSame($expected, User::initials($name));
    }

    /** @return array<string, array{0: ?string, 1: string}> */
    public static function names(): array
    {
        return ['normal' => ['rahul kumar', 'RK'], 'three words' => ['Umesh Kumar Patel', 'UK'], 'space at the end' => ['SUMIT ', 'S'], 'space at the start' => [' Rajnish', 'R'],
            'two spaces' => ['kuldeep  Kumar', 'KK'], 'other script' => ['राहुल कुमार', 'रक'], 'empty' => ['', '?'], 'only spaces' => ['  ', '?'], 'none' => [null, '?']];
    }
}
