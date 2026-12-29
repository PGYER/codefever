<?php
namespace service\Utility;

class AttemptLimiter
{
    private $db;
    private $table;

    public function __construct($db)
    {
        $this->db = $db;
        $this->table = '`' . $db->dbprefix('email_codes') . '`';
    }

    // Claim one attempt with a conditional update. Concurrent requests cannot
    // exceed the limit, and sending a replacement never resets the check budget.
    public function take(string $scope, int $limit, int $seconds)
    {
        if (random_int(1, 100) === 1) {
            $this->db->query("DELETE FROM {$this->table} WHERE expires <= ? LIMIT 500", [time()]);
        }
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
}
