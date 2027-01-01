<?php
declare(strict_types=1);

namespace Tests;

use App\Core\Session;
use PHPUnit\Framework\TestCase;

final class SessionCsrfTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    public function testCsrfTokenValidatesAndRotates(): void
    {
        $token = Session::csrfToken();
        self::assertSame(64, strlen($token));
        self::assertTrue(Session::validateCsrf($token));
        self::assertFalse(Session::validateCsrf('invalid-token'));
        self::assertFalse(Session::validateCsrf(null));

        Session::rotateCsrf();
        self::assertFalse(Session::validateCsrf($token));
        self::assertTrue(Session::validateCsrf(Session::csrfToken()));
    }

    public function testFlashMessageIsPulledOnce(): void
    {
        Session::flash('success', 'تم الحفظ');
        self::assertSame('تم الحفظ', Session::pullFlash('success'));
        self::assertNull(Session::pullFlash('success'));
    }
}
