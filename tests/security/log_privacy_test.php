<?php
namespace service\Network {
    class Request {
        public $id = 'request-id';
        public $uri = '/api/user/updatePassword?token=private-query';
        public $method = 'POST';
        public $content = 'private-body';
        public $parsed = ['password' => 'private-field'];
        public static function getRequestTime() { return 123; }
    }
}
namespace {
    use service\Utility\Logger;
    define('APPPATH', sys_get_temp_dir() . '/cf-log-' . bin2hex(random_bytes(8)));
    require dirname(__DIR__, 2) . '/application/libraries/service/Utility/Logger.php';
    $log = Logger::WebRequestLog(new service\Network\Request(), 200, 0, 'private-response');
    Logger::Log($log, Logger::SCOPE_API);
    $path = glob(APPPATH . '/logs/api/*.log')[0];
    $result = file_get_contents($path);
    $mode = fileperms($path);
    unlink($path);
    rmdir(dirname($path));
    rmdir(APPPATH . '/logs');
    rmdir(APPPATH);
    if (strpos($result, 'private-') !== FALSE || strpos($result, 'POST /api/user/updatePassword') === FALSE
        || strpos($result, 'request-id') === FALSE || ($mode & 0007)) {
        throw new RuntimeException('Unsafe or incomplete request metadata');
    }
    echo "Log privacy checks passed.\n";
}
