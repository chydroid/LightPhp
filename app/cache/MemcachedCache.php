<?php
declare(strict_types=1);

namespace cache;

use core\contract\CacheInterface;

/**
 * Memcached缓存驱动
 * @see \Memcached
 */
class MemcachedCache implements CacheInterface
{
    /** @var \Memcached */
    private object $memcached;
    private string $prefix;
    private int $defaultTtl;

    public function __construct(array $config = [])
    {
        if (!class_exists(\Memcached::class)) {
            throw new \RuntimeException('Memcached extension is not installed. Install php-memcached or use file driver.');
        }

        $persistentId = $config['persistent_id'] ?? 'lightphp';
        $this->memcached = new \Memcached($persistentId);
        $this->prefix = $config['prefix'] ?? 'lightphp:cache:';
        $this->defaultTtl = (int) ($config['expire'] ?? 3600);
        // 保守默认为共享实例：clear() 的 flush() 会清空整台服务器，
        // 仅在配置显式声明独占时才允许执行（见 clear()）。
        $this->ownsInstance = isset($config['shared']) && !$config['shared'];

        $servers = $config['servers'] ?? [
            ['host' => '127.0.0.1', 'port' => 11211, 'weight' => 100],
        ];

        if (empty($this->memcached->getServerList())) {
            $this->memcached->addServers($servers);
        }

        $options = $config['options'] ?? [];
        if (isset($options['username']) && isset($options['password'])) {
            $this->memcached->setOption(\Memcached::OPT_BINARY_PROTOCOL, true);
            $this->memcached->setSaslAuthData($options['username'], $options['password']);
        }
    }

    private function key(string $key): string
    {
        return $this->prefix . $key;
    }

    private function serialize(mixed $value): string
    {
        return serialize($value);
    }

    private function unserialize(string $value): mixed
    {
        $result = @unserialize($value, ['allowed_classes' => false]);
        if ($result === false && $value !== serialize(false)) {
            return null;
        }
        return $result;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->memcached->get($this->key($key));
        // 仅当 RES_SUCCESS 时才认为读取成功；其他任何错误码（含 RES_NOTFOUND、
        // 服务器错误、网络错误等）均返回 $default，避免错误时把 false 当作存储值返回。
        if ($this->memcached->getResultCode() !== \Memcached::RES_SUCCESS) {
            return $default;
        }
        return is_string($value) ? $this->unserialize($value) : $value;
    }

    /**
     * 将外部传入的 TTL 归一化为 memcached 接受的值。
     */
    private function normalizeTtl(?int $ttl): int
    {
        $ttl = $ttl ?? $this->defaultTtl;
        // 负 TTL 归一化为 0（永久），与 FileCache/RedisCache 行为一致；
        // 透传负数给 memcached->setMulti()/set() 行为未定义。
        if ($ttl < 0) {
            return 0;
        }
        if ($ttl > 2592000) {
            return time() + $ttl;
        }
        return $ttl;
    }

    public function set(string $key, mixed $value, ?int $ttl = null): bool
    {
        $ttl = $this->normalizeTtl($ttl);
        $data = $this->serialize($value);
        return $this->memcached->set($this->key($key), $data, $ttl);
    }

    public function has(string $key): bool
    {
        $this->memcached->get($this->key($key));
        return $this->memcached->getResultCode() === \Memcached::RES_SUCCESS;
    }

    public function delete(string $key): bool
    {
        $this->memcached->delete($this->key($key));
        $code = $this->memcached->getResultCode();
        return $code === \Memcached::RES_SUCCESS || $code === \Memcached::RES_NOTFOUND;
    }

    public function deleteMany(array $keys): bool
    {
        if (empty($keys)) {
            return true;
        }
        $fullKeys = array_map(fn($k) => $this->key($k), $keys);
        $result = $this->memcached->deleteMulti($fullKeys);
        if (!is_array($result)) {
            return false;
        }
        // deleteMulti 对每个 key 返回 true 或错误码（整数），而非布尔 false。
        // 与 delete() 一致：RES_SUCCESS 和 RES_NOTFOUND 视为成功。
        foreach ($result as $code) {
            if ($code !== true && $code !== \Memcached::RES_SUCCESS && $code !== \Memcached::RES_NOTFOUND) {
                return false;
            }
        }
        return true;
    }

    /**
     * 是否独占整台 Memcached 服务器
     *
     * 独占时才允许 clear() 执行 flush()（会清空服务器上所有数据，
     * 包括其他应用的数据）。共享实例下必须返回 false 并拒绝执行。
     *
     * @var bool
     */
    private bool $ownsInstance;

    public function clear(): bool
    {
        // flush() 会清空整台 Memcached 服务器上的所有数据（含其他应用的数据）。
        // 共享实例下这是破坏性操作，直接拒绝并返回 false。
        if (!$this->ownsInstance) {
            error_log(
                'MemcachedCache: clear() refused on a shared Memcached instance '
                . '(flush() would delete data belonging to other applications).'
            );
            return false;
        }
        return $this->memcached->flush();
    }

    public function remember(string $key, int $ttl, callable $callback): mixed
    {
        $sentinel = new \stdClass();
        $value = $this->get($key, $sentinel);
        if ($value !== $sentinel) {
            return $value;
        }

        $lockKey = $this->key('lock:' . $key);
        if ($this->memcached->add($lockKey, 1, 10)) {
            try {
                $value = $this->get($key, $sentinel);
                if ($value !== $sentinel) {
                    return $value;
                }
                $value = $callback();
                $this->set($key, $value, $ttl);
                return $value;
            } finally {
                $this->memcached->delete($lockKey);
            }
        }

        for ($retry = 0; $retry < 5; $retry++) {
            usleep(random_int(10000, 100000));
            $value = $this->get($key, $sentinel);
            if ($value !== $sentinel) {
                return $value;
            }
        }

        $value = $callback();
        $this->set($key, $value, $ttl);
        return $value;
    }

    public function increment(string $key, int $step = 1): int
    {
        $fullKey = $this->key($key);

        // 先尝试原子递增（仅对未序列化的整数值有效）
        $result = $this->memcached->increment($fullKey, $step);
        if ($this->memcached->getResultCode() === \Memcached::RES_SUCCESS) {
            return (int) $result;
        }

        // 键不存在，初始化
        if ($this->memcached->getResultCode() === \Memcached::RES_NOTFOUND) {
            if ($this->memcached->add($fullKey, $step, $this->defaultTtl)) {
                return $step;
            }
            // 另一个进程已初始化，重试原子递增
            $result = $this->memcached->increment($fullKey, $step);
            if ($this->memcached->getResultCode() === \Memcached::RES_SUCCESS) {
                return (int) $result;
            }
        }

        // 键存在但序列化格式不兼容，回退到非原子方式
        $value = $this->memcached->get($fullKey);
        $current = is_string($value) ? (int) $this->unserialize($value) : (is_int($value) ? $value : 0);
        $new = $current + $step;
        $this->memcached->set($fullKey, $this->serialize($new), $this->defaultTtl);
        return $new;
    }

    public function decrement(string $key, int $step = 1): int
    {
        $fullKey = $this->key($key);

        // 先尝试原子递减
        $result = $this->memcached->decrement($fullKey, $step);
        if ($this->memcached->getResultCode() === \Memcached::RES_SUCCESS) {
            return (int) max(0, $result);
        }

        // 键不存在，初始化为 0
        if ($this->memcached->getResultCode() === \Memcached::RES_NOTFOUND) {
            if ($this->memcached->add($fullKey, 0, $this->defaultTtl)) {
                return 0;
            }
            $result = $this->memcached->decrement($fullKey, $step);
            if ($this->memcached->getResultCode() === \Memcached::RES_SUCCESS) {
                return (int) max(0, $result);
            }
        }

        // 回退到非原子方式
        $value = $this->memcached->get($fullKey);
        $current = is_string($value) ? (int) $this->unserialize($value) : (is_int($value) ? $value : 0);
        $new = max(0, $current - $step);
        $this->memcached->set($fullKey, $this->serialize($new), $this->defaultTtl);
        return $new;
    }

    /** @return array<string, mixed> */
    public function many(array $keys): array
    {
        $results = [];
        $fullKeys = [];
        $keyMap = [];

        foreach ($keys as $key) {
            $fullKey = $this->key((string) $key);
            $fullKeys[] = $fullKey;
            $keyMap[$fullKey] = $key;
        }

        $values = $this->memcached->getMulti($fullKeys, \Memcached::GET_PRESERVE_ORDER);
        if (!is_array($values)) {
            $values = [];
        }

        foreach ($fullKeys as $fullKey) {
            $originalKey = $keyMap[$fullKey];
            if (!array_key_exists($fullKey, $values)) {
                $results[$originalKey] = null;
            } else {
                $v = $values[$fullKey];
                $results[$originalKey] = is_string($v) ? $this->unserialize($v) : $v;
            }
        }

        return $results;
    }

    /**
     * @param array<string, mixed> $values
     */
    public function setMany(array $values, ?int $ttl = null): bool
    {
        $ttl = $this->normalizeTtl($ttl);
        $data = [];

        foreach ($values as $key => $value) {
            $data[$this->key((string) $key)] = $this->serialize($value);
        }

        return $this->memcached->setMulti($data, $ttl);
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        $fullKey = $this->key($key);
        $value = $this->memcached->get($fullKey);
        // 与 get() 一致：仅 RES_SUCCESS 才认为读取成功，其他错误码返回 $default。
        if ($this->memcached->getResultCode() !== \Memcached::RES_SUCCESS) {
            return $default;
        }
        $this->memcached->delete($fullKey);
        return is_string($value) ? $this->unserialize($value) : $value;
    }

    public function tags(array $tags): TaggedCache
    {
        return new TaggedCache($this, $tags);
    }

    /**
     * 为指定 key 附加标签
     */
    public function attachTag(string $key, string $tag): void
    {
        $tagKey = $this->prefix . 'tag:' . $tag;
        $existing = $this->memcached->get($tagKey);
        $keys = [];
        if ($this->memcached->getResultCode() === \Memcached::RES_SUCCESS) {
            $keys = $this->unserialize($existing);
            if (!is_array($keys)) {
                $keys = [];
            }
        }
        if (!in_array($key, $keys, true)) {
            $keys[] = $key;
            // TTL=0 表示永不过期，标签应与缓存项同生命周期
            $this->memcached->set($tagKey, $this->serialize($keys), 0);
        }
    }

    /**
     * 按标签清除所有关联缓存
     * @return bool
     */
    public function flushByTag(string $tag): bool
    {
        $tagKey = $this->prefix . 'tag:' . $tag;
        $existing = $this->memcached->get($tagKey);

        if ($this->memcached->getResultCode() === \Memcached::RES_SUCCESS) {
            $keys = $this->unserialize($existing);
            if (is_array($keys) && !empty($keys)) {
                $fullKeys = array_map(fn($k) => $this->key((string) $k), $keys);
                $this->memcached->deleteMulti($fullKeys);
            }
        }

        $this->memcached->delete($tagKey);
        return true;
    }

    /**
     * 获取原生 Memcached 连接用于高级操作
     * @return \Memcached
     */
    public function connection(): object
    {
        return $this->memcached;
    }
}