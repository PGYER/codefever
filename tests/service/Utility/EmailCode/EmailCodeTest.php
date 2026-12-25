<?php

use PHPUnit\Framework\TestCase;
use service\Utility\EmailCode;

class EmailCodeTest extends TestCase
{
    public function testIssueAndConsume()
    {
        $codes = new EmailCode(get_instance()->db);
        $user = bin2hex(random_bytes(16));
        $email = $user . '@example.org';
        $code = $codes->issue(EmailCode::RESET, $user, $email);
        $this->assertEquals(6, strlen($code));
        $this->assertTrue($codes->consume(EmailCode::RESET, $user, $email, $code));
        $this->assertFalse($codes->consume(EmailCode::RESET, $user, $email, $code));
    }
}
