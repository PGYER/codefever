<?php
use service\Utility\EmailCode;

require __DIR__ . '/email_code_fixture.php';
require dirname(__DIR__, 2) . '/application/libraries/service/Utility/EmailCode.php';
define('YAML_SESSION_KEY', bin2hex(random_bytes(32)));
function check($condition, $label) {
    if (!$condition) { throw new RuntimeException($label); }
}

$db = new EmailCodeDatabase();
$codes = new EmailCode($db);
$email = 'alice@example.org';
$purpose = EmailCode::RESET;
$account = 'alice';
$_SERVER['REMOTE_ADDR'] = '192.0.2.1';
check(!$codes->consume($purpose, $account, $email, '123456'), 'no challenge');
$code = $codes->issue($purpose, $account, $email);
check(preg_match('/^[0-9]{6}$/D', $code), 'six digits');
check(strlen($db->sql->query('SELECT digest FROM cc_email_codes WHERE digest IS NOT NULL')->fetchColumn()) === 64, 'digest only');
check(!$codes->issue($purpose, $account, $email), 'cooldown');
check(!$codes->consume(EmailCode::CHANGE, $account, $email, $code), 'wrong purpose');
check(!$codes->consume($purpose, 'bob', $email, $code), 'wrong account');
check(!$codes->consume($purpose, $account, 'other@example.org', $code), 'wrong recipient');
check($codes->consume($purpose, $account, $email, $code), 'valid code');
check(!$codes->consume($purpose, $account, $email, $code), 'no replay');

$db->sql->exec('DELETE FROM cc_email_codes');
$code = $codes->issue($purpose, $account, $email);
$db->sql->exec('UPDATE cc_email_codes SET expires=0 WHERE digest IS NOT NULL');
check(!$codes->consume($purpose, $account, $email, $code), 'expired code');
$db->sql->exec('DELETE FROM cc_email_codes');
$code = $codes->issue($purpose, $account, $email);
$wrong = $code === '000000' ? '000001' : '000000';
for ($i = 0; $i < 5; ++$i) {
    $_SERVER['REMOTE_ADDR'] = '192.0.2.' . ($i + 1);
    check(!$codes->consume($purpose, $account, $email, $wrong), 'wrong code');
}
$db->sql->exec('UPDATE cc_email_codes SET expires=0 WHERE expires <= ' . (time() + 60));
$new = $codes->issue($purpose, $account, $email);
check($new !== FALSE, 'resend after cooldown');
check(!$codes->consume($purpose, $account, $email, $new), 'resend and IP changes cannot reset attempts');
$db->sql->exec('UPDATE cc_email_codes SET expires=0 WHERE digest IS NULL');
check($codes->consume($purpose, $account, $email, $new), 'budget recovers');
$db->sql->exec('DELETE FROM cc_email_codes');
$code = $codes->issue($purpose, $account, $email);
for ($i = 0; $i < 30; ++$i) {
    $_SERVER['HTTP_CLIENT_IP'] = '198.51.100.' . $i;
    check(!$codes->consume($purpose, "other$i", "other$i@example.org", '123456'), 'no challenge');
}
check(!$codes->consume($purpose, $account, $email, $code), 'IP budget cannot be bypassed with client headers');
$db->sql->exec('DELETE FROM cc_email_codes');
$code = $codes->issue($purpose, $account, $email);
$wrong = $code === '123456' ? '654321' : '123456';
for ($i = 0; $i < 5; ++$i) {
    check(!$codes->consume($purpose, $account, $email, $wrong), 'challenge rejects wrong code');
}
$db->sql->exec('DELETE FROM cc_email_codes WHERE digest IS NULL');
check(!$codes->consume($purpose, $account, $email, $code), 'exhausted challenge stays locked across windows');
echo "Email code checks passed.\n";
