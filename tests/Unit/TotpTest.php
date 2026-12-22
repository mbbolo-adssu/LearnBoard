<?php

namespace Tests\Unit;

use App\Support\Totp;
use PHPUnit\Framework\TestCase;

class TotpTest extends TestCase
{
    public function test_matches_rfc_6238_reference_value(): void
    {
        // RFC 6238 test secret "12345678901234567890" in base32, at T = 59s → 94287082 (last 6 digits 287082).
        $this->assertSame('287082', Totp::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', intdiv(59, 30)));
    }

    public function test_verify_accepts_current_code_and_rejects_wrong_one(): void
    {
        $secret = Totp::generateSecret();
        $this->assertTrue(Totp::verify($secret, Totp::code($secret)));
        $this->assertFalse(Totp::verify($secret, '000000') && Totp::code($secret) !== '000000');
    }
}
