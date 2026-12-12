<?php
declare(strict_types=1);

namespace db;

use core\contract\ConnectionInterface;

/**
 * 数据库连接类
 * 
 * 封装 PDO 数据库连接，提供查询构建器入口和事务管理功能。
 */
class Connection implements ConnectionInterface
{
    /** @var \PDO PDO 数据库连接 */
    private \PDO $pdo;

    /** @var array 数据库配置 */
    private array $config;

    /** @var string 数据库名称 */
    private string $database;

    /** @var int 事务嵌套层级 */
    private int $transactionLevel = 0;

    /**
     * 构造函数
     * 
     * @param array $config 数据库配置数组
     */
    public function __construct(array $config = [])
    {
        $this->config = $config;
        $this->connect();
    }

    /**
     * 建立数据库连接
     */
    private function connect(): void
    {
        $driver = $this->config['driver'] ?? 'mysql';
        $options = [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES => false,
        ];
        // 合并用户自定义 PDO 选项（如 SSL、超时等）
        if (!empty($this->config['options']) && is_array($this->config['options'])) {
            $options = $options + $this->config['options'];
        }

        try {
            if ($driver === 'sqlite') {
                $database = $this->config['database'] ?? ':memory:';
                if ($database === ':memory:') {
                    $dsn = 'sqlite::memory:';
                } else {
                    if (!preg_match('/^[a-zA-Z0-9_.\/\\\\:-]+$/', $database)) {
                        throw new \InvalidArgumentException("Invalid database path: {$database}");
                    }
                    $dsn = "sqlite:{$database}";
                }
                $this->database = $database;
                $this->pdo = new \PDO($dsn, null, null, $options);
            } else {
                $host = $this->config['host'] ?? '127.0.0.1';
                $port = (int) ($this->config['port'] ?? 3306);
                $database = $this->config['database'] ?? 'test';
                $username = $this->config['username'] ?? 'root';
                $password = $this->config['password'] ?? '';
                $charset = $this->config['charset'] ?? 'utf8mb4';

                if (!preg_match('/^[a-zA-Z0-9._-]+$/', $host)) {
                    throw new \InvalidArgumentException("Invalid database host: {$host}");
                }
                if ($port < 1 || $port > 65535) {
                    throw new \InvalidArgumentException("Invalid database port: {$port}");
                }
                if (!preg_match('/^[a-zA-Z0-9_]+$/', $database)) {
                    throw new \InvalidArgumentException("Invalid database name: {$database}");
                }
                if (!preg_match('/^[a-zA-Z0-9_-]+$/', $charset)) {
                    throw new \InvalidArgumentException("Invalid charset: {$charset}");
                }

                $this->database = $database;
                $dsn = "mysql:host={$host};port={$port};dbname={$database};charset={$charset}";
                $this->pdo = new \PDO($dsn, $username, $password, $options);
            }
        } catch (\PDOException $e) {
            throw new \core\exception\DatabaseException(
                'Database connection failed. Please check your configuration.',
                (int) $e->getCode(),
                $e
            );
        }
    }

    /**
     * 获取 PDO 连接实例
     * 
     * @return \PDO PDO 连接
     */
    public function getPdo(): \PDO
    {
        return $this->pdo;
    }

    /**
     * 检查是否在事务中
     *
     * @return bool 是否在事务中
     */
    public function inTransaction(): bool
    {
        return $this->pdo->inTransaction();
    }

    /**
     * 获取查询构建器
     * 
     * @param string $table 表名
     * @return QueryBuilder 查询构建器实例
     */
    public function table(string $table): QueryBuilder
    {
        return (new QueryBuilder($this->pdo))->table($table);
    }

    /**
     * 执行 SQL 查询
     * 
     * @param string $sql SQL 语句
     * @param array $bindings 绑定参数
     * @return array 查询结果
     */
    public function query(string $sql, array $bindings = []): array
    {
        return (new QueryBuilder($this->pdo))->raw($sql, $bindings)->fetchAll();
    }

    /**
     * 原生 SQL 查询（返回行数组）
     *
     * `$connection->raw('SELECT ... WHERE id = ?', [$id])->fetchAll()`。
     * docs/api.md 的聚合示例依赖此方法；与 `query()` 的区别是返回
     * QueryBuilder，可继续链式调用（如再叠加 chunk/paginate）。
     *
     * @param string $sql SQL 语句
     * @param array $bindings 绑定参数
     * @return \db\QueryBuilder 可继续链式的查询构造器
     */
    public function raw(string $sql, array $bindings = []): QueryBuilder
    {
        return (new QueryBuilder($this->pdo))->raw($sql, $bindings);
    }

    /**
     * 执行 SQL 语句（无返回结果）
     * 
     * @param string $sql SQL 语句
     * @param array $bindings 绑定参数
     * @return int 受影响行数
     */
    public function execute(string $sql, array $bindings = []): int
    {
        return (new QueryBuilder($this->pdo))->raw($sql, $bindings)->execute();
    }

    /**
     * 开始事务（支持嵌套，使用 SAVEPOINT）
     * 
     * @return bool 是否成功
     */
    public function beginTransaction(): bool
    {
        if ($this->transactionLevel > 0 && !$this->pdo->inTransaction()) {
            $this->transactionLevel = 0;
        }

        if ($this->transactionLevel === 0) {
            $result = $this->pdo->beginTransaction();
        } else {
            // SAVEPOINT 通过 exec() 返回受影响行数（int 0），而非 bool。
            // ERRMODE_EXCEPTION 模式下失败会抛异常，所以 exec 不抛即视为成功，
            // 不能直接 return $result（int 0）—— 会触发 bool 返回类型 TypeError。
            $this->pdo->exec("SAVEPOINT sp_{$this->transactionLevel}");
            $result = true;
        }
        $this->transactionLevel++;
        return $result;
    }

    /**
     * 提交事务
     * 
     * @return bool 是否成功
     */
    public function commit(): bool
    {
        if ($this->transactionLevel <= 0) {
            return false;
        }
        if (!$this->pdo->inTransaction()) {
            $this->transactionLevel = 0;
            // PDO 已脱离事务（典型场景：MySQL DDL 隐式提交）。commit 无法生效，
            // 记录日志避免静默吞错，便于定位“事务看似成功、数据却未落库”
            error_log('[db] Connection::commit() called but PDO is no longer in a transaction; transaction level reset to 0');
            return false;
        }
        $this->transactionLevel--;
        if ($this->transactionLevel === 0) {
            return $this->pdo->commit();
        }
        $this->pdo->exec("RELEASE SAVEPOINT sp_{$this->transactionLevel}");
        return true;
    }

    /**
     * 回滚事务
     * 
     * @return bool 是否成功
     */
    public function rollback(): bool
    {
        if ($this->transactionLevel <= 0) {
            return false;
        }
        if (!$this->pdo->inTransaction()) {
            $this->transactionLevel = 0;
            // 同 commit()：PDO 已脱离事务时 rollback 无从生效，记录日志后返回 false
            error_log('[db] Connection::rollback() called but PDO is no longer in a transaction; transaction level reset to 0');
            return false;
        }
        $this->transactionLevel--;
        if ($this->transactionLevel === 0) {
            return $this->pdo->rollBack();
        }
        $this->pdo->exec("ROLLBACK TO SAVEPOINT sp_{$this->transactionLevel}");
        return true;
    }

    /**
     * 获取数据库名称
     * 
     * @return string 数据库名称
     */
    public function getDatabase(): string
    {
        return $this->database;
    }
}
