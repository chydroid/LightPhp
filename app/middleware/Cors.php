<?php
declare(strict_types=1);

namespace middleware;

/**
 * CORS 中间件 - 处理跨域请求
 */
class Cors
{
    private array $config;

    public function __construct(?array $config = null)
    {
        // 始终与默认值合并：此前用 `$config ?? defaults`，
        // 传入「部分配置」（如仅 allowed_origins）时其余键全部缺失，
        // 第 26 行 in_array('*', $this->config['allowed_origins']) 直接抛
        // TypeError: Argument #2 must be of type array, null given。
        $defaults = [
            'allowed_origins' => [],
            'allowed_methods' => ['GET', 'POST', 'PUT', 'DELETE', 'PATCH', 'OPTIONS'],
            'allowed_headers' => ['Content-Type', 'Authorization', 'X-Requested-With', 'X-CSRF-TOKEN'],
            'exposed_headers' => [],
            'max_age' => 86400,
            'supports_credentials' => false,
        ];
        $this->config = $config === null ? $defaults : ($config + $defaults);

        // W3C CORS 规范明确禁止通配符 Origin 与 Credentials 同时启用
        // 此组合会导致任意站点可携带 Cookie 发起跨域请求
        if (in_array('*', $this->config['allowed_origins'], true)
            && !empty($this->config['supports_credentials'])) {
            throw new \InvalidArgumentException(
                'Cors: "allowed_origins: *" cannot be used together with "supports_credentials: true". '
                . 'Use an explicit origin whitelist instead.'
            );
        }
    }

    /**
     * 处理请求
     *
     * @param \core\Request $request 请求对象
     * @param callable $next 下一个处理者
     * @return mixed 响应
     */
    public function handle(\core\Request $request, callable $next): mixed
    {
        $origin = $request->header('Origin', '');
        $origin = $this->sanitizeOrigin($origin);

        if (in_array('*', $this->config['allowed_origins'], true)) {
            if ($this->config['supports_credentials']) {
                // 有凭证时不允许用通配符，回退到回显请求 Origin
                if ($origin !== '') {
                    $this->sendHeader('Access-Control-Allow-Origin', $origin);
                    $this->sendHeader('Vary', 'Origin');
                }
            } else {
                $this->sendHeader('Access-Control-Allow-Origin', '*');
            }
        } elseif ($this->isOriginAllowed($origin)) {
            $this->sendHeader('Access-Control-Allow-Origin', $origin);
            $this->sendHeader('Vary', 'Origin');
        }

        if ($this->config['supports_credentials']) {
            $this->sendHeader('Access-Control-Allow-Credentials', 'true');
        }

        $method = $request->method();
        if ($method === 'OPTIONS') {
            // CORS 头既用 header() 直发（真实 HTTP 场景），也写入返回的
            // Response 对象：Router 的 OPTIONS 自动应答返回 Response，
            // 若只调 header()，中间层/测试读 getHeaders() 将拿不到这些头。
            $allowMethods = implode(', ', $this->config['allowed_methods']);
            $allowHeaders = implode(', ', $this->config['allowed_headers']);
            $maxAge = (string) $this->config['max_age'];

            $this->sendHeader('Access-Control-Allow-Methods', $allowMethods);
            $this->sendHeader('Access-Control-Allow-Headers', $allowHeaders);
            $this->sendHeader('Access-Control-Max-Age', $maxAge);

            $response = \core\Response::make('', 204);
            $response->header('Access-Control-Allow-Methods', $allowMethods);
            $response->header('Access-Control-Allow-Headers', $allowHeaders);
            $response->header('Access-Control-Max-Age', $maxAge);
            $allowedOrigin = $this->resolveAllowOriginHeader($origin);
            if ($allowedOrigin !== null) {
                $response->header('Access-Control-Allow-Origin', $allowedOrigin);
            }
            if ($this->config['supports_credentials']) {
                $response->header('Access-Control-Allow-Credentials', 'true');
            }
            return $response;
        }

        if (!empty($this->config['exposed_headers'])) {
            $this->sendHeader('Access-Control-Expose-Headers', implode(', ', $this->config['exposed_headers']));
        }

        // 非 OPTIONS 请求且 Origin 不被允许时，拒绝请求。
        // 没有 Origin 头的请求（同源请求）不需要 CORS 检查。
        // 注意：通配符 + 凭证模式已在上方处理，此处需排除该情况。
        $wildcardWithCredentials = in_array('*', $this->config['allowed_origins'], true) && $this->config['supports_credentials'];
        if ($origin !== '' && !$this->isOriginAllowed($origin) && !$wildcardWithCredentials) {
            // 必须返回 Response（而非裸字符串）：Router 会把字符串当作响应体输出，
            // 状态码只能依赖 http_response_code() 的副作用，CLI/测试环境下还有可能被忽略。
            return \core\Response::make('', 403);
        }

        return $next($request);
    }

    /**
     * 发送原生 HTTP 响应头
     *
     * CLI / 测试环境中 headers 已发送时，直接调用 header() 会产生警告噪音，
     * 此时跳过即可——CORS 头同时也会写入 Response 对象。
     *
     * @param string $name 头名称
     * @param string $value 头值
     */
    private function sendHeader(string $name, string $value): void
    {
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return;
        }
        header($name . ': ' . $value);
    }

    /**
     * 计算 Access-Control-Allow-Origin 头的值
     *
     * @param string $origin 已净化的请求 Origin
     * @return string|null 头值；无 Origin 或不被允许时返回 null
     */
    private function resolveAllowOriginHeader(string $origin): ?string
    {
        if (in_array('*', $this->config['allowed_origins'], true)) {
            if ($this->config['supports_credentials']) {
                // 通配符 + 凭证：规范禁止 '*'，必须回显具体 Origin
                return $origin !== '' ? $origin : null;
            }
            return '*';
        }
        return $this->isOriginAllowed($origin) ? $origin : null;
    }

    private function isOriginAllowed(string $origin): bool
    {
        if (empty($origin)) {
            return false;
        }

        $allowed = $this->config['allowed_origins'];

        // 有凭证时，不允许通配符匹配
        if (!empty($this->config['supports_credentials'])) {
            return in_array($origin, $allowed, true);
        }

        if (in_array('*', $allowed, true)) {
            return true;
        }

        return in_array($origin, $allowed, true);
    }

    private function sanitizeOrigin(string $origin): string
    {
        $origin = str_replace(["\r", "\n", "\0"], '', $origin);
        if ($origin !== '' && !preg_match('#^https?://[^\s/]+(:\d+)?$#', $origin)) {
            return '';
        }
        return $origin;
    }
}
