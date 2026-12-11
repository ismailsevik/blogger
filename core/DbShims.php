<?php
/**
 * PDO-Compatible Lightweight Shims for Native SQLite3 and MySQLi Extensions
 * Automatically activates when pdo_sqlite or pdo_mysql is missing in php.ini
 * (common in Android KSWEB and minimal shared PHP builds).
 * Compatible with PHP 7.4 through PHP 8.5+.
 */

class Sqlite3StmtShim
{
    private SQLite3 $db;
    private string $sql;
    private ?SQLite3Stmt $stmt = null;
    private ?SQLite3Result $res = null;
    private int $affectedRows = 0;
    private array $bound = [];

    public function __construct(SQLite3 $db, string $sql, ?SQLite3Result $res = null, ?SQLite3Stmt $stmt = null)
    {
        $this->db = $db;
        $this->sql = $sql;
        $this->res = $res;
        $this->stmt = $stmt;
    }

    public function __destruct()
    {
        $this->closeCursor();
    }

    public function closeCursor(): bool
    {
        if ($this->res !== null) {
            try {
                $this->res->finalize();
            } catch (Throwable $ignore) {
            }
            $this->res = null;
        }
        if ($this->stmt !== null) {
            try {
                $this->stmt->close();
            } catch (Throwable $ignore) {
            }
            $this->stmt = null;
        }
        return true;
    }

    public function bindValue($param, $value, int $type = 0): bool
    {
        $this->bound[$param] = [$value, $type];
        return true;
    }

    public function execute(?array $params = null): bool
    {
        $this->closeCursor();
        $stmt = $this->db->prepare($this->sql);
        if (!$stmt) {
            throw new RuntimeException('SQLite3 prepare hatası: ' . $this->db->lastErrorMsg());
        }

        if ($params !== null && !empty($params)) {
            $isList = array_keys($params) === range(0, count($params) - 1);
            if ($isList) {
                foreach ($params as $i => $val) {
                    $this->bindTyped($stmt, $i + 1, $val);
                }
            } else {
                foreach ($params as $k => $val) {
                    $key = (is_string($k) && $k !== '' && $k[0] !== ':') ? (':' . $k) : $k;
                    $this->bindTyped($stmt, $key, $val);
                }
            }
        } elseif (!empty($this->bound)) {
            foreach ($this->bound as $param => $entry) {
                $this->bindTyped($stmt, $param, $entry[0]);
            }
        }

        $result = $stmt->execute();
        if ($result === false) {
            try {
                $stmt->close();
            } catch (Throwable $ignore) {
            }
            throw new RuntimeException('SQLite3 execute hatası: ' . $this->db->lastErrorMsg());
        }

        $this->stmt = $stmt;
        $this->res = $result;
        $this->affectedRows = $this->db->changes();
        return true;
    }

    private function bindTyped(SQLite3Stmt $stmt, $param, $val): void
    {
        if ($val === null) {
            $stmt->bindValue($param, null, SQLITE3_NULL);
        } elseif (is_bool($val)) {
            $stmt->bindValue($param, $val ? 1 : 0, SQLITE3_INTEGER);
        } elseif (is_int($val)) {
            $stmt->bindValue($param, $val, SQLITE3_INTEGER);
        } elseif (is_float($val)) {
            $stmt->bindValue($param, $val, SQLITE3_FLOAT);
        } else {
            $stmt->bindValue($param, (string)$val, SQLITE3_TEXT);
        }
    }

    public function fetch(int $mode = 0)
    {
        if (!$this->res) {
            return false;
        }
        $isNum = defined('PDO::FETCH_NUM') && $mode === PDO::FETCH_NUM;
        $isBoth = defined('PDO::FETCH_BOTH') && $mode === PDO::FETCH_BOTH;
        $isObj = defined('PDO::FETCH_OBJ') && $mode === PDO::FETCH_OBJ;
        $sqliteMode = $isNum ? SQLITE3_NUM : ($isBoth ? SQLITE3_BOTH : SQLITE3_ASSOC);
        $row = $this->res->fetchArray($sqliteMode);
        if ($row === false) {
            return false;
        }
        return $isObj ? (object)$row : $row;
    }

    public function fetchAll(int $mode = 0, ...$args): array
    {
        if (!$this->res) {
            return [];
        }
        $isCol = defined('PDO::FETCH_COLUMN') && $mode === PDO::FETCH_COLUMN;
        $isKeyPair = defined('PDO::FETCH_KEY_PAIR') && $mode === PDO::FETCH_KEY_PAIR;
        $isNum = defined('PDO::FETCH_NUM') && $mode === PDO::FETCH_NUM;
        $isObj = defined('PDO::FETCH_OBJ') && $mode === PDO::FETCH_OBJ;

        $rows = [];
        if ($isCol) {
            $colIdx = isset($args[0]) ? (int)$args[0] : 0;
            while (($row = $this->res->fetchArray(SQLITE3_NUM)) !== false) {
                $rows[] = array_key_exists($colIdx, $row) ? $row[$colIdx] : null;
            }
            return $rows;
        }
        if ($isKeyPair) {
            while (($row = $this->res->fetchArray(SQLITE3_NUM)) !== false) {
                if (array_key_exists(0, $row)) {
                    $rows[$row[0]] = $row[1] ?? null;
                }
            }
            return $rows;
        }

        $sqliteMode = $isNum ? SQLITE3_NUM : SQLITE3_ASSOC;
        while (($row = $this->res->fetchArray($sqliteMode)) !== false) {
            $rows[] = $isObj ? (object)$row : $row;
        }
        return $rows;
    }

    public function fetchColumn(int $col = 0)
    {
        if (!$this->res) {
            return false;
        }
        $row = $this->res->fetchArray(SQLITE3_NUM);
        return ($row !== false && array_key_exists($col, $row)) ? $row[$col] : false;
    }

    public function rowCount(): int
    {
        return $this->affectedRows;
    }
}

class Sqlite3PdoShim
{
    private SQLite3 $db;
    private bool $inTx = false;
    private bool $closed = false;

    public function __construct(string $path)
    {
        $flags = (defined('SQLITE3_OPEN_READWRITE') && defined('SQLITE3_OPEN_CREATE'))
            ? (SQLITE3_OPEN_READWRITE | SQLITE3_OPEN_CREATE)
            : 6;
        $this->db = new SQLite3($path, $flags);
        if (method_exists($this->db, 'enableExceptions')) {
            $this->db->enableExceptions(true);
        }
        $this->db->busyTimeout(5000);
    }

    public function __destruct()
    {
        $this->close();
    }

    public function close(): void
    {
        if (!$this->closed) {
            $this->closed = true;
            try {
                $this->db->close();
            } catch (Throwable $ignore) {
            }
        }
    }

    public function exec(string $sql): int
    {
        $ok = $this->db->exec($sql);
        if ($ok === false) {
            throw new RuntimeException('SQLite3 exec hatası: ' . $this->db->lastErrorMsg());
        }
        return $this->db->changes();
    }

    public function query(string $sql): Sqlite3StmtShim
    {
        $res = $this->db->query($sql);
        if ($res === false) {
            throw new RuntimeException('SQLite3 query hatası: ' . $this->db->lastErrorMsg());
        }
        return new Sqlite3StmtShim($this->db, $sql, $res ?: null);
    }

    public function prepare(string $sql): Sqlite3StmtShim
    {
        return new Sqlite3StmtShim($this->db, $sql);
    }

    public function lastInsertId(?string $name = null): string
    {
        return (string)$this->db->lastInsertRowID();
    }

    public function quote(string $str, int $type = 0): string
    {
        return "'" . SQLite3::escapeString($str) . "'";
    }

    public function beginTransaction(): bool
    {
        if ($this->inTx) {
            return false;
        }
        $this->exec('BEGIN IMMEDIATE');
        $this->inTx = true;
        return true;
    }

    public function commit(): bool
    {
        if (!$this->inTx) {
            return false;
        }
        $this->exec('COMMIT');
        $this->inTx = false;
        return true;
    }

    public function rollBack(): bool
    {
        if (!$this->inTx) {
            return false;
        }
        $this->exec('ROLLBACK');
        $this->inTx = false;
        return true;
    }

    public function inTransaction(): bool
    {
        return $this->inTx;
    }

    public function setAttribute(int $attribute, $value): bool
    {
        if (defined('PDO::ATTR_TIMEOUT') && $attribute === PDO::ATTR_TIMEOUT) {
            $this->db->busyTimeout(max(1, (int)$value) * 1000);
        }
        return true;
    }

    public function getAttribute(int $attribute)
    {
        if (defined('PDO::ATTR_DRIVER_NAME') && $attribute === PDO::ATTR_DRIVER_NAME) {
            return 'sqlite';
        }
        if (defined('PDO::ATTR_SERVER_VERSION') && $attribute === PDO::ATTR_SERVER_VERSION) {
            $ver = SQLite3::version();
            return (string)($ver['versionString'] ?? '');
        }
        return null;
    }
}

class MysqliStmtShim
{
    private mysqli $db;
    private string $sql;
    private array $rows = [];
    private int $cursor = 0;
    private int $affectedRows = 0;

    public function __construct(mysqli $db, string $sql, array $prefetched = [])
    {
        $this->db = $db;
        $this->sql = $sql;
        $this->rows = $prefetched;
    }

    public function closeCursor(): bool
    {
        $this->rows = [];
        $this->cursor = 0;
        return true;
    }

    public function execute(?array $params = null): bool
    {
        $this->rows = [];
        $this->cursor = 0;
        $this->affectedRows = 0;
        $stmt = $this->db->prepare($this->sql);
        if (!$stmt) {
            throw new RuntimeException('MySQLi prepare hatası: ' . $this->db->error);
        }
        if ($params !== null && !empty($params)) {
            $types = '';
            $vals = [];
            foreach (array_values($params) as $v) {
                if (is_int($v) || is_bool($v)) $types .= 'i';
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
        $this->affectedRows = max(0, (int)$stmt->affected_rows);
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

    public function fetch(int $mode = 0)
    {
        if (!isset($this->rows[$this->cursor])) return false;
        $row = $this->rows[$this->cursor++];
        if (defined('PDO::FETCH_NUM') && $mode === PDO::FETCH_NUM) {
            return array_values($row);
        }
        if (defined('PDO::FETCH_OBJ') && $mode === PDO::FETCH_OBJ) {
            return (object)$row;
        }
        return $row;
    }

    public function fetchAll(int $mode = 0, ...$args): array
    {
        $out = array_slice($this->rows, $this->cursor);
        $this->cursor = count($this->rows);
        if (defined('PDO::FETCH_COLUMN') && $mode === PDO::FETCH_COLUMN) {
            $colIdx = isset($args[0]) ? (int)$args[0] : 0;
            return array_map(static function ($r) use ($colIdx) {
                $vals = array_values($r);
                return array_key_exists($colIdx, $vals) ? $vals[$colIdx] : null;
            }, $out);
        }
        if (defined('PDO::FETCH_NUM') && $mode === PDO::FETCH_NUM) {
            return array_map('array_values', $out);
        }
        if (defined('PDO::FETCH_OBJ') && $mode === PDO::FETCH_OBJ) {
            return array_map(static fn($r) => (object)$r, $out);
        }
        return $out;
    }

    public function fetchColumn(int $col = 0)
    {
        $row = $this->fetch();
        if ($row === false) return false;
        $vals = array_values($row);
        return array_key_exists($col, $vals) ? $vals[$col] : false;
    }

    public function rowCount(): int
    {
        return $this->affectedRows;
    }
}

class MysqliPdoShim
{
    private mysqli $db;
    private bool $inTx = false;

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

    public function exec(string $sql): int
    {
        $ok = $this->db->query($sql);
        if ($ok === false) {
            throw new RuntimeException('MySQLi exec hatası: ' . $this->db->error);
        }
        return max(0, (int)$this->db->affected_rows);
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

    public function lastInsertId(?string $name = null): string
    {
        return (string)$this->db->insert_id;
    }

    public function quote(string $str, int $type = 0): string
    {
        return "'" . $this->db->real_escape_string($str) . "'";
    }

    public function beginTransaction(): bool
    {
        if ($this->inTx) return false;
        $this->inTx = $this->db->begin_transaction();
        return $this->inTx;
    }

    public function commit(): bool
    {
        if (!$this->inTx) return false;
        $ok = $this->db->commit();
        $this->inTx = false;
        return $ok;
    }

    public function rollBack(): bool
    {
        if (!$this->inTx) return false;
        $ok = $this->db->rollback();
        $this->inTx = false;
        return $ok;
    }

    public function inTransaction(): bool
    {
        return $this->inTx;
    }
}
