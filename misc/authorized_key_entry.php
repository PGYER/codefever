<?php

use service\Utility\Helper;

require_once dirname(__DIR__) . '/application/libraries/service/Utility/Helper.php';

function addAuthorizedKey(array $data)
{
    if (!Helper::isAuthorizedKeyEntry($data)) {
        return FALSE;
    }

    global $config;

    $sshGateway = dirname(BASE_PATH) . '/ssh-gateway/shell/main';
    $authorized = [
        "command=\"PATH=\$PATH:" . dirname($config['cli']['git']) . " && {$sshGateway} \$SSH_ORIGINAL_COMMAND {$data['user']}\",no-port-forwarding,no-X11-forwarding,no-agent-forwarding,no-pty",
        $data['type'],
        $data['key'],
    ];

    return file_put_contents(AUTHORIZE_KEYS_FILE, implode(' ', $authorized) . "\n", FILE_APPEND | LOCK_EX) !== FALSE;
}

function removeAuthorizedKey(array $data)
{
    $owner = $data['owner'] ?? NULL;
    if (!Helper::isAuthorizedKeyEntry(['user' => $owner] + $data)) {
        return FALSE;
    }

    $file = fopen(AUTHORIZE_KEYS_FILE, 'r+');
    if (!$file) {
        return FALSE;
    }
    try {
        if (!flock($file, LOCK_EX)) {
            return FALSE;
        }
        $original = stream_get_contents($file);
        if ($original === FALSE) {
            return FALSE;
        }
        // Match only a managed forced command. A trailing key comment is optional.
        $pattern = '~^command="[^"]*/ssh-gateway/shell/main \$SSH_ORIGINAL_COMMAND ([A-Za-z0-9_]+)",\S+\s+(\S+)\s+(\S+)(?:\s|$)~';
        $lines = explode("\n", $original);
        foreach ($lines as $i => $line) {
            if (preg_match($pattern, $line, $fields) && $fields[1] === $owner
                && $fields[2] === $data['type'] && $fields[3] === $data['key']) {
                unset($lines[$i]);
            }
        }
        $updated = implode("\n", $lines);
        return $updated === $original || (rewind($file)
            && fwrite($file, $updated) === strlen($updated) && ftruncate($file, strlen($updated)));
    } finally {
        fclose($file);
    }
}
