<?php
use service\Utility\InstallationSecrets;
$root = dirname(__DIR__, 2);
define('BASEPATH', $root . '/system/');
require BASEPATH . 'libraries/Session.php';
require $root . '/application/libraries/service/Utility/InstallationSecrets.php';
function check($ok, $label) {
    if (!$ok) { throw new RuntimeException($label); }
}
function secrets($yaml) {
    preg_match('/^  key: (\S+)$/m', $yaml, $key);
    preg_match('/^  token: (\S+)$/m', $yaml, $token);
    return ['session' => ['key' => $key[1]], 'gateway' => ['token' => $token[1]]];
}
$template = file_get_contents($root . '/env.template.yaml');
check(!InstallationSecrets::valid(secrets($template)), 'no template credentials');
check(!InstallationSecrets::valid([]), 'missing keys');
$first = InstallationSecrets::initialize($template);
$env = secrets($first);
check(InstallationSecrets::valid($env), 'initialized secrets');
check(InstallationSecrets::initialize($first) === $first, 'stable on restart');
$other = secrets(InstallationSecrets::initialize($template));
check($env['session'] !== $other['session'] && $env['gateway'] !== $other['gateway'], 'independent installations');
check(!InstallationSecrets::valid(['session' => $env['session'], 'gateway' => ['token' => $env['session']['key']]]), 'distinct secrets');

$session = (new ReflectionClass(CI_Session::class))->newInstanceWithoutConstructor();
$session->encryption_key = $env['session']['key'];
$session->now = time();
$session->sess_match_ip = $session->sess_match_useragent = FALSE;
$session->CI = (object) ['input' => new class {
    public $value;
    public function cookie($name) { return $this->value; }
}];
$data = ['session_id' => 'example', 'ip_address' => '192.0.2.1', 'last_activity' => time(),
    'user_agent' => 'test', 'userInfo' => ['u_key' => 'user'], 'lang' => 'zh-cn'];
$cookie = $session->_encode_cookie($data);
$session->CI->input->value = $cookie;
check($session->sess_read() && $session->userdata === $data, 'authentic session round-trip');
check($cookie !== $session->_encode_cookie($data), 'fresh nonce');
foreach ([0, 14, 30] as $position) {
    $raw = base64_decode($cookie);
    $raw[$position] = chr(ord($raw[$position]) ^ 1);
    check($session->_decode_cookie(base64_encode($raw)) === FALSE, 'reject tampering');
}
foreach (['', [], substr($cookie, 0, 32), base64_encode(serialize($data))] as $bad) {
    check($session->_decode_cookie($bad) === FALSE, 'reject malformed and legacy data');
}
$session->encryption_key = $other['session']['key'];
check($session->_decode_cookie($cookie) === FALSE, 'rotation invalidates previous sessions');
echo "Installation and session checks passed.\n";
