<?php
namespace service\Network {
    class Request {
        public static $data;
        public static function parse() { return (object) ['parsed' => self::$data]; }
    }
    class Response {
        public static function reject($code) { throw new \RuntimeException('Rejected', $code); }
        public static function output($data) { throw new \RuntimeException('Allowed', 200); }
    }
}
namespace {
    use service\Network\Request;
    define('COMMON_STATUS_NORMAL', 1);
    define('APPPATH', sys_get_temp_dir() . '/cf-gateway-' . bin2hex(random_bytes(8)));
    mkdir(APPPATH . '/controllers/apiv1', 0700, TRUE);
    file_put_contents(APPPATH . '/controllers/apiv1/base.php', '<?php');
    register_shutdown_function(function () {
        unlink(APPPATH . '/controllers/apiv1/base.php');
        rmdir(APPPATH . '/controllers/apiv1');
        rmdir(APPPATH . '/controllers');
        rmdir(APPPATH);
    });
    $root = dirname(__DIR__, 2) . '/application';
    require $root . '/libraries/service/AccessControl/AccountAccess.php';
    require $root . '/libraries/service/Utility/Helper.php';
    require $root . '/controllers/apiv1/internal.php';
    class Base {
        public $load, $userModel, $userSshkeyModel, $groupModel;
        public $user;
        public function model($name, $alias) { $this->$alias = $this; }
        public function get($key) { return $this->user; }
        public function getInfoByEmail($email) { return $this->user; }
        public function searchAuthKey($key) { return 'alice'; }
        public function searchByName($name) { throw new RuntimeException('Reached repository lookup', 201); }
    }
    $gateway = (new ReflectionClass(Internal::class))->newInstanceWithoutConstructor();
    $gateway->load = $gateway;
    Request::$data = ['userID' => 'alice', 'user' => 'alice@example.org', 'pass' => 'example',
        'repo' => 'group/repo.git', 'action' => 'read', 'fingerprint' => 'fixture',
        'publicKey' => 'AAAAC3NzaC1lZDI1NTE5AAAAIAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'];
    foreach ([[2, '', 0x0101, 0x0106, 0x0101], [1, 'secret', 0x0101, 201, 200], [1, '', 201, 201, 200]] as $case) {
        [$status, $mfa, $http, $ssh, $key] = $case;
        $gateway->user = ['u_key' => 'alice', 'u_status' => $status, 'u_2fa' => $mfa, 'u_password' => md5(md5('example'))];
        foreach (['authHTTP_get' => $http, 'authSSH_get' => $ssh, 'searchPublicKey_get' => $key] as $method => $expected) {
            try { $gateway->$method(); throw new Exception('no result'); }
            catch (RuntimeException $e) {
                if ($e->getCode() !== $expected) { throw new Exception('Unexpected access decision: ' . $method); }
            }
        }
    }
    echo "Gateway account checks passed.\n";
}
