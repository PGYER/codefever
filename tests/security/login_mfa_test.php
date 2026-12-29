<?php
use service\Utility\GoogleAuthenticator;

define('COMMON_STATUS_NORMAL', 1);
define('APPPATH', sys_get_temp_dir() . '/cf-login-' . bin2hex(random_bytes(8)));
mkdir(APPPATH . '/controllers', 0700, TRUE);
mkdir(APPPATH . '/libraries', 0700);
file_put_contents(APPPATH . '/controllers/base.php', '<?php');
file_put_contents(APPPATH . '/libraries/Captcha.php', '<?php');
register_shutdown_function(function () {
    unlink(APPPATH . '/controllers/base.php');
    unlink(APPPATH . '/libraries/Captcha.php');
    rmdir(APPPATH . '/controllers');
    rmdir(APPPATH . '/libraries');
    rmdir(APPPATH);
});

$root = dirname(__DIR__, 2) . '/application';
require __DIR__ . '/email_code_fixture.php';
require $root . '/libraries/service/AccessControl/AccountAccess.php';
require $root . '/libraries/service/Utility/AttemptLimiter.php';
require $root . '/libraries/service/Utility/GoogleAuthenticator.php';
require $root . '/controllers/user.php';

function lang($name) { return $name; }
function check($ok, $label) {
    if (!$ok) { throw new RuntimeException($label); }
}
class Base {
    public $input, $userModel, $session, $db;
    public function _ajax_message($code, $text, $extra = []) { return [$code, $extra]; }
}
class LoginFixture extends User {
    public $post, $identity;
    public $row = ['u_key' => 'alice', 'u_status' => 1, 'u_auth_version' => '', 'u_2fa' => 'JBSWY3DPEHPK3PXP'];
    public function __construct() {
        $this->session = $this->input = $this->userModel = $this;
        $this->db = new EmailCodeDatabase();
    }
    public function post($key) { return $this->post[$key]; }
    public function getInfoByEmail($email) { return $this->row; }
    public function getInfoByPwd($email, $password) { return $this->row; }
    public function get($key) { return $this->row; }
    public function set_userdata($name, $value) { $this->identity = $value; }
    public function begin() {
        $this->post = ['email' => 'alice@example.org', 'password' => 'fixture'];
        return $this->login();
    }
    public function submit($key, $code) {
        $this->post = compact('key', 'code');
        return $this->verify()[0];
    }
}
$_SERVER['REQUEST_METHOD'] = 'POST';
$login = new LoginFixture();
$otp = new GoogleAuthenticator();
$secret = $login->row['u_2fa'];
$code = $otp->getCode($secret);
$first = $login->begin()[1]['key'];
$key = $login->begin()[1]['key'];
check($login->submit($first, $code) === 100, 'superseded challenge rejected');
check($login->submit($key, $code) === 0 && $login->identity['u_key'] === 'alice', 'valid MFA login');
$login->identity = NULL;
check($login->submit($key, $code) === 100, 'challenge single use');
check($login->submit($login->begin()[1]['key'], $code) === 1 && !$login->identity, 'time step cannot be reused');
$key = $login->begin()[1]['key'];
$login->row['u_auth_version'] = 'rotated';
check($login->submit($key, $code) === 100, 'stale challenge after reactivation');
$key = $login->begin()[1]['key'];
$login->row['u_status'] = 2;
check($login->submit($key, $code) === 100 && $login->begin()[0] === 4, 'disabled user denied');
$login = new LoginFixture();
$key = $login->begin()[1]['key'];
$pending = json_decode($_SESSION['mfa'], TRUE);
check($pending['expires_in'] === 180, 'short lifetime');
$pending['time'] -= 181;
$_SESSION['mfa'] = json_encode($pending);
check($login->submit($key, $code) === 100, 'expired challenge');
$key = $login->begin()[1]['key'];
for ($i = 0; $i < 5; $i++) {
    check($login->submit($key, 'invalid') === 1, 'attempt counted');
}
$_SERVER['REMOTE_ADDR'] = '192.0.2.1';
check($login->submit($login->begin()[1]['key'], $code) === 100 && !$login->identity, 'budget persists across IP and challenge changes');
$login->row['u_2fa'] = '';
check($login->begin()[0] === 0 && $login->identity['u_auth_version'] === '', 'ordinary login');
session_destroy();
echo "Login and MFA checks passed.\n";
