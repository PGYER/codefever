<?php
namespace service\MessageService\Email\Driver {
    function mail(...$args) { $GLOBALS['mail'][] = $args; return TRUE; }
}
namespace {
    use service\MessageService\Email\EmailSender;
    use service\Utility\EmailCode;

    $root = dirname(__DIR__, 2) . '/application';
    $dir = sys_get_temp_dir() . '/cf-reset-' . bin2hex(random_bytes(8));
    mkdir($dir . '/controllers', 0700, TRUE);
    mkdir($dir . '/libraries', 0700);
    file_put_contents($dir . '/controllers/base.php', '<?php');
    file_put_contents($dir . '/libraries/Captcha.php', '<?php');
    register_shutdown_function(function () use ($dir) {
        unlink($dir . '/controllers/base.php');
        unlink($dir . '/libraries/Captcha.php');
        rmdir($dir . '/controllers');
        rmdir($dir . '/libraries');
        rmdir($dir);
    });
    define('APPPATH', $dir);
    define('YAML_SESSION_KEY', bin2hex(random_bytes(32)));
    define('YAML_EMAIL_FROM', 'git@mail.sender');
    define('YAML_EMAIL_NAME', 'CodeFever');
    define('YAML_ALLOWREGISTER', TRUE);
    define('COMMON_STATUS_NORMAL', 1);
    require dirname(__DIR__, 2) . '/application/libraries/service/AccessControl/AccountAccess.php';
    require __DIR__ . '/email_code_fixture.php';
    require $root . '/libraries/service/Utility/EmailCode.php';
    foreach (['Driver/Mail', 'EmailSender', 'EmailTemplate'] as $file) {
        require $root . '/libraries/service/MessageService/Email/' . $file . '.php';
    }
    class Base {
        public $input;
        public $userModel;
        public function _ajax_message($code = 0, $text = '', $extra = []) { return [$code, $extra]; }
    }
    function lang($name) { return $name; }
    function check($ok, $label) {
        if (!$ok) { throw new RuntimeException($label); }
    }
    require $root . '/controllers/user.php';
    class ResetFixture extends User {
        public $post = [];
        public $updated = [];
        public function __construct() {
            $this->input = $this->userModel = $this;
            $this->emailCodes = new EmailCode(new EmailCodeDatabase());
        }
        public function post($key) { return $this->post[$key] ?? ''; }
        public function getInfoByEmail($email) {
            return strtolower($email) === 'alice+alias@example.org' ? $this->get('alice') : [];
        }
        public function get($user) { return ['u_key' => $user, 'u_status' => 1, 'u_auth_version' => '', 'u_email' => 'alice+alias@example.org']; }
        public function updateUser($key, $data) { $this->updated[] = $key; return TRUE; }
    }
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $user = new ResetFixture();
    $mail = [];
    foreach (['-option@example.org', "user@example.org\nBcc: other@example.org", 'a@example.org,b@example.org'] as $bad) {
        check(!EmailSender::send($bad, 'subject', 'body'), 'invalid recipient blocked by driver');
        $user->post = ['email' => $bad];
        check($user->register()[0] === 2 && $user->getResetPasswordCode()[0] === 3, 'invalid address blocked at entry');
    }
    $user->post = ['email' => 'unknown@example.org'];
    check($user->getResetPasswordCode()[0] === 0 && !$mail, 'unknown address not mailed');
    $user->post = ['email' => 'Alice+alias@example.org', 'emailCode' => '123456'];
    check($user->resetPassword()[0] === 8, 'cannot skip delivery');
    $user->getResetPasswordCode();
    $user->getResetPasswordCode();
    check(count($mail) === 1 && $mail[0][0] === 'alice+alias@example.org', 'one message to stored address');
    check(preg_match('/\d{6}/', $mail[0][2], $matches), 'verification email content');
    $user->post['emailCode'] = $matches[0];
    [$status, $result] = $user->resetPassword();
    check($status === 0 && preg_match('/key=([a-f0-9]{32})$/', $result['redirect'], $matches), 'valid reset grant');
    check($user->resetPassword()[0] === 8, 'code consumed');
    $user->post = ['mode' => 'reset', 'password' => 'test-password', 'key' => str_repeat('a', 32)];
    $_SESSION[$user->post['key']] = json_encode(['value' => 'alice', 'expires_in' => 600, 'time' => time()]);
    check($user->resetPassword()[0] === 100, 'other session grants cannot reset passwords');
    $user->post['key'] = $matches[1];
    check($user->resetPassword()[0] === 0 && $user->resetPassword()[0] === 100, 'one-time reset grant');
    check($user->updated === ['alice'], 'password changed once');
    session_destroy();
    echo "Password reset and mail checks passed.\n";
}
