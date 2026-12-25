<?php
namespace service\Utility;

class EmailCode
{
    const RESET = 'reset';
    const CHANGE = 'change';
    const COMMIT = 'commit';
    const LIFETIME = 300;

    private $db;
    private $table;

    public function __construct($db)
    {
        $this->db = $db;
        $this->table = '`' . $db->dbprefix('email_codes') . '`';
    }

    // Claim one attempt with a conditional update. Concurrent requests cannot
    // exceed the limit, and sending a replacement never resets the check budget.
    private function take(string $scope, int $limit, int $seconds)
    {
        $slot = hash('sha256', $scope);
        $now = time();
        if (!$this->db->query("INSERT IGNORE INTO {$this->table} (slot, expires) VALUES (?, 0)", [$slot])) {
            return FALSE;
        }
        return $this->db->query(
            "UPDATE {$this->table} SET hits = CASE WHEN expires <= ? THEN 1 ELSE hits + 1 END,
             expires = CASE WHEN expires <= ? THEN ? ELSE expires END
             WHERE slot = ? AND (expires <= ? OR hits < ?)",
            [$now, $now, $now + $seconds, $slot, $now, $limit]
        ) && $this->db->affected_rows() === 1;
    }

    private function allowed(string $action, string $purpose, string $user, string $email)
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $window = $action === 'send' ? 900 : self::LIFETIME;
        return $this->take("$action:ip:$ip", 30, $window)
            && $this->take("$action:$purpose:user:$user", 5, $window)
            && $this->take("$action:$purpose:email:" . strtolower($email), 5, $window);
    }

    private function slot(string $purpose, string $user, string $email)
    {
        return hash('sha256', "code:$purpose:$user:$email");
    }

    private function digest(string $slot, string $code)
    {
        return hash_hmac('sha256', $slot . $code, YAML_SESSION_KEY);
    }

    public function issue(string $purpose, string $user, string $email)
    {
        if (!$this->allowed('send', $purpose, $user, $email)
            || !$this->take("cooldown:$purpose:" . strtolower($email), 1, 60)) {
            return FALSE;
        }

        $slot = $this->slot($purpose, $user, $email);
        $code = sprintf('%06d', random_int(0, 999999));
        $saved = $this->db->query(
            "REPLACE INTO {$this->table} (slot, digest, expires) VALUES (?, ?, ?)",
            [$slot, $this->digest($slot, $code), time() + self::LIFETIME]
        );
        if (random_int(1, 20) === 1) {
            $this->db->query("DELETE FROM {$this->table} WHERE expires <= ? LIMIT 500", [time()]);
        }
        return $saved ? $code : FALSE;
    }

    public function consume(string $purpose, string $user, string $email, string $code)
    {
        if (!preg_match('/\A[0-9]{6}\z/', $code) || !$this->allowed('check', $purpose, $user, $email)) {
            return FALSE;
        }

        $slot = $this->slot($purpose, $user, $email);
        $digest = $this->digest($slot, $code);
        // Cap guesses on the challenge itself even across a rate-limit window boundary.
        if (!$this->db->query(
            "UPDATE {$this->table} SET hits = hits + 1 WHERE slot = ? AND digest <> ? AND hits < 5",
            [$slot, $digest]
        ) || $this->db->affected_rows() !== 0) {
            return FALSE;
        }

        // Only the request which deleted the live challenge can succeed.
        return $this->db->query(
            "DELETE FROM {$this->table} WHERE slot = ? AND digest = ? AND expires > ? AND hits < 5",
            [$slot, $digest, time()]
        ) && $this->db->affected_rows() === 1;
    }
}
