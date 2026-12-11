<?php
/**
 * Zero-Extension Pure-PHP SQLite-Compatible Embedded Database Engine
 *
 * Automatically activates ONLY when a PHP installation (such as KSWEB PHP 8.2–8.5
 * or minimal shared hosting builds) has neither `pdo_sqlite` nor `sqlite3` enabled.
 *
 * Features:
 * - Reads & auto-imports existing binary SQLite 3 (.sqlite) databases in pure PHP
 *   (B-tree pages, overflow pages, varints, serial types, rowid mapping) so switching
 *   PHP versions never loses existing blog data.
 * - Full PDO-compatible API (prepare/execute/query/exec/fetch/fetchAll/fetchColumn/
 *   rowCount/lastInsertId/transactions) supporting all Blogger PHP SQL queries.
 * - Atomic flock-protected storage (<sqlite_path>.phpdb.json).
 */

class SqliteBinaryReader
{
    /**
     * Read all user tables and rows from a standard SQLite 3 binary file in pure PHP.
     * Returns ['tables' => [name => ['columns' => [...], 'pk' => 'id', 'rows' => [...]]]].
     */
    public static function readFile(string $path): ?array
    {
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }
        $size = @filesize($path);
        if (!$size || $size < 100) {
            return null;
        }
        $data = @file_get_contents($path);
        if (!is_string($data) || strlen($data) < 100 || substr($data, 0, 16) !== "SQLite format 3\0") {
            return null;
        }

        $pageSize = unpack('n', substr($data, 16, 2))[1];
        if ($pageSize === 1) {
            $pageSize = 65536;
        }
        if ($pageSize < 512 || ($pageSize & ($pageSize - 1)) !== 0) {
            return null;
        }
        $reservedSpace = ord($data[20]);
        $usableSize = $pageSize - $reservedSpace;
        $totalPages = intdiv(strlen($data), $pageSize);
        if ($totalPages < 1) {
            return null;
        }

        // Read sqlite_master from page 1
        $masterRows = self::readTableBtree($data, 1, $pageSize, $usableSize, $totalPages);
        $tables = [];
        foreach ($masterRows as $mr) {
            $vals = $mr['vals'];
            $type = strtolower((string)($vals[0] ?? ''));
            $name = (string)($vals[1] ?? '');
            $rootPage = (int)($vals[3] ?? 0);
            $createSql = (string)($vals[4] ?? '');
            if ($type !== 'table' || $name === '' || strpos($name, 'sqlite_') === 0 || $rootPage < 1) {
                continue;
            }
            $schema = PurePhpSqlEngine::parseCreateTableColumns($createSql);
            $cols = $schema['columns'];
            $pk = $schema['pk'];
            $colNames = array_keys($cols);

            $rawRows = self::readTableBtree($data, $rootPage, $pageSize, $usableSize, $totalPages);
            $rows = [];
            $maxId = 0;
            foreach ($rawRows as $rr) {
                $rowAssoc = [];
                foreach ($colNames as $idx => $cName) {
                    $v = array_key_exists($idx, $rr['vals']) ? $rr['vals'][$idx] : ($cols[$cName]['default'] ?? '');
                    if ($cName === $pk && ($v === null || $v === '')) {
                        $v = $rr['rowid'];
                    }
                    $rowAssoc[$cName] = $v;
                }
                if ($pk !== '' && isset($rowAssoc[$pk]) && is_numeric($rowAssoc[$pk])) {
                    $iv = (int)$rowAssoc[$pk];
                    if ($iv > $maxId) {
                        $maxId = $iv;
                    }
                }
                $rows[] = $rowAssoc;
            }
            $tables[strtolower($name)] = [
                'name' => $name,
                'columns' => $cols,
                'pk' => $pk,
                'auto_inc' => $maxId,
                'rows' => $rows,
            ];
        }

        return ['tables' => $tables];
    }

    private static function readTableBtree(string &$data, int $pageNo, int $pageSize, int $usableSize, int $totalPages, int $depth = 0): array
    {
        if ($pageNo < 1 || $pageNo > $totalPages || $depth > 20) {
            return [];
        }
        $pageOffset = ($pageNo - 1) * $pageSize;
        $hdrOffset = $pageOffset + ($pageNo === 1 ? 100 : 0);
        if ($hdrOffset + 8 > strlen($data)) {
            return [];
        }
        $pageType = ord($data[$hdrOffset]);
        $cellCount = unpack('n', substr($data, $hdrOffset + 3, 2))[1];

        if ($pageType === 0x05) {
            // Interior table B-tree page
            $rightMost = unpack('N', substr($data, $hdrOffset + 8, 4))[1];
            $ptrBase = $hdrOffset + 12;
            $out = [];
            for ($i = 0; $i < $cellCount; $i++) {
                $cellOff = $pageOffset + unpack('n', substr($data, $ptrBase + ($i * 2), 2))[1];
                if ($cellOff + 4 > strlen($data)) {
                    continue;
                }
                $leftChild = unpack('N', substr($data, $cellOff, 4))[1];
                foreach (self::readTableBtree($data, $leftChild, $pageSize, $usableSize, $totalPages, $depth + 1) as $r) {
                    $out[] = $r;
                }
            }
            foreach (self::readTableBtree($data, $rightMost, $pageSize, $usableSize, $totalPages, $depth + 1) as $r) {
                $out[] = $r;
            }
            return $out;
        }

        if ($pageType !== 0x0d) {
            return [];
        }

        // Leaf table B-tree page
        $ptrBase = $hdrOffset + 8;
        $maxLocal = $usableSize - 35;
        $minLocal = intdiv(($usableSize - 12) * 32, 255) - 23;
        $out = [];

        for ($i = 0; $i < $cellCount; $i++) {
            $cellOff = $pageOffset + unpack('n', substr($data, $ptrBase + ($i * 2), 2))[1];
            if ($cellOff >= strlen($data)) {
                continue;
            }
            $pos = $cellOff;
            $payloadSize = self::readVarint($data, $pos);
            $rowid = self::readVarint($data, $pos);

            if ($payloadSize <= $maxLocal) {
                $payload = substr($data, $pos, $payloadSize);
            } else {
                $k = $minLocal + (($payloadSize - $minLocal) % ($usableSize - 4));
                $localSize = ($k <= $maxLocal) ? $k : $minLocal;
                $payload = substr($data, $pos, $localSize);
                $ovPage = unpack('N', substr($data, $pos + $localSize, 4))[1];
                $remaining = $payloadSize - $localSize;
                $guard = 0;
                while ($remaining > 0 && $ovPage >= 1 && $ovPage <= $totalPages && $guard++ < 5000) {
                    $ovOff = ($ovPage - 1) * $pageSize;
                    $nextOv = unpack('N', substr($data, $ovOff, 4))[1];
                    $chunk = min($remaining, $usableSize - 4);
                    $payload .= substr($data, $ovOff + 4, $chunk);
                    $remaining -= $chunk;
                    $ovPage = $nextOv;
                }
            }

            $out[] = [
                'rowid' => $rowid,
                'vals' => self::decodeRecord($payload),
            ];
        }
        return $out;
    }

    private static function readVarint(string &$buf, int &$pos): int
    {
        $val = 0;
        $len = strlen($buf);
        for ($i = 0; $i < 8 && $pos < $len; $i++) {
            $b = ord($buf[$pos++]);
            $val = ($val << 7) | ($b & 0x7f);
            if (($b & 0x80) === 0) {
                return $val;
            }
        }
        if ($pos < $len) {
            $b = ord($buf[$pos++]);
            $val = ($val << 8) | $b;
        }
        return $val;
    }

    private static function decodeRecord(string $payload): array
    {
        $len = strlen($payload);
        if ($len === 0) {
            return [];
        }
        $pos = 0;
        $hdrSize = self::readVarint($payload, $pos);
        $types = [];
        while ($pos < $hdrSize && $pos < $len) {
            $types[] = self::readVarint($payload, $pos);
        }
        $dataPos = $hdrSize;
        $vals = [];
        foreach ($types as $st) {
            if ($st === 0) {
                $vals[] = null;
            } elseif ($st === 1) {
                $v = ord($payload[$dataPos] ?? "\0");
                $vals[] = $v >= 128 ? $v - 256 : $v;
                $dataPos += 1;
            } elseif ($st === 2) {
                $v = unpack('n', substr($payload, $dataPos, 2))[1];
                $vals[] = $v >= 32768 ? $v - 65536 : $v;
                $dataPos += 2;
            } elseif ($st === 3) {
                $b = substr($payload, $dataPos, 3);
                $v = (ord($b[0]) << 16) | (ord($b[1]) << 8) | ord($b[2]);
                $vals[] = $v >= 8388608 ? $v - 16777216 : $v;
                $dataPos += 3;
            } elseif ($st === 4) {
                $v = unpack('N', substr($payload, $dataPos, 4))[1];
                $vals[] = $v >= 2147483648 ? $v - 4294967296 : $v;
                $dataPos += 4;
            } elseif ($st === 5) {
                $b = substr($payload, $dataPos, 6);
                $hi = (ord($b[0]) << 8) | ord($b[1]);
                if ($hi >= 32768) {
                    $hi -= 65536;
                }
                $lo = unpack('N', substr($b, 2, 4))[1];
                $vals[] = ($hi * 4294967296) + $lo;
                $dataPos += 6;
            } elseif ($st === 6) {
                $vals[] = unpack('J', substr($payload, $dataPos, 8))[1];
                $dataPos += 8;
            } elseif ($st === 7) {
                $vals[] = unpack('E', substr($payload, $dataPos, 8))[1];
                $dataPos += 8;
            } elseif ($st === 8) {
                $vals[] = 0;
            } elseif ($st === 9) {
                $vals[] = 1;
            } elseif ($st >= 12) {
                $sz = ($st % 2 === 0) ? intdiv($st - 12, 2) : intdiv($st - 13, 2);
                $vals[] = substr($payload, $dataPos, $sz);
                $dataPos += $sz;
            } else {
                $vals[] = null;
            }
        }
        return $vals;
    }
}

class PurePhpSqlEngine
{
    private string $storePath;
    private string $sqlitePath;
    private array $db = ['tables' => []];
    private bool $dirty = false;
    private bool $inTx = false;
    private ?array $txBackup = null;
    private int $lastInsertId = 0;

    public function __construct(string $sqlitePath)
    {
        $this->sqlitePath = $sqlitePath;
        $this->storePath = $sqlitePath . '.phpdb.json';
        $this->load();
    }

    public function __destruct()
    {
        $this->flush();
    }

    private function load(): void
    {
        if (is_file($this->storePath) && is_readable($this->storePath)) {
            $raw = @file_get_contents($this->storePath);
            if (is_string($raw) && $raw !== '') {
                $decoded = @json_decode($raw, true);
                if (is_array($decoded) && isset($decoded['tables']) && is_array($decoded['tables'])) {
                    $this->db = $decoded;
                    return;
                }
            }
        }

        // First run without phpdb: automatically import existing binary .sqlite file if present!
        if (is_file($this->sqlitePath) && @filesize($this->sqlitePath) >= 100) {
            $imported = SqliteBinaryReader::readFile($this->sqlitePath);
            if ($imported !== null && !empty($imported['tables'])) {
                $this->db = $imported;
                $this->dirty = true;
                $this->flush();
                return;
            }
        }

        $this->db = ['tables' => []];
        $this->dirty = true;
        $this->flush();
    }

    public function flush(): void
    {
        if (!$this->dirty || $this->inTx) {
            return;
        }
        $dir = dirname($this->storePath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        $flags = JSON_UNESCAPED_UNICODE | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0);
        $json = @json_encode($this->db, $flags);
        if ($json === false) {
            return;
        }
        $tmp = $this->storePath . '.tmp.' . getmypid();
        if (@file_put_contents($tmp, $json, LOCK_EX) !== false) {
            @rename($tmp, $this->storePath);
            $this->dirty = false;
        } else {
            @file_put_contents($this->storePath, $json, LOCK_EX);
            $this->dirty = false;
        }
    }

    public function beginTransaction(): bool
    {
        if ($this->inTx) {
            return false;
        }
        $this->txBackup = $this->db;
        $this->inTx = true;
        return true;
    }

    public function commit(): bool
    {
        if (!$this->inTx) {
            return false;
        }
        $this->inTx = false;
        $this->txBackup = null;
        $this->flush();
        return true;
    }

    public function rollBack(): bool
    {
        if (!$this->inTx) {
            return false;
        }
        if ($this->txBackup !== null) {
            $this->db = $this->txBackup;
        }
        $this->txBackup = null;
        $this->inTx = false;
        $this->dirty = false;
        return true;
    }

    public function inTransaction(): bool
    {
        return $this->inTx;
    }

    public function lastInsertId(): string
    {
        return (string)$this->lastInsertId;
    }

    public static function parseCreateTableColumns(string $sql): array
    {
        $cols = [];
        $pk = '';
        $start = strpos($sql, '(');
        $end = strrpos($sql, ')');
        if ($start === false || $end === false || $end <= $start) {
            return ['columns' => $cols, 'pk' => $pk];
        }
        $body = substr($sql, $start + 1, $end - $start - 1);
        $parts = self::splitTopLevel($body, ',');
        foreach ($parts as $p) {
            $p = trim($p);
            if ($p === '') {
                continue;
            }
            if (preg_match('/^(PRIMARY\s+KEY|UNIQUE|FOREIGN\s+KEY|CONSTRAINT|CHECK)\b/i', $p)) {
                continue;
            }
            if (!preg_match('/^[`"\[]?([a-zA-Z_][a-zA-Z0-9_]*)[`"\]]?\s*(.*)$/s', $p, $m)) {
                continue;
            }
            $cName = $m[1];
            $rest = $m[2];
            $isPk = (bool)preg_match('/\bPRIMARY\s+KEY\b/i', $rest);
            if ($isPk) {
                $pk = $cName;
            }
            $def = null;
            if (preg_match('/\bDEFAULT\s+(\'(?:[^\']|\'\')*\'|"(?:[^"]|"")*"|-?\d+(?:\.\d+)?|NULL)/i', $rest, $dm)) {
                $rawDef = $dm[1];
                if (strcasecmp($rawDef, 'NULL') === 0) {
                    $def = null;
                } elseif ($rawDef[0] === "'" || $rawDef[0] === '"') {
                    $def = str_replace([$rawDef[0] . $rawDef[0]], [$rawDef[0]], substr($rawDef, 1, -1));
                } elseif (strpos($rawDef, '.') !== false) {
                    $def = (float)$rawDef;
                } else {
                    $def = (int)$rawDef;
                }
            }
            $cols[$cName] = [
                'type' => preg_match('/\b(INT|INTEGER)\b/i', $rest) ? 'INTEGER' : (preg_match('/\b(REAL|FLOAT|DOUBLE)\b/i', $rest) ? 'REAL' : 'TEXT'),
                'default' => $def,
                'pk' => $isPk,
            ];
        }
        return ['columns' => $cols, 'pk' => $pk];
    }

    /**
     * Execute any SQL statement and return ['rows' => [...], 'affected' => int].
     */
    public function run(string $sql, array $params = []): array
    {
        $sql = trim($sql);
        $sql = rtrim($sql, "; \t\n\r");
        if ($sql === '') {
            return ['rows' => [], 'affected' => 0];
        }

        // PRAGMA
        if (preg_match('/^PRAGMA\s+table_info\s*\(\s*[`"\']?([a-zA-Z0-9_]+)[`"\']?\s*\)/i', $sql, $m)) {
            $tKey = strtolower($m[1]);
            $rows = [];
            if (isset($this->db['tables'][$tKey])) {
                $cid = 0;
                foreach ($this->db['tables'][$tKey]['columns'] as $cName => $cDef) {
                    $rows[] = [
                        'cid' => $cid++,
                        'name' => $cName,
                        'type' => $cDef['type'] ?? 'TEXT',
                        'notnull' => 0,
                        'dflt_value' => $cDef['default'] ?? null,
                        'pk' => !empty($cDef['pk']) ? 1 : 0,
                    ];
                }
            }
            return ['rows' => $rows, 'affected' => 0];
        }
        if (preg_match('/^PRAGMA\b/i', $sql)) {
            return ['rows' => [], 'affected' => 0];
        }

        // Transactions via SQL
        if (preg_match('/^BEGIN\b/i', $sql)) {
            $this->beginTransaction();
            return ['rows' => [], 'affected' => 0];
        }
        if (preg_match('/^COMMIT\b/i', $sql)) {
            $this->commit();
            return ['rows' => [], 'affected' => 0];
        }
        if (preg_match('/^ROLLBACK\b/i', $sql)) {
            $this->rollBack();
            return ['rows' => [], 'affected' => 0];
        }

        // CREATE INDEX
        if (preg_match('/^CREATE\s+(?:UNIQUE\s+)?INDEX\b/i', $sql)) {
            return ['rows' => [], 'affected' => 0];
        }

        // CREATE TABLE
        if (preg_match('/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?[`"\[]?([a-zA-Z_][a-zA-Z0-9_]*)[`"\]]?/i', $sql, $m)) {
            $tName = $m[1];
            $tKey = strtolower($tName);
            if (!isset($this->db['tables'][$tKey])) {
                $schema = self::parseCreateTableColumns($sql);
                $this->db['tables'][$tKey] = [
                    'name' => $tName,
                    'columns' => $schema['columns'],
                    'pk' => $schema['pk'],
                    'auto_inc' => 0,
                    'rows' => [],
                ];
                $this->dirty = true;
                $this->flush();
            }
            return ['rows' => [], 'affected' => 0];
        }

        // DROP TABLE
        if (preg_match('/^DROP\s+TABLE\s+(?:IF\s+EXISTS\s+)?[`"\[]?([a-zA-Z_][a-zA-Z0-9_]*)[`"\]]?/i', $sql, $m)) {
            $tKey = strtolower($m[1]);
            if (isset($this->db['tables'][$tKey])) {
                unset($this->db['tables'][$tKey]);
                $this->dirty = true;
                $this->flush();
            }
            return ['rows' => [], 'affected' => 0];
        }

        // ALTER TABLE ... ADD COLUMN
        if (preg_match('/^ALTER\s+TABLE\s+[`"\[]?([a-zA-Z_][a-zA-Z0-9_]*)[`"\]]?\s+ADD\s+(?:COLUMN\s+)?([a-zA-Z_][a-zA-Z0-9_]*)\s*(.*)$/is', $sql, $m)) {
            $tKey = strtolower($m[1]);
            $cName = $m[2];
            $rest = $m[3];
            if (isset($this->db['tables'][$tKey]) && !isset($this->db['tables'][$tKey]['columns'][$cName])) {
                $parsed = self::parseCreateTableColumns("CREATE TABLE t ({$cName} {$rest})");
                $cDef = $parsed['columns'][$cName] ?? ['type' => 'TEXT', 'default' => '', 'pk' => false];
                $this->db['tables'][$tKey]['columns'][$cName] = $cDef;
                foreach ($this->db['tables'][$tKey]['rows'] as &$r) {
                    if (!array_key_exists($cName, $r)) {
                        $r[$cName] = $cDef['default'];
                    }
                }
                unset($r);
                $this->dirty = true;
                $this->flush();
            }
            return ['rows' => [], 'affected' => 0];
        }

        // SELECT sqlite_version()
        if (preg_match('/^SELECT\s+sqlite_version\s*\(\s*\)/i', $sql)) {
            return ['rows' => [['sqlite_version()' => '3.46.0-php']], 'affected' => 0];
        }

        $pCtx = ['params' => $params, 'idx' => 0];

        if (preg_match('/^INSERT\b/i', $sql)) {
            return $this->execInsert($sql, $pCtx);
        }
        if (preg_match('/^UPDATE\b/i', $sql)) {
            return $this->execUpdate($sql, $pCtx);
        }
        if (preg_match('/^DELETE\b/i', $sql)) {
            return $this->execDelete($sql, $pCtx);
        }
        if (preg_match('/^SELECT\b/i', $sql)) {
            return $this->execSelect($sql, $pCtx);
        }

        return ['rows' => [], 'affected' => 0];
    }

    private function execInsert(string $sql, array &$pCtx): array
    {
        if (!preg_match('/^INSERT\s+(?:OR\s+(IGNORE|REPLACE)\s+)?INTO\s+[`"\[]?([a-zA-Z_][a-zA-Z0-9_]*)[`"\]]?\s*(?:\(([^)]*)\))?\s*VALUES\s*(.+)$/is', $sql, $m)) {
            throw new RuntimeException('PurePhpSQL INSERT ayrıştırma hatası: ' . $sql);
        }
        $tKey = strtolower($m[2]);
        if (!isset($this->db['tables'][$tKey])) {
            throw new RuntimeException('Tablo bulunamadı: ' . $m[2]);
        }
        $tbl = &$this->db['tables'][$tKey];
        $colNames = trim($m[3]) !== ''
            ? array_map(static fn($c) => trim($c, " \t\n\r`\"[]"), self::splitTopLevel($m[3], ','))
            : array_keys($tbl['columns']);

        $valGroups = self::splitValueGroups($m[4]);
        $inserted = 0;
        foreach ($valGroups as $vg) {
            $exprs = self::splitTopLevel($vg, ',');
            $row = [];
            foreach ($tbl['columns'] as $c => $def) {
                $row[$c] = $def['default'] ?? null;
            }
            foreach ($colNames as $i => $cName) {
                $val = isset($exprs[$i]) ? $this->evalExpr(trim($exprs[$i]), [], $pCtx) : null;
                $row[$cName] = $val;
            }
            $pk = $tbl['pk'];
            if ($pk !== '') {
                if (!isset($row[$pk]) || $row[$pk] === null || $row[$pk] === '') {
                    $tbl['auto_inc'] = (int)($tbl['auto_inc'] ?? 0) + 1;
                    $row[$pk] = $tbl['auto_inc'];
                } elseif (is_numeric($row[$pk]) && (int)$row[$pk] > (int)($tbl['auto_inc'] ?? 0)) {
                    $tbl['auto_inc'] = (int)$row[$pk];
                }
                $this->lastInsertId = (int)$row[$pk];
            }
            $tbl['rows'][] = $row;
            $inserted++;
        }
        $this->dirty = true;
        $this->flush();
        return ['rows' => [], 'affected' => $inserted];
    }

    private function execUpdate(string $sql, array &$pCtx): array
    {
        if (!preg_match('/^UPDATE\s+[`"\[]?([a-zA-Z_][a-zA-Z0-9_]*)[`"\]]?(?:\s+(?:AS\s+)?([a-zA-Z_][a-zA-Z0-9_]*))?\s+SET\s+(.+)$/is', $sql, $m)) {
            throw new RuntimeException('PurePhpSQL UPDATE ayrıştırma hatası');
        }
        $tKey = strtolower($m[1]);
        $alias = strtolower($m[2] ?? '');
        if (!isset($this->db['tables'][$tKey])) {
            return ['rows' => [], 'affected' => 0];
        }
        [$setPart, $wherePart] = self::splitClause($m[3], 'WHERE');
        $assignments = [];
        foreach (self::splitTopLevel($setPart, ',') as $asgn) {
            $eqPos = self::findTopLevelChar($asgn, '=');
            if ($eqPos === false) {
                continue;
            }
            $col = trim(substr($asgn, 0, $eqPos), " \t\n\r`\"[]");
            $expr = trim(substr($asgn, $eqPos + 1));
            $assignments[] = [$col, $expr];
        }

        // Pre-bind placeholders in SET and WHERE in SQL left-to-right order per row
        $baseParamIdx = $pCtx['idx'];
        $affected = 0;
        foreach ($this->db['tables'][$tKey]['rows'] as &$row) {
            // Count placeholders in SET so WHERE gets the right param positions
            $setPlaceholders = self::countPlaceholders($setPart);
            $whereCtx = ['params' => $pCtx['params'], 'idx' => $baseParamIdx + $setPlaceholders];
            $env = $this->makeRowEnv($row, $tKey, $alias);
            if ($wherePart !== '' && !$this->evalCond($wherePart, $env, $whereCtx)) {
                continue;
            }
            $setCtx = ['params' => $pCtx['params'], 'idx' => $baseParamIdx];
            $newVals = [];
            foreach ($assignments as [$col, $expr]) {
                $newVals[$col] = $this->evalExpr($expr, $env, $setCtx);
            }
            foreach ($newVals as $col => $val) {
                $row[$col] = $val;
            }
            $affected++;
        }
        unset($row);

        if ($affected > 0) {
            $this->dirty = true;
            $this->flush();
        }
        return ['rows' => [], 'affected' => $affected];
    }

    private function execDelete(string $sql, array &$pCtx): array
    {
        if (!preg_match('/^DELETE\s+FROM\s+[`"\[]?([a-zA-Z_][a-zA-Z0-9_]*)[`"\]]?(?:\s+(?:AS\s+)?([a-zA-Z_][a-zA-Z0-9_]*))?(?:\s+WHERE\s+(.+))?$/is', $sql, $m)) {
            throw new RuntimeException('PurePhpSQL DELETE ayrıştırma hatası');
        }
        $tKey = strtolower($m[1]);
        $alias = strtolower($m[2] ?? '');
        $wherePart = trim((string)($m[3] ?? ''));
        if (!isset($this->db['tables'][$tKey])) {
            return ['rows' => [], 'affected' => 0];
        }
        $baseIdx = $pCtx['idx'];
        $kept = [];
        $deleted = 0;
        foreach ($this->db['tables'][$tKey]['rows'] as $row) {
            $wCtx = ['params' => $pCtx['params'], 'idx' => $baseIdx];
            $env = $this->makeRowEnv($row, $tKey, $alias);
            if ($wherePart === '' || $this->evalCond($wherePart, $env, $wCtx)) {
                $deleted++;
            } else {
                $kept[] = $row;
            }
        }
        if ($deleted > 0) {
            $this->db['tables'][$tKey]['rows'] = $kept;
            $this->dirty = true;
            $this->flush();
        }
        return ['rows' => [], 'affected' => $deleted];
    }

    private function execSelect(string $sql, array &$pCtx): array
    {
        $rest = trim(substr($sql, 6));
        $distinct = false;
        if (preg_match('/^DISTINCT\s+/i', $rest, $dm)) {
            $distinct = true;
            $rest = trim(substr($rest, strlen($dm[0])));
        }

        [$selectPart, $afterFrom] = self::splitClause($rest, 'FROM');
        if ($afterFrom === '') {
            // Simple SELECT without FROM (e.g. SELECT 1)
            $outRow = $this->projectRow($selectPart, [[]], $pCtx, true);
            return ['rows' => [$outRow], 'affected' => 0];
        }

        [$fromJoinPart, $tail] = self::splitFirstOf($afterFrom, ['WHERE', 'GROUP BY', 'ORDER BY', 'LIMIT']);
        $wherePart = '';
        $groupByPart = '';
        $orderByPart = '';
        $limitPart = '';

        while ($tail !== '') {
            if (preg_match('/^WHERE\b/i', $tail)) {
                [$wherePart, $tail] = self::splitFirstOf(trim(substr($tail, 5)), ['GROUP BY', 'ORDER BY', 'LIMIT']);
            } elseif (preg_match('/^GROUP\s+BY\b/i', $tail, $gm)) {
                [$groupByPart, $tail] = self::splitFirstOf(trim(substr($tail, strlen($gm[0]))), ['HAVING', 'ORDER BY', 'LIMIT']);
            } elseif (preg_match('/^HAVING\b/i', $tail)) {
                [, $tail] = self::splitFirstOf(trim(substr($tail, 6)), ['ORDER BY', 'LIMIT']);
            } elseif (preg_match('/^ORDER\s+BY\b/i', $tail, $om)) {
                [$orderByPart, $tail] = self::splitFirstOf(trim(substr($tail, strlen($om[0]))), ['LIMIT']);
            } elseif (preg_match('/^LIMIT\b/i', $tail)) {
                $limitPart = trim(substr($tail, 5));
                $tail = '';
            } else {
                break;
            }
        }

        // Parse base table and JOIN clauses
        $joinSpecs = self::parseFromAndJoins($fromJoinPart);
        if (empty($joinSpecs)) {
            return ['rows' => [], 'affected' => 0];
        }

        $base = array_shift($joinSpecs);
        $baseKey = strtolower($base['table']);
        $baseAlias = strtolower($base['alias'] ?: $base['table']);
        $baseRows = $this->db['tables'][$baseKey]['rows'] ?? [];

        $combined = [];
        foreach ($baseRows as $r) {
            $combined[] = $this->makeRowEnv($r, $baseKey, $baseAlias);
        }

        // Count placeholders in SELECT list before joins/where (usually 0)
        $paramCursor = $pCtx['idx'] + self::countPlaceholders($selectPart);

        foreach ($joinSpecs as $js) {
            $jKey = strtolower($js['table']);
            $jAlias = strtolower($js['alias'] ?: $js['table']);
            $jRows = $this->db['tables'][$jKey]['rows'] ?? [];
            $jCols = isset($this->db['tables'][$jKey]) ? array_keys($this->db['tables'][$jKey]['columns']) : [];
            $onPlaceholders = self::countPlaceholders($js['on']);
            $nextCombined = [];

            foreach ($combined as $leftEnv) {
                $matched = false;
                foreach ($jRows as $jr) {
                    $merged = $this->mergeRowEnv($leftEnv, $jr, $jKey, $jAlias);
                    $onCtx = ['params' => $pCtx['params'], 'idx' => $paramCursor];
                    if ($js['on'] === '' || $this->evalCond($js['on'], $merged, $onCtx)) {
                        $nextCombined[] = $merged;
                        $matched = true;
                    }
                }
                if (!$matched && $js['type'] === 'LEFT') {
                    $nullRow = [];
                    foreach ($jCols as $cn) {
                        $nullRow[$cn] = null;
                    }
                    $nextCombined[] = $this->mergeRowEnv($leftEnv, $nullRow, $jKey, $jAlias);
                }
            }
            $combined = $nextCombined;
            $paramCursor += $onPlaceholders;
        }

        // Filter WHERE
        if ($wherePart !== '') {
            $filtered = [];
            foreach ($combined as $env) {
                $wCtx = ['params' => $pCtx['params'], 'idx' => $paramCursor];
                if ($this->evalCond($wherePart, $env, $wCtx)) {
                    $filtered[] = $env;
                }
            }
            $combined = $filtered;
            $paramCursor += self::countPlaceholders($wherePart);
        }

        // Check aggregate vs normal projection
        $hasAgg = (bool)preg_match('/\b(COUNT|SUM|MAX|MIN|AVG)\s*\(/i', $selectPart);
        $resultRows = [];

        if ($groupByPart !== '' || $hasAgg) {
            $groups = [];
            if ($groupByPart !== '') {
                $gExprs = self::splitTopLevel($groupByPart, ',');
                foreach ($combined as $env) {
                    $gVals = [];
                    foreach ($gExprs as $ge) {
                        $dummyCtx = ['params' => $pCtx['params'], 'idx' => $paramCursor];
                        $gVals[] = (string)$this->evalExpr(trim($ge), $env, $dummyCtx);
                    }
                    $gk = implode("\x1f", $gVals);
                    $groups[$gk][] = $env;
                }
            } else {
                // Single aggregate group across all rows (even if 0 rows -> COUNT(*) = 0)
                $groups['__all__'] = $combined;
            }
            foreach ($groups as $gRows) {
                $selCtx = ['params' => $pCtx['params'], 'idx' => $pCtx['idx']];
                $resultRows[] = $this->projectRow($selectPart, $gRows, $selCtx, true);
            }
        } else {
            foreach ($combined as $env) {
                $selCtx = ['params' => $pCtx['params'], 'idx' => $pCtx['idx']];
                $resultRows[] = $this->projectRow($selectPart, [$env], $selCtx, false);
            }
        }

        if ($distinct) {
            $seen = [];
            $uniq = [];
            foreach ($resultRows as $rr) {
                $sig = json_encode($rr);
                if (!isset($seen[$sig])) {
                    $seen[$sig] = true;
                    $uniq[] = $rr;
                }
            }
            $resultRows = $uniq;
        }

        // ORDER BY
        if ($orderByPart !== '' && count($resultRows) > 1) {
            $orderTerms = [];
            foreach (self::splitTopLevel($orderByPart, ',') as $ot) {
                $ot = trim($ot);
                $dir = 'ASC';
                if (preg_match('/\s+(ASC|DESC)$/i', $ot, $dm)) {
                    $dir = strtoupper($dm[1]);
                    $ot = trim(substr($ot, 0, -strlen($dm[0])));
                }
                $orderTerms[] = [$ot, $dir];
            }
            // Pair rows with raw env if non-aggregated so ORDER BY on non-projected columns works!
            $indexed = [];
            foreach ($resultRows as $i => $rr) {
                $envForOrder = (!$hasAgg && $groupByPart === '' && isset($combined[$i]))
                    ? array_merge($combined[$i], $this->makeFlatAliases($rr))
                    : $this->makeFlatAliases($rr);
                $indexed[] = ['row' => $rr, 'env' => $envForOrder];
            }
            usort($indexed, function ($a, $b) use ($orderTerms, $pCtx, $paramCursor) {
                foreach ($orderTerms as [$expr, $dir]) {
                    $c1 = ['params' => $pCtx['params'], 'idx' => $paramCursor];
                    $c2 = ['params' => $pCtx['params'], 'idx' => $paramCursor];
                    $va = $this->evalExpr($expr, $a['env'], $c1);
                    $vb = $this->evalExpr($expr, $b['env'], $c2);
                    $cmp = self::compareValues($va, $vb);
                    if ($cmp !== 0) {
                        return $dir === 'DESC' ? -$cmp : $cmp;
                    }
                }
                return 0;
            });
            $resultRows = array_map(static fn($x) => $x['row'], $indexed);
        }

        // LIMIT / OFFSET
        if ($limitPart !== '') {
            $limCtx = ['params' => $pCtx['params'], 'idx' => $paramCursor];
            $limit = null;
            $offset = 0;
            if (preg_match('/^(.+?)\s+OFFSET\s+(.+)$/i', $limitPart, $lm)) {
                $limit = (int)$this->evalExpr(trim($lm[1]), [], $limCtx);
                $offset = (int)$this->evalExpr(trim($lm[2]), [], $limCtx);
            } elseif (strpos($limitPart, ',') !== false) {
                $lp = self::splitTopLevel($limitPart, ',');
                $offset = (int)$this->evalExpr(trim($lp[0]), [], $limCtx);
                $limit = (int)$this->evalExpr(trim($lp[1]), [], $limCtx);
            } else {
                $limit = (int)$this->evalExpr($limitPart, [], $limCtx);
            }
            $resultRows = array_slice($resultRows, max(0, $offset), $limit !== null ? max(0, $limit) : null);
        }

        return ['rows' => $resultRows, 'affected' => 0];
    }

    private function projectRow(string $selectPart, array $groupEnvs, array &$pCtx, bool $isAgg): array
    {
        $items = self::splitTopLevel($selectPart, ',');
        $out = [];
        $firstEnv = $groupEnvs[0] ?? ['__flat__' => [], '__tables__' => []];

        foreach ($items as $item) {
            $item = trim($item);
            if ($item === '*') {
                foreach ($firstEnv['__flat__'] ?? [] as $k => $v) {
                    $out[$k] = $v;
                }
                continue;
            }
            if (preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*)\.\*$/', $item, $sm)) {
                $tAlias = strtolower($sm[1]);
                foreach ($firstEnv['__tables__'][$tAlias] ?? [] as $k => $v) {
                    $out[$k] = $v;
                }
                continue;
            }

            $alias = '';
            $expr = $item;
            if (preg_match('/^(.+?)\s+AS\s+[`"\']?([a-zA-Z_][a-zA-Z0-9_]*)[`"\']?$/is', $item, $am)) {
                $expr = trim($am[1]);
                $alias = $am[2];
            } elseif (preg_match('/^([a-zA-Z_][a-zA-Z0-9_.]*)\s+([a-zA-Z_][a-zA-Z0-9_]*)$/i', $item, $am)
                && !in_array(strtoupper($am[2]), ['ASC', 'DESC', 'FROM', 'WHERE'], true)
            ) {
                $expr = trim($am[1]);
                $alias = $am[2];
            } else {
                if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*\.([a-zA-Z_][a-zA-Z0-9_]*)$/', $expr, $cm)) {
                    $alias = $cm[1];
                } else {
                    $alias = trim($expr, "`\"[]");
                }
            }

            $out[$alias] = $isAgg
                ? $this->evalAggExpr($expr, $groupEnvs, $pCtx)
                : $this->evalExpr($expr, $firstEnv, $pCtx);
        }
        return $out;
    }

    private function evalAggExpr(string $expr, array $groupEnvs, array &$pCtx)
    {
        $expr = trim($expr);
        // COALESCE(SUM(...), 0) or COALESCE(MAX(...), -1)
        if (preg_match('/^COALESCE\s*\((.+)\)$/is', $expr, $m)) {
            foreach (self::splitTopLevel($m[1], ',') as $arg) {
                $v = $this->evalAggExpr(trim($arg), $groupEnvs, $pCtx);
                if ($v !== null && $v !== '') {
                    return $v;
                }
            }
            return null;
        }
        if (preg_match('/^COUNT\s*\(\s*\*\s*\)$/i', $expr)) {
            return count($groupEnvs);
        }
        if (preg_match('/^COUNT\s*\(\s*(DISTINCT\s+)?(.+)\s*\)$/is', $expr, $m)) {
            $dist = trim((string)$m[1]) !== '';
            $inner = trim($m[2]);
            $vals = [];
            foreach ($groupEnvs as $env) {
                $v = $this->evalExpr($inner, $env, $pCtx);
                if ($v !== null) {
                    $vals[] = $v;
                }
            }
            return $dist ? count(array_unique(array_map('strval', $vals))) : count($vals);
        }
        if (preg_match('/^(SUM|MAX|MIN|AVG)\s*\((.+)\)$/is', $expr, $m)) {
            $fn = strtoupper($m[1]);
            $inner = trim($m[2]);
            $vals = [];
            foreach ($groupEnvs as $env) {
                $v = $this->evalExpr($inner, $env, $pCtx);
                if ($v !== null && $v !== '') {
                    $vals[] = is_numeric($v) ? ($v + 0) : $v;
                }
            }
            if (empty($vals)) {
                return null;
            }
            if ($fn === 'SUM') {
                return array_sum($vals);
            }
            if ($fn === 'MAX') {
                return max($vals);
            }
            if ($fn === 'MIN') {
                return min($vals);
            }
            return array_sum($vals) / count($vals);
        }
        $first = $groupEnvs[0] ?? ['__flat__' => [], '__tables__' => []];
        return $this->evalExpr($expr, $first, $pCtx);
    }

    private function evalCond(string $expr, array $env, array &$pCtx): bool
    {
        $expr = trim($expr);
        $expr = self::stripOuterParens($expr);
        if ($expr === '') {
            return true;
        }

        // Split OR (lowest precedence)
        $orParts = self::splitTopLevelKeyword($expr, 'OR');
        if (count($orParts) > 1) {
            foreach ($orParts as $part) {
                if ($this->evalCond($part, $env, $pCtx)) {
                    // Advance any remaining params in unvisited branches? Not needed since caller resets per row
                    return true;
                }
            }
            return false;
        }

        // Split AND
        $andParts = self::splitTopLevelKeyword($expr, 'AND');
        if (count($andParts) > 1) {
            foreach ($andParts as $part) {
                if (!$this->evalCond($part, $env, $pCtx)) {
                    return false;
                }
            }
            return true;
        }

        // NOT
        if (preg_match('/^NOT\s+(.+)$/is', $expr, $nm)) {
            return !$this->evalCond($nm[1], $env, $pCtx);
        }

        // IS NOT NULL / IS NULL
        if (preg_match('/^(.+?)\s+IS\s+NOT\s+NULL$/is', $expr, $m)) {
            return $this->evalExpr(trim($m[1]), $env, $pCtx) !== null;
        }
        if (preg_match('/^(.+?)\s+IS\s+NULL$/is', $expr, $m)) {
            return $this->evalExpr(trim($m[1]), $env, $pCtx) === null;
        }

        // [NOT] IN (...)
        if (preg_match('/^(.+?)\s+(NOT\s+)?IN\s*\((.+)\)$/is', $expr, $m)) {
            $neg = trim((string)$m[2]) !== '';
            $lv = $this->evalExpr(trim($m[1]), $env, $pCtx);
            $items = self::splitTopLevel($m[3], ',');
            $hit = false;
            foreach ($items as $it) {
                $rv = $this->evalExpr(trim($it), $env, $pCtx);
                if (self::valuesEqual($lv, $rv)) {
                    $hit = true;
                }
            }
            return $neg ? !$hit : $hit;
        }

        // [NOT] LIKE
        if (preg_match('/^(.+?)\s+(NOT\s+)?LIKE\s+(.+)$/is', $expr, $m)) {
            $neg = trim((string)$m[2]) !== '';
            $lv = (string)$this->evalExpr(trim($m[1]), $env, $pCtx);
            $pat = (string)$this->evalExpr(trim($m[3]), $env, $pCtx);
            $re = '/^' . str_replace(['%', '_'], ['.*', '.'], preg_quote($pat, '/')) . '$/is';
            $hit = (bool)preg_match($re, $lv);
            return $neg ? !$hit : $hit;
        }

        // Binary comparisons: !=, <>, <=, >=, =, <, >
        $cmp = self::splitTopLevelComparison($expr);
        if ($cmp !== null) {
            [$left, $op, $right] = $cmp;
            $lv = $this->evalExpr($left, $env, $pCtx);
            $rv = $this->evalExpr($right, $env, $pCtx);
            if ($op === '=') {
                return self::valuesEqual($lv, $rv);
            }
            if ($op === '!=' || $op === '<>') {
                return !self::valuesEqual($lv, $rv);
            }
            $c = self::compareValues($lv, $rv);
            if ($op === '<') return $c < 0;
            if ($op === '<=') return $c <= 0;
            if ($op === '>') return $c > 0;
            if ($op === '>=') return $c >= 0;
        }

        $v = $this->evalExpr($expr, $env, $pCtx);
        return (bool)$v;
    }

    private function evalExpr(string $expr, array $env, array &$pCtx)
    {
        $expr = trim($expr);
        if ($expr === '') {
            return '';
        }
        $expr = self::stripOuterParens($expr);

        // Positional placeholder ?
        if ($expr === '?') {
            $val = $pCtx['params'][$pCtx['idx']] ?? null;
            $pCtx['idx']++;
            return $val;
        }
        // Named placeholder :name
        if ($expr[0] === ':' && preg_match('/^:[a-zA-Z_][a-zA-Z0-9_]*$/', $expr)) {
            if (array_key_exists($expr, $pCtx['params'])) {
                return $pCtx['params'][$expr];
            }
            $bare = substr($expr, 1);
            return $pCtx['params'][$bare] ?? null;
        }

        // NULL / TRUE / FALSE
        if (strcasecmp($expr, 'NULL') === 0) return null;
        if (strcasecmp($expr, 'TRUE') === 0) return 1;
        if (strcasecmp($expr, 'FALSE') === 0) return 0;

        // String literal
        if ((strlen($expr) >= 2 && $expr[0] === "'" && substr($expr, -1) === "'")
            || (strlen($expr) >= 2 && $expr[0] === '"' && substr($expr, -1) === '"')
        ) {
            $q = $expr[0];
            // Make sure the closing quote isn't before the end (e.g. 'a' + 'b')
            if (self::isSingleQuotedLiteral($expr, $q)) {
                return str_replace($q . $q, $q, substr($expr, 1, -1));
            }
        }

        // Numeric literal
        if (preg_match('/^-?\d+(?:\.\d+)?$/', $expr)) {
            return strpos($expr, '.') !== false ? (float)$expr : (int)$expr;
        }

        // CASE WHEN ... THEN ... ELSE ... END
        if (preg_match('/^CASE\s+(.+)\s+END$/is', $expr, $cm)) {
            return $this->evalCaseExpr($cm[1], $env, $pCtx);
        }

        // Functions: LOWER, UPPER, COALESCE, SUBSTR, LENGTH, TRIM
        if (preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*)\s*\((.*)\)$/is', $expr, $fm)) {
            $fn = strtoupper($fm[1]);
            $args = self::splitTopLevel($fm[2], ',');
            if ($fn === 'LOWER') {
                $s = (string)$this->evalExpr($args[0] ?? '', $env, $pCtx);
                return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
            }
            if ($fn === 'UPPER') {
                $s = (string)$this->evalExpr($args[0] ?? '', $env, $pCtx);
                return function_exists('mb_strtoupper') ? mb_strtoupper($s, 'UTF-8') : strtoupper($s);
            }
            if ($fn === 'COALESCE' || $fn === 'IFNULL') {
                foreach ($args as $a) {
                    $v = $this->evalExpr($a, $env, $pCtx);
                    if ($v !== null) {
                        return $v;
                    }
                }
                return null;
            }
            if ($fn === 'SUBSTR' || $fn === 'SUBSTRING') {
                $s = (string)$this->evalExpr($args[0] ?? '', $env, $pCtx);
                $st = (int)$this->evalExpr($args[1] ?? '1', $env, $pCtx);
                $ln = isset($args[2]) ? (int)$this->evalExpr($args[2], $env, $pCtx) : null;
                $zeroStart = $st > 0 ? $st - 1 : $st;
                if (function_exists('mb_substr')) {
                    return $ln !== null ? mb_substr($s, $zeroStart, $ln, 'UTF-8') : mb_substr($s, $zeroStart, null, 'UTF-8');
                }
                return $ln !== null ? substr($s, $zeroStart, $ln) : substr($s, $zeroStart);
            }
            if ($fn === 'LENGTH') {
                $s = (string)$this->evalExpr($args[0] ?? '', $env, $pCtx);
                return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
            }
            if ($fn === 'TRIM') {
                return trim((string)$this->evalExpr($args[0] ?? '', $env, $pCtx));
            }
        }

        // Arithmetic: col + 1 / col - 1
        foreach (['+', '-'] as $op) {
            $pos = self::findTopLevelArith($expr, $op);
            if ($pos !== false && $pos > 0) {
                $l = $this->evalExpr(substr($expr, 0, $pos), $env, $pCtx);
                $r = $this->evalExpr(substr($expr, $pos + 1), $env, $pCtx);
                return $op === '+' ? (($l + 0) + ($r + 0)) : (($l + 0) - ($r + 0));
            }
        }

        // Column reference: alias.col or col
        $clean = trim($expr, "`\"[]");
        if (strpos($clean, '.') !== false) {
            [$tAlias, $col] = explode('.', $clean, 2);
            $tAlias = strtolower(trim($tAlias, "`\"[]"));
            $col = trim($col, "`\"[]");
            if (isset($env['__tables__'][$tAlias]) && array_key_exists($col, $env['__tables__'][$tAlias])) {
                return $env['__tables__'][$tAlias][$col];
            }
            return $env['__flat__'][$col] ?? null;
        }

        if (isset($env['__flat__']) && array_key_exists($clean, $env['__flat__'])) {
            return $env['__flat__'][$clean];
        }
        return null;
    }

    private function evalCaseExpr(string $body, array $env, array &$pCtx)
    {
        $elseExpr = null;
        [$whenPart, $elsePart] = self::splitClause($body, 'ELSE');
        if ($elsePart !== '') {
            $elseExpr = trim($elsePart);
        }
        $branches = self::splitTopLevelKeyword($whenPart, 'WHEN');
        foreach ($branches as $br) {
            $br = trim($br);
            if ($br === '') {
                continue;
            }
            [$cond, $thenVal] = self::splitClause($br, 'THEN');
            if ($cond !== '' && $this->evalCond($cond, $env, $pCtx)) {
                return $this->evalExpr($thenVal, $env, $pCtx);
            }
        }
        return $elseExpr !== null ? $this->evalExpr($elseExpr, $env, $pCtx) : null;
    }

    private function makeRowEnv(array $row, string $tableKey, string $alias): array
    {
        $tables = [$tableKey => $row];
        if ($alias !== '') {
            $tables[$alias] = $row;
        }
        return ['__flat__' => $row, '__tables__' => $tables];
    }

    private function mergeRowEnv(array $env, array $row, string $tableKey, string $alias): array
    {
        $env['__tables__'][$tableKey] = $row;
        if ($alias !== '') {
            $env['__tables__'][$alias] = $row;
        }
        foreach ($row as $k => $v) {
            if (!array_key_exists($k, $env['__flat__'])) {
                $env['__flat__'][$k] = $v;
            }
        }
        return $env;
    }

    private function makeFlatAliases(array $row): array
    {
        return ['__flat__' => $row, '__tables__' => []];
    }

    private static function valuesEqual($a, $b): bool
    {
        if ($a === null || $b === null) {
            return $a === null && $b === null;
        }
        if (is_numeric($a) && is_numeric($b)) {
            return ($a + 0) == ($b + 0);
        }
        return (string)$a === (string)$b;
    }

    private static function compareValues($a, $b): int
    {
        if ($a === null && $b === null) return 0;
        if ($a === null) return -1;
        if ($b === null) return 1;
        if (is_numeric($a) && is_numeric($b)) {
            $fa = $a + 0;
            $fb = $b + 0;
            return $fa < $fb ? -1 : ($fa > $fb ? 1 : 0);
        }
        return strcmp((string)$a, (string)$b);
    }

    private static function parseFromAndJoins(string $str): array
    {
        $specs = [];
        // Split at LEFT [OUTER] JOIN | INNER JOIN | JOIN
        $parts = preg_split('/\b(LEFT\s+(?:OUTER\s+)?JOIN|INNER\s+JOIN|JOIN)\b/i', $str, -1, PREG_SPLIT_DELIM_CAPTURE);
        $first = trim((string)($parts[0] ?? ''));
        if (preg_match('/^[`"\[]?([a-zA-Z_][a-zA-Z0-9_]*)[`"\]]?(?:\s+(?:AS\s+)?([a-zA-Z_][a-zA-Z0-9_]*))?/i', $first, $m)) {
            $specs[] = ['type' => 'BASE', 'table' => $m[1], 'alias' => $m[2] ?? '', 'on' => ''];
        }
        for ($i = 1; $i < count($parts); $i += 2) {
            $jType = stripos($parts[$i], 'LEFT') !== false ? 'LEFT' : 'INNER';
            $chunk = trim((string)($parts[$i + 1] ?? ''));
            [$tblPart, $onPart] = self::splitClause($chunk, 'ON');
            if (preg_match('/^[`"\[]?([a-zA-Z_][a-zA-Z0-9_]*)[`"\]]?(?:\s+(?:AS\s+)?([a-zA-Z_][a-zA-Z0-9_]*))?/i', trim($tblPart), $jm)) {
                $specs[] = ['type' => $jType, 'table' => $jm[1], 'alias' => $jm[2] ?? '', 'on' => trim($onPart)];
            }
        }
        return $specs;
    }

    private static function splitValueGroups(string $str): array
    {
        $groups = [];
        $len = strlen($str);
        $depth = 0;
        $inQ = '';
        $start = -1;
        for ($i = 0; $i < $len; $i++) {
            $c = $str[$i];
            if ($inQ !== '') {
                if ($c === $inQ) {
                    if ($i + 1 < $len && $str[$i + 1] === $inQ) {
                        $i++;
                    } else {
                        $inQ = '';
                    }
                }
                continue;
            }
            if ($c === "'" || $c === '"') {
                $inQ = $c;
            } elseif ($c === '(') {
                if ($depth === 0) {
                    $start = $i + 1;
                }
                $depth++;
            } elseif ($c === ')') {
                $depth--;
                if ($depth === 0 && $start >= 0) {
                    $groups[] = substr($str, $start, $i - $start);
                    $start = -1;
                }
            }
        }
        return $groups;
    }

    private static function splitTopLevel(string $str, string $delim): array
    {
        $out = [];
        $buf = '';
        $depth = 0;
        $inQ = '';
        $len = strlen($str);
        for ($i = 0; $i < $len; $i++) {
            $c = $str[$i];
            if ($inQ !== '') {
                $buf .= $c;
                if ($c === $inQ) {
                    if ($i + 1 < $len && $str[$i + 1] === $inQ) {
                        $buf .= $str[++$i];
                    } else {
                        $inQ = '';
                    }
                }
                continue;
            }
            if ($c === "'" || $c === '"') {
                $inQ = $c;
                $buf .= $c;
            } elseif ($c === '(') {
                $depth++;
                $buf .= $c;
            } elseif ($c === ')') {
                $depth = max(0, $depth - 1);
                $buf .= $c;
            } elseif ($depth === 0 && $c === $delim) {
                $out[] = $buf;
                $buf = '';
            } else {
                $buf .= $c;
            }
        }
        if ($buf !== '' || !empty($out)) {
            $out[] = $buf;
        }
        return $out;
    }

    private static function splitClause(string $str, string $keyword): array
    {
        $pos = self::findTopLevelKeyword($str, $keyword);
        if ($pos === false) {
            return [trim($str), ''];
        }
        return [trim(substr($str, 0, $pos)), trim(substr($str, $pos + strlen($keyword)))];
    }

    private static function splitFirstOf(string $str, array $keywords): array
    {
        $bestPos = null;
        foreach ($keywords as $kw) {
            $p = self::findTopLevelKeyword($str, $kw);
            if ($p !== false && ($bestPos === null || $p < $bestPos)) {
                $bestPos = $p;
            }
        }
        if ($bestPos === null) {
            return [trim($str), ''];
        }
        return [trim(substr($str, 0, $bestPos)), trim(substr($str, $bestPos))];
    }

    private static function findTopLevelKeyword(string $str, string $keyword)
    {
        $kwLen = strlen($keyword);
        $len = strlen($str);
        $depth = 0;
        $caseDepth = 0;
        $inQ = '';
        for ($i = 0; $i < $len; $i++) {
            $c = $str[$i];
            if ($inQ !== '') {
                if ($c === $inQ) {
                    if ($i + 1 < $len && $str[$i + 1] === $inQ) {
                        $i++;
                    } else {
                        $inQ = '';
                    }
                }
                continue;
            }
            if ($c === "'" || $c === '"') {
                $inQ = $c;
                continue;
            }
            if ($c === '(') {
                $depth++;
                continue;
            }
            if ($c === ')') {
                $depth = max(0, $depth - 1);
                continue;
            }
            if ($depth === 0 && !in_array(strtoupper($keyword), ['WHEN', 'THEN', 'ELSE'], true)) {
                if ($i + 4 <= $len && strncasecmp(substr($str, $i, 4), 'CASE', 4) === 0 && self::isWordBoundary($str, $i, 4)) {
                    $caseDepth++;
                } elseif ($caseDepth > 0 && $i + 3 <= $len && strncasecmp(substr($str, $i, 3), 'END', 3) === 0 && self::isWordBoundary($str, $i, 3)) {
                    $caseDepth--;
                }
            }
            if ($depth === 0 && $caseDepth === 0 && $i + $kwLen <= $len && strncasecmp(substr($str, $i, $kwLen), $keyword, $kwLen) === 0 && self::isWordBoundary($str, $i, $kwLen)) {
                return $i;
            }
        }
        return false;
    }

    private static function splitTopLevelKeyword(string $str, string $keyword): array
    {
        $parts = [];
        $kwLen = strlen($keyword);
        $offset = 0;
        $cur = $str;
        while (($pos = self::findTopLevelKeyword($cur, $keyword)) !== false) {
            $parts[] = trim(substr($cur, 0, $pos));
            $cur = substr($cur, $pos + $kwLen);
            $offset += $pos + $kwLen;
        }
        $parts[] = trim($cur);
        return $parts;
    }

    private static function isWordBoundary(string $s, int $pos, int $len): bool
    {
        $before = $pos > 0 ? $s[$pos - 1] : ' ';
        $after = ($pos + $len) < strlen($s) ? $s[$pos + $len] : ' ';
        return !preg_match('/[a-zA-Z0-9_]/', $before) && !preg_match('/[a-zA-Z0-9_]/', $after);
    }

    private static function findTopLevelChar(string $str, string $ch)
    {
        $depth = 0;
        $inQ = '';
        $len = strlen($str);
        for ($i = 0; $i < $len; $i++) {
            $c = $str[$i];
            if ($inQ !== '') {
                if ($c === $inQ) {
                    if ($i + 1 < $len && $str[$i + 1] === $inQ) $i++;
                    else $inQ = '';
                }
                continue;
            }
            if ($c === "'" || $c === '"') $inQ = $c;
            elseif ($c === '(') $depth++;
            elseif ($c === ')') $depth = max(0, $depth - 1);
            elseif ($depth === 0 && $c === $ch) return $i;
        }
        return false;
    }

    private static function findTopLevelArith(string $str, string $op)
    {
        $depth = 0;
        $inQ = '';
        $len = strlen($str);
        for ($i = $len - 1; $i >= 1; $i--) {
            $c = $str[$i];
            if ($inQ !== '') {
                if ($c === $inQ) $inQ = '';
                continue;
            }
            if ($c === "'" || $c === '"') $inQ = $c;
            elseif ($c === ')') $depth++;
            elseif ($c === '(') $depth = max(0, $depth - 1);
            elseif ($depth === 0 && $c === $op) {
                $prev = rtrim(substr($str, 0, $i));
                if ($prev !== '' && preg_match('/[a-zA-Z0-9_)\?]$/', $prev)) {
                    return $i;
                }
            }
        }
        return false;
    }

    private static function splitTopLevelComparison(string $str): ?array
    {
        $depth = 0;
        $inQ = '';
        $len = strlen($str);
        for ($i = 0; $i < $len; $i++) {
            $c = $str[$i];
            if ($inQ !== '') {
                if ($c === $inQ) {
                    if ($i + 1 < $len && $str[$i + 1] === $inQ) $i++;
                    else $inQ = '';
                }
                continue;
            }
            if ($c === "'" || $c === '"') $inQ = $c;
            elseif ($c === '(') $depth++;
            elseif ($c === ')') $depth = max(0, $depth - 1);
            elseif ($depth === 0) {
                $two = substr($str, $i, 2);
                if (in_array($two, ['!=', '<>', '<=', '>='], true)) {
                    return [trim(substr($str, 0, $i)), $two, trim(substr($str, $i + 2))];
                }
                if ($c === '=' || $c === '<' || $c === '>') {
                    return [trim(substr($str, 0, $i)), $c, trim(substr($str, $i + 1))];
                }
            }
        }
        return null;
    }

    private static function stripOuterParens(string $s): string
    {
        $s = trim($s);
        while (strlen($s) >= 2 && $s[0] === '(' && substr($s, -1) === ')') {
            $depth = 0;
            $inQ = '';
            $matches = true;
            $len = strlen($s);
            for ($i = 0; $i < $len; $i++) {
                $c = $s[$i];
                if ($inQ !== '') {
                    if ($c === $inQ) {
                        if ($i + 1 < $len && $s[$i + 1] === $inQ) $i++;
                        else $inQ = '';
                    }
                    continue;
                }
                if ($c === "'" || $c === '"') $inQ = $c;
                elseif ($c === '(') $depth++;
                elseif ($c === ')') {
                    $depth--;
                    if ($depth === 0 && $i < $len - 1) {
                        $matches = false;
                        break;
                    }
                }
            }
            if (!$matches) break;
            $s = trim(substr($s, 1, -1));
        }
        return $s;
    }

    private static function isSingleQuotedLiteral(string $s, string $q): bool
    {
        $len = strlen($s);
        for ($i = 1; $i < $len - 1; $i++) {
            if ($s[$i] === $q) {
                if ($i + 1 < $len - 1 && $s[$i + 1] === $q) {
                    $i++;
                } else {
                    return false;
                }
            }
        }
        return true;
    }

    private static function countPlaceholders(string $sql): int
    {
        $cnt = 0;
        $inQ = '';
        $len = strlen($sql);
        for ($i = 0; $i < $len; $i++) {
            $c = $sql[$i];
            if ($inQ !== '') {
                if ($c === $inQ) {
                    if ($i + 1 < $len && $sql[$i + 1] === $inQ) $i++;
                    else $inQ = '';
                }
                continue;
            }
            if ($c === "'" || $c === '"') $inQ = $c;
            elseif ($c === '?') $cnt++;
        }
        return $cnt;
    }
}

class PurePhpSqliteStmtShim
{
    private PurePhpSqlEngine $engine;
    private string $sql;
    private array $rows = [];
    private int $cursor = 0;
    private int $affectedRows = 0;
    private array $bound = [];

    public function __construct(PurePhpSqlEngine $engine, string $sql, array $prefetched = [], int $affected = 0)
    {
        $this->engine = $engine;
        $this->sql = $sql;
        $this->rows = $prefetched;
        $this->affectedRows = $affected;
    }

    public function closeCursor(): bool
    {
        $this->rows = [];
        $this->cursor = 0;
        return true;
    }

    public function bindValue($param, $value, int $type = 0): bool
    {
        $this->bound[$param] = $value;
        return true;
    }

    public function execute(?array $params = null): bool
    {
        $useParams = $params !== null ? $params : $this->bound;
        $res = $this->engine->run($this->sql, $useParams);
        $this->rows = $res['rows'];
        $this->cursor = 0;
        $this->affectedRows = (int)$res['affected'];
        return true;
    }

    public function fetch(int $mode = 0)
    {
        if (!isset($this->rows[$this->cursor])) {
            return false;
        }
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
        if ($row === false) {
            return false;
        }
        $vals = array_values($row);
        return array_key_exists($col, $vals) ? $vals[$col] : false;
    }

    public function rowCount(): int
    {
        return $this->affectedRows;
    }
}

class PurePhpSqlitePdoShim
{
    private PurePhpSqlEngine $engine;

    public function __construct(string $sqlitePath)
    {
        $this->engine = new PurePhpSqlEngine($sqlitePath);
    }

    public function exec(string $sql): int
    {
        $res = $this->engine->run($sql, []);
        return (int)$res['affected'];
    }

    public function query(string $sql): PurePhpSqliteStmtShim
    {
        $res = $this->engine->run($sql, []);
        return new PurePhpSqliteStmtShim($this->engine, $sql, $res['rows'], (int)$res['affected']);
    }

    public function prepare(string $sql): PurePhpSqliteStmtShim
    {
        return new PurePhpSqliteStmtShim($this->engine, $sql);
    }

    public function lastInsertId(?string $name = null): string
    {
        return $this->engine->lastInsertId();
    }

    public function quote(string $str, int $type = 0): string
    {
        return "'" . str_replace("'", "''", $str) . "'";
    }

    public function beginTransaction(): bool
    {
        return $this->engine->beginTransaction();
    }

    public function commit(): bool
    {
        return $this->engine->commit();
    }

    public function rollBack(): bool
    {
        return $this->engine->rollBack();
    }

    public function inTransaction(): bool
    {
        return $this->engine->inTransaction();
    }

    public function setAttribute(int $attribute, $value): bool
    {
        return true;
    }

    public function getAttribute(int $attribute)
    {
        if (defined('PDO::ATTR_DRIVER_NAME') && $attribute === PDO::ATTR_DRIVER_NAME) {
            return 'sqlite';
        }
        if (defined('PDO::ATTR_SERVER_VERSION') && $attribute === PDO::ATTR_SERVER_VERSION) {
            return '3.46.0-php';
        }
        return null;
    }
}
