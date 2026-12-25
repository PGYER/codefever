<?php

namespace service\MessageService\Email;

class EmailSender
{
    const DRIVER_MAIL = 'service\MessageService\Email\Driver\Mail';

    static public function validAddress($email)
    {
        return is_string($email) && $email !== '' && $email[0] !== '-'
            && !preg_match('/[\s,;<>|"\x00]/', $email)
            && filter_var($email, FILTER_VALIDATE_EMAIL) !== FALSE;
    }

    static public function send(
        string $email,
        string $title,
        string $body,
        string $driver = self::DRIVER_MAIL
    ) {
        $result = $driver::send($email, $title, $body);
        return $result;
    }
}
