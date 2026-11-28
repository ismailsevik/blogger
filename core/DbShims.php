<?php
/**
 * PDO-Compatible Lightweight Shims for Native SQLite3 and MySQLi Extensions
 * Automatically activates when pdo_sqlite or pdo_mysql is missing in php.ini
 * (common in Android KSWEB and minimal shared PHP builds).
 */

class Sqlite3StmtShim
{
    private SQLite3 $db;
    private string $sql;
    private ?SQLite3Result $res = null;

    public function __construct(SQLite3 $db, string $sql, ?SQLite3Result $res = null)
    {
        $this->db = $db;
        $this->sql = $sql;
        $this->res = $res;
    }

    public function execute(array $params = []): bool
    {
        $stmt = $this->db->prepare($this->sql);
        if (!$stmt) {
            throw new RuntimeException('SQLite3 prepare hatası: ' . $this->db->lastErrorMsg());
        }
        foreach (array_values($params) as $i => $val) {
            if ($val === null) {
                $stmt->bindValue($i + 1, null, SQLITE3_NULL);
            } elseif (is_int($val)) {
                $stmt->bindValue($i + 1, $val, SQLITE3_INTEGER);
            } elseif (is_float($val)) {
                $stmt->bindValue($i + 1, $val, SQLITE3_FLOAT);
            } else {
                $stmt->bindValue($i + 1, (string)$val, SQLITE3_TEXT);
            }
        }
        $result = $stmt->execute();
        if ($result === false) {
            throw new RuntimeException('SQLite3 execute hatası: ' . $this->db->lastErrorMsg());
        }
        $this->res = $result;
        return true;
    }

    public function fetch()
    {
        if (!$this->res) return false;
        return $this->res->fetchArray(SQLITE3_ASSOC);
    }

    public function fetchAll(): array
    {
        if (!$this->res) return [];
        $rows = [];
        while (($row = $this->res->fetchArray(SQLITE3_ASSOC)) !== false) {
            $rows[] = $row;
        }
        return $rows;
    }

    public function fetchColumn(int $col = 0)
    {
        if (!$this->res) return false;
        $row = $this->res->fetchArray(SQLITE3_NUM);
        return ($row !== false && array_key_exists($col, $row)) ? $row[$col] : false;
    }
}

class Sqlite3PdoShim
{
    private SQLite3 $db;

    public function __construct(string $path)
    {
        $this->db = new SQLite3($path);
        $this->db->enableExceptions(true);
        $this->db->busyTimeout(5000);
    }

    public function exec(string $sql): bool
    {
        return $this->db->exec($sql);
    }

    public function query(string $sql): Sqlite3StmtShim
    {
        $res = $this->db->query($sql);
        return new Sqlite3StmtShim($this->db, $sql, $res ?: null);
    }

    public function prepare(string $sql): Sqlite3StmtShim
    {
        return new Sqlite3StmtShim($this->db, $sql);
    }

    public function lastInsertId(): string
    {
        return (string)$this->db->lastInsertRowID();
    }

    public function quote(string $str): string
    {
        return "'" . SQLite3::escapeString($str) . "'";
    }
}

class MysqliStmtShim
{
    private mysqli $db;
    private string $sql;
    private array $rows = [];
    private int $cursor = 0;

    public function __construct(mysqli $db, string $sql, array $prefetched = [])
    {
        $this->db = $db;
        $this->sql = $sql;
        $this->rows = $prefetched;
    }

    public function execute(array $params = []): bool
    {
        $this->rows = [];
        $this->cursor = 0;
        $stmt = $this->db->prepare($this->sql);
        if (!$stmt) {
            throw new RuntimeException('MySQLi prepare hatası: ' . $this->db->error);
        }
        if (!empty($params)) {
            $types = '';
            $vals = [];
            foreach (array_values($params) as $v) {
                if (is_int($v)) $types .= 'i';
                elseif (is_float($v)) $types .= 'd';
                else $types .= 's';
                $vals[] = $v === null ? null : (is_bool($v) ? (int)$v : $v);
            }
            $refs = [$types];
            foreach ($vals as $k => &$valRef) {
                $refs[] = &$valRef;
            }
            call_user_func_array([$stmt, 'bind_param'], $refs);
        }
        if (!$stmt->execute()) {
            $err = $stmt->error;
            $stmt->close();
            throw new RuntimeException('MySQLi execute hatası: ' . $err);
        }
        if (method_exists($stmt, 'get_result')) {
            $res = $stmt->get_result();
            if ($res instanceof mysqli_result) {
                while ($row = $res->fetch_assoc()) {
                    $this->rows[] = $row;
                }
                $res->free();
            }
        } else {
            $meta = $stmt->result_metadata();
            if ($meta) {
                $fields = [];
                $rowBuf = [];
                while ($field = $meta->fetch_field()) {
                    $rowBuf[$field->name] = null;
                    $fields[] = &$rowBuf[$field->name];
                }
                call_user_func_array([$stmt, 'bind_result'], $fields);
                while ($stmt->fetch()) {
                    $copy = [];
                    foreach ($rowBuf as $k => $v) $copy[$k] = $v;
                    $this->rows[] = $copy;
                }
            }
        }
        $stmt->close();
        return true;
    }

    public function fetch()
    {
        if (!isset($this->rows[$this->cursor])) return false;
        return $this->rows[$this->cursor++];
    }

    public function fetchAll(): array
    {
        $out = array_slice($this->rows, $this->cursor);
        $this->cursor = count($this->rows);
        return $out;
    }

    public function fetchColumn(int $col = 0)
    {
        $row = $this->fetch();
        if ($row === false) return false;
        $vals = array_values($row);
        return array_key_exists($col, $vals) ? $vals[$col] : false;
    }
}

class MysqliPdoShim
{
    private mysqli $db;

    public function __construct(string $host, int $port, string $dbname, string $user, string $pass, string $charset = 'utf8mb4')
    {
        mysqli_report(MYSQLI_REPORT_OFF);
        $conn = @new mysqli($host, $user, $pass, '', $port);
        if ($conn->connect_errno) {
            throw new RuntimeException('MySQLi bağlantı hatası: ' . $conn->connect_error);
        }
        $conn->set_charset($charset);
        $safeDb = preg_replace('/[^a-zA-Z0-9_]/', '', $dbname) ?: 'blogger';
        $conn->query("CREATE DATABASE IF NOT EXISTS `{$safeDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        if (!$conn->select_db($safeDb)) {
            throw new RuntimeException('MySQLi veritabanı seçilemedi: ' . $conn->error);
        }
        $this->db = $conn;
    }

    public function exec(string $sql): bool
    {
        $ok = $this->db->query($sql);
        if ($ok === false) {
            throw new RuntimeException('MySQLi exec hatası: ' . $this->db->error);
        }
        return true;
    }

    public function query(string $sql): MysqliStmtShim
    {
        $res = $this->db->query($sql);
        if ($res === false) {
            throw new RuntimeException('MySQLi query hatası: ' . $this->db->error);
        }
        $rows = [];
        if ($res instanceof mysqli_result) {
            while ($r = $res->fetch_assoc()) $rows[] = $r;
            $res->free();
        }
        return new MysqliStmtShim($this->db, $sql, $rows);
    }

    public function prepare(string $sql): MysqliStmtShim
    {
        return new MysqliStmtShim($this->db, $sql);
    }

    public function lastInsertId(): string
    {
        return (string)$this->db->insert_id;
    }

    public function quote(string $str): string
    {
        return "'" . $this->db->real_escape_string($str) . "'";
    }
}
