<?php
namespace service\MessageService\Email\Driver;

use service\MessageService\Email\EmailSender;

class Mail {
    static function send (string $to, string $title, string $body)
    {
        if (!EmailSender::validAddress($to) || !EmailSender::validAddress(YAML_EMAIL_FROM)
            || preg_match('/[\r\n\x00]/', $title . YAML_EMAIL_NAME)) {
            return FALSE;
        }

        // Keep addresses out of command-line arguments and verification codes out of logs.
        $from = '=?UTF-8?B?' . base64_encode(YAML_EMAIL_NAME) . '?= <' . YAML_EMAIL_FROM . '>';
        $subject = '=?UTF-8?B?' . base64_encode($title) . '?=';
        return mail($to, $subject, $body, [
            'From' => $from,
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }
}
