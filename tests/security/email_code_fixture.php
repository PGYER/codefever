<?php
// Minimal CI database adapter. Keep the actual conditional updates and deletes.
class EmailCodeDatabase
{
    public $sql;
    private $affected;

    public function __construct()
    {
        $this->sql = new PDO('sqlite::memory:');
        $this->sql->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->sql->exec('CREATE TABLE cc_email_codes (
            slot TEXT PRIMARY KEY, digest TEXT, hits INTEGER DEFAULT 0, expires INTEGER NOT NULL
        )');
    }

    public function dbprefix($table) { return 'cc_' . $table; }
    public function affected_rows() { return $this->affected; }

    public function query($sql, $params)
    {
        $statement = $this->sql->prepare(str_replace(['INSERT IGNORE', ' LIMIT 500'], ['INSERT OR IGNORE', ''], $sql));
        foreach ($params as $i => $param) {
            $statement->bindValue($i + 1, $param, is_int($param) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $statement->execute();
        $this->affected = $statement->rowCount();
        return TRUE;
    }
}
