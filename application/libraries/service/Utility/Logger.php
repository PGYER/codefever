<?php

namespace service\Utility;

use service\Network\Request;
use service\Event\ServiceEvent;

class Logger {

    const SCOPE_API = 'api';
    const SCOPE_EVENT = 'event';
    const SCOPE_SCHEDULE = 'schedule';
    const SCOPE_SYSTEM = 'system';
    const SCOPE_SMS = 'sms';
    const SCOPE_EMAIL = 'email';

    private static function getLogPath ($subDir) {
        $path = APPPATH . '/logs/' . $subDir;

        if (!is_dir($path)) {
            mkdir($path, 0750, TRUE);
        }

        return $path . '/' . date('Ymd') . '.log';
    }

    static function Log(string $log = '', string $scope) {
        $path = self::getLogPath($scope);
        $log = '[' . date('Y-m-d H:i:s u') . '] : ' . $log . PHP_EOL;
        $mask = umask(0027);
        try {
            return file_put_contents($path, $log, FILE_APPEND | LOCK_EX) !== FALSE;
        } finally {
            umask($mask);
        }
    }

    static function WebRequestLog (Request $request, int $statusCode = 200, int $errorCode = 0, string $response = '') {
        // Bodies and query strings can contain secrets under arbitrary field names.
        return implode(PHP_EOL, [
            'Log A Request: ',
            'Time Point: From ' . $request::getRequestTime() . ' To ' . microtime(),
            'ID: ' . $request->id,
            $request->method . ' ' . strtok($request->uri, '?'),
            'Response: ' . $statusCode . ' (' . $errorCode . '), bytes: ' . strlen($response)
        ]);
    }

    static function EventDispatchLog (ServiceEvent $event, string $startTime, array $handler) {
        return implode(PHP_EOL, [
            'Log Event Dispatch: ',
            'Time Point: From ' . $startTime . ' To ' . microtime(),
            'ID: ' . $event->id,
            'Handler: ' . implode('|', $handler),
            implode(' ', [substr($event->getContent(), 0, 1024), ' [First KB Only]'])
        ]);
    }
}
