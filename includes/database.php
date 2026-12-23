<?php
/**
 * Denthub Dental Clinic - Database Connection
 * PostgreSQL with MySQLi Compatibility Layer
 */

require_once __DIR__ . '/config.php';

/**
 * MySQLi-compatible statement wrapper for PDO
 */
class MySQLiCompatibleStatement {
    private $pdoStatement;
    private $params = [];
    private $types = '';
    private $result = null;
    /** Rows changed by the last executed statement (like mysqli affected_rows). */
    public $affected_rows = 0;

    public function __construct($pdoStatement) {
        $this->pdoStatement = $pdoStatement;
    }

    public function bind_param($types, ...$params) {
        $this->types = $types;
        $this->params = $params;
        return true;
    }

    public function execute() {
        if (!empty($this->params)) {
            // Bind parameters by position (PDO uses 1-based indexing)
            for ($i = 0; $i < count($this->params); $i++) {
                $value = $this->params[$i];
                // PostgreSQL rejects NULL bound as a string or integer.
                if ($value === null) {
                    $this->pdoStatement->bindValue($i + 1, null, PDO::PARAM_NULL);
                    continue;
                }

                $type = isset($this->types[$i]) ? $this->types[$i] : 's';
                $pdoType = PDO::PARAM_STR;

                if ($type === 'i') {
                    $pdoType = PDO::PARAM_INT;
                } elseif ($type === 'd') {
                    $pdoType = PDO::PARAM_STR; // PDO doesn't have PARAM_FLOAT
                } elseif ($type === 'b') {
                    $pdoType = PDO::PARAM_LOB;
                }

                $this->pdoStatement->bindValue($i + 1, $value, $pdoType);
            }
        }
        $ok = $this->pdoStatement->execute();
        $this->affected_rows = $ok ? (int)$this->pdoStatement->rowCount() : 0;
        return $ok;
    }

    public function get_result() {
        $this->result = new MySQLiCompatibleResult($this->pdoStatement);
        return $this->result;
    }

    public function close() {
        $this->pdoStatement = null;
    }
}

/**
 * MySQLi-compatible result wrapper for PDO
 */
class MySQLiCompatibleResult {
    private $pdoStatement;
    private $rows = null;
    private $index = 0;

    public function __construct($pdoStatement) {
        $this->pdoStatement = $pdoStatement;
        // Check if it's a PDOStatement or already an array
        if ($pdoStatement instanceof PDOStatement) {
            $this->rows = $pdoStatement->fetchAll(PDO::FETCH_ASSOC);
        } else {
            // Already fetched
            $this->rows = is_array($pdoStatement) ? $pdoStatement : [];
        }
        $this->index = 0;
    }

    public function fetch_assoc() {
        if ($this->index < count($this->rows)) {
            return $this->rows[$this->index++];
        }
        return null;
    }

    public function fetch_all($mode = MYSQLI_ASSOC) {
        return $this->rows;
    }

    public function num_rows() {
        return count($this->rows);
    }

    /**
     * MySQLi-compatible pointer repositioning
     * Allows calls like $result->data_seek(0)
     */
    public function data_seek($offset) {
        $offset = (int)$offset;
        if ($offset < 0) {
            $offset = 0;
        }
        if ($offset >= count($this->rows)) {
            // Position after last row – subsequent fetches will return null
            $this->index = count($this->rows);
        } else {
            $this->index = $offset;
        }
        return true;
    }

    public function __get($name) {
        if ($name === 'num_rows') {
            return count($this->rows);
        }
        return null;
    }
}

/**
 * MySQLi-compatible database connection wrapper
 */
class MySQLiCompatibleConnection {
    private $pdo;
    private $lastQuery;

    public function __construct($pdo) {
        $this->pdo = $pdo;
    }

    /** Raw PDO handle for transactional work (BEGIN/COMMIT, advisory locks). */
    public function getPDO() {
        return $this->pdo;
    }

    public function prepare($sql) {
        // Convert MySQL placeholders to PostgreSQL if needed
        $sql = $this->convertMySQLToPostgreSQL($sql);
        $this->lastQuery = $sql;
        $stmt = $this->pdo->prepare($sql);
        return new MySQLiCompatibleStatement($stmt);
    }

    public function query($sql) {
        // Convert MySQL syntax to PostgreSQL
        $sql = $this->convertMySQLToPostgreSQL($sql);
        $this->lastQuery = $sql;
        try {
            $stmt = $this->pdo->query($sql);
            return new MySQLiCompatibleResult($stmt);
        } catch (PDOException $e) {
            // Compatibility layer: callers expect an empty result instead of an
            // exception, but a failure must never disappear silently - the
            // server has already aborted the surrounding transaction, so the
            // next statement fails for an unrelated-looking reason.
            error_log(
                'Database query failed: sqlstate=' . ($e->errorInfo[0] ?? 'n/a')
                . ' detail=' . ($e->errorInfo[2] ?? $e->getMessage())
                . ' sql=' . preg_replace('/\s+/', ' ', $sql)
            );
            return new MySQLiCompatibleResult([]);
        }
    }

    public function real_escape_string($string) {
        return substr($this->pdo->quote($string), 1, -1); // Remove quotes
    }

    public function escape($string) {
        return $this->real_escape_string($string);
    }

    public function getLastInsertId() {
        // PostgreSQL uses sequences, get the last inserted ID
        // This assumes the last query was an INSERT
        $result = $this->pdo->query("SELECT LASTVAL()");
        return $result->fetchColumn();
    }

    public function getInsertId() {
        return $this->getLastInsertId();
    }

    public function __get($name) {
        if ($name === 'insert_id') {
            return $this->getLastInsertId();
        }
        return null;
    }

    /**
     * Convert MySQL-specific SQL to PostgreSQL
     */
    private function convertMySQLToPostgreSQL($sql) {
        // Convert UNSIGNED to INTEGER (PostgreSQL doesn't have UNSIGNED)
        $sql = preg_replace('/\bUNSIGNED\b/i', '', $sql);
        
        // Convert CURDATE() to CURRENT_DATE
        // MySQL: CURDATE()
        // PostgreSQL: CURRENT_DATE
        $sql = preg_replace('/\bCURDATE\s*\(\s*\)/i', 'CURRENT_DATE', $sql);
        
        // Convert SUBSTRING with CAST for number extraction
        // MySQL: CAST(SUBSTRING(patient_number, 4) AS UNSIGNED)
        // PostgreSQL: CAST(SUBSTRING(patient_number FROM 4) AS INTEGER)
        $sql = preg_replace('/CAST\(SUBSTRING\(([^,]+),\s*(\d+)\)\s+AS\s+UNSIGNED\)/i', 
            'CAST(SUBSTRING($1 FROM $2) AS INTEGER)', $sql);
        
        // Convert NOW() to CURRENT_TIMESTAMP (both work, but CURRENT_TIMESTAMP is more standard)
        // Actually, both work in PostgreSQL, so we can leave NOW() as is
        
        // Convert LIMIT without OFFSET
        // Both MySQL and PostgreSQL support LIMIT, so no change needed
        
        return $sql;
    }

    public function close() {
        $this->pdo = null;
    }
}

class Database {
    private static $instance = null;
    private $connection;

    private function __construct() {
        try {
            $this->connection = new MySQLiCompatibleConnection(self::createPDO());
        } catch (PDOException $e) {
            die("Database connection error: " . $e->getMessage());
        } catch (Exception $e) {
            die("Database connection error: " . $e->getMessage());
        }
    }

    /**
     * Build a new PDO handle from the configured credentials.
     *
     * $emulatePrepares = true keeps every statement on the client side. The
     * production database is Neon's *pooled* endpoint (PgBouncer, transaction
     * pooling), which tracks protocol-level prepared statements and renames
     * them on the server. pdo_pgsql releases a server-side prepared statement
     * by running `DEALLOCATE pdo_stmt_N`, so that name does not exist there:
     * the DEALLOCATE fails (SQLSTATE 26000), PostgreSQL aborts the open
     * transaction, and pdo_pgsql discards the error - the next statement then
     * fails with 25P02 "current transaction is aborted". Client-side prepares
     * send plain SQL, so no server-side statement is created and nothing is
     * deallocated inside a transaction. Use it for every explicit transaction
     * that runs through the pooled endpoint.
     */
    public static function createPDO(bool $emulatePrepares = false): PDO
    {
        $dsn = sprintf(
            "pgsql:host=%s;port=%d;dbname=%s;sslmode=%s",
            DB_HOST,
            DB_PORT,
            DB_NAME,
            DB_SSLMODE
        );
        // Optional libpq connection options (environment only, e.g. Neon SNI
        // endpoint=... or an isolated test search_path). Production leaves it unset.
        $pgsqlOptions = getenv('DB_PGSQL_OPTIONS');
        if (is_string($pgsqlOptions) && trim($pgsqlOptions) !== '') {
            $dsn .= ';options=' . trim($pgsqlOptions);
        }

        return new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => $emulatePrepares,
        ]);
    }

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function getConnection() {
        return $this->connection;
    }

    public function query($sql) {
        return $this->connection->query($sql);
    }

    public function prepare($sql) {
        return $this->connection->prepare($sql);
    }

    public function escape($string) {
        return $this->connection->escape($string);
    }

    public function getLastInsertId() {
        return $this->connection->getLastInsertId();
    }

    /** Raw PDO handle, used for explicit transactions and advisory locks. */
    public function getPDO() {
        return $this->connection->getPDO();
    }

    public function __destruct() {
        if ($this->connection) {
            $this->connection->close();
        }
    }
}

// Global function for easy access
function getDB() {
    return Database::getInstance()->getConnection();
}
