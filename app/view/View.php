<?php
declare(strict_types=1);

namespace view;

/**
 * 视图渲染器
 * 
 * 提供 PHP 模板渲染功能，支持模板继承、区块定义、数据共享等特性。
 * 默认开启 HTML 自动转义，防止 XSS 攻击。
 */
class View
{
    /** @var string 视图文件目录 */
    private string $viewPath;

    /** @var array 共享数据（所有视图可访问） */
    private array $sharedData = [];

    /** @var array 区块内容 */
    private array $sections = [];

    /** @var string 当前区块名称 */
    private string $currentSection = '';

    /** @var array 视图合成器 */
    private array $composers = [];

    /** @var bool 是否自动转义 HTML */
    private bool $autoEscape = true;

    /** @var bool 下次 render() 是否跳过合成器（由 include() 提前执行） */
    private bool $skipComposerOnce = false;

    /** @var array<string, mixed> 当前渲染的视图数据，供 extend() 访问 */
    private array $renderData = [];
    private int $extendDepth = 0;
    private const MAX_EXTEND_DEPTH = 10;

    /**
     * 构造函数
     * 
     * @param string $viewPath 视图目录路径
     */
    public function __construct(string $viewPath = VIEW_PATH)
    {
        $this->viewPath = rtrim($viewPath, '/') . '/';
    }

    /**
     * 共享数据到所有视图
     * 
     * @param string $key 数据键名
     * @param mixed $value 数据值
     */
    public function share(string $key, mixed $value): void
    {
        $this->sharedData[$key] = $value;
    }

    /**
     * 注册视图合成器
     * 
     * @param string $view 视图名（支持通配符 *）
     * @param callable $callback 回调函数
     */
    public function composer(string $view, callable $callback): void
    {
        $this->composers[$view][] = $callback;
    }

    /**
     * 渲染视图模板
     * 
     * @param string $template 模板路径
     * @param array $data 视图数据
     * @return string 渲染结果
     * @throws \RuntimeException 当视图文件不存在时
     */
    public function render(string $template, array $data = []): string
    {
        $this->sections = [];
        $this->currentSection = '';
        $this->extendDepth = 0;

        $file = $this->viewPath . $this->normalizePath($template);
        if (!str_ends_with($file, '.php')) {
            $file .= '.php';
        }

        if (!file_exists($file)) {
            throw new \RuntimeException("View [{$template}] not found at: {$file}");
        }

        if (!$this->validatePath($file)) {
            throw new \RuntimeException("View [{$template}] path traversal detected");
        }

        if (!$this->skipComposerOnce) {
            $this->applyComposer($template);
        }
        $this->skipComposerOnce = false;

        $data = array_merge($this->sharedData, $data);

        if ($this->autoEscape) {
            $data = $this->escapeArray($data);
        }

        $__file = $file;
        $__view = $this;
        $__data = $data;
        $this->renderData = $data;
        unset($file, $data, $template);

        $initialObLevel = ob_get_level();
        ob_start();
        extract($__data, EXTR_SKIP);
        try {
            require $__file;
        } catch (\Throwable $t) {
            while (ob_get_level() > $initialObLevel) {
                ob_end_clean();
            }
            throw $t;
        }

        // 清理未匹配 startSection() 导致的孤立输出缓冲区
        while (ob_get_level() > $initialObLevel + 1) {
            ob_end_clean();
        }

        $content = ob_get_clean();
        $this->renderData = [];
        return $content === false ? '' : $content;
    }

    /**
     * 禁用自动转义
     * 
     * @return self
     */
    public function withoutAutoEscape(): self
    {
        $this->autoEscape = false;
        return $this;
    }

    /**
     * 启用自动转义
     * 
     * @return self
     */
    public function withAutoEscape(): self
    {
        $this->autoEscape = true;
        return $this;
    }

    /**
     * 递归转义数组中的字符串
     * 
     * @param array $data 数据数组
     * @return array 转义后的数组
     */
    private function escapeArray(array $data): array
    {
        $escaped = [];
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $escaped[$key] = $this->escapeArray($value);
            } elseif (is_string($value)) {
                $escaped[$key] = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
            } elseif ($value instanceof \Stringable) {
                $escaped[$key] = htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
            } else {
                $escaped[$key] = $value;
            }
        }
        return $escaped;
    }

    /**
     * 开始定义区块
     * 
     * @param string $name 区块名称
     */
    public function startSection(string $name): void
    {
        $this->currentSection = $name;
        ob_start();
    }

    /**
     * 结束定义区块
     */
    public function endSection(): void
    {
        if ($this->currentSection === '') {
            return;
        }

        $content = ob_get_clean();
        if ($content === false) {
            $content = '';
        }
        if (!isset($this->sections[$this->currentSection])) {
            $this->sections[$this->currentSection] = '';
        }
        $this->sections[$this->currentSection] .= $content;
        $this->currentSection = '';
    }

    /**
     * 输出区块内容
     * 
     * @param string $name 区块名称
     * @param string $default 默认内容
     * @return string 区块内容
     */
    public function yield(string $name, string $default = ''): string
    {
        return $this->sections[$name] ?? $default;
    }

    /**
     * 继承布局模板
     * 
     * @param string $layout 布局模板路径
     */
    public function extend(string $layout): void
    {
        if ($this->extendDepth >= self::MAX_EXTEND_DEPTH) {
            throw new \RuntimeException("View: Maximum layout inheritance depth exceeded (possible infinite recursion)");
        }

        $layoutFile = $this->viewPath . $this->normalizePath($layout);
        if (!str_ends_with($layoutFile, '.php')) {
            $layoutFile .= '.php';
        }

        if (file_exists($layoutFile)) {
            if (!$this->validatePath($layoutFile)) {
                throw new \RuntimeException("Layout [{$layout}] path traversal detected");
            }
            if (ob_get_level() > 0) {
                ob_clean();
            }
            $this->extendDepth++;
            try {
                extract($this->renderData, EXTR_SKIP);
                $__view = $this;
                require $layoutFile;
            } finally {
                $this->extendDepth--;
            }
        }
    }

    /**
     * 包含子视图
     *
     * 父视图数据已由外层 render() 转义，子视图渲染时关闭自动转义以避免二次编码；
     * 但子视图合成器写入的共享数据仍是原始值，需在此处单独转义。
     *
     * @param string $view 子视图路径
     * @param array $data 视图数据
     */
    public function include(string $view, array $data = []): void
    {
        $prevSections = $this->sections;
        $prevCurrentSection = $this->currentSection;
        $prevRenderData = $this->renderData;
        $prevSharedData = $this->sharedData;
        $prevExtendDepth = $this->extendDepth;
        $prevAutoEscape = $this->autoEscape;
        try {
            // 合成器可能在子视图渲染时写入新的共享数据，先转义这些原始值。
            $this->applyComposer($view);
            foreach ($this->sharedData as $key => $value) {
                if (!array_key_exists($key, $prevSharedData) || $prevSharedData[$key] !== $value) {
                    $this->sharedData[$key] = $this->escapeArray([$key => $value])[$key];
                }
            }
            // 父视图数据已转义，关闭自动转义避免子视图二次编码。
            $this->skipComposerOnce = true;
            $this->autoEscape = false;
            echo $this->render($view, $data);
        } finally {
            $this->sharedData = $prevSharedData;
            $this->sections = $prevSections;
            $this->currentSection = $prevCurrentSection;
            $this->renderData = $prevRenderData;
            $this->extendDepth = $prevExtendDepth;
            $this->autoEscape = $prevAutoEscape;
            $this->skipComposerOnce = false;
        }
    }

    /**
     * 应用视图合成器
     * 
     * @param string $view 视图名
     */
    private function applyComposer(string $view): void
    {
        foreach ($this->composers as $pattern => $callbacks) {
            if ($this->matchView($pattern, $view)) {
                foreach ($callbacks as $callback) {
                    $callback($this);
                }
            }
        }
    }

    /**
     * 匹配视图模式
     * 
     * @param string $pattern 模式（支持通配符 *）
     * @param string $view 视图名
     * @return bool 是否匹配
     */
    private function matchView(string $pattern, string $view): bool
    {
        if ($pattern === $view) {
            return true;
        }

        if (str_ends_with($pattern, '*')) {
            return str_starts_with($view, rtrim($pattern, '*'));
        }

        return false;
    }

    /**
     * 规范化路径（安全处理）
     * 
     * @param string $path 路径
     * @return string 规范化后的路径
     */
    private function normalizePath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $path = urldecode($path);
        $path = str_replace("\0", '', $path);
        // 移除路径遍历
        $path = preg_replace('#/\.\.(/|$)#', '/', $path);
        $path = str_replace('../', '', $path);
        // 防止连续斜杠绕过
        do {
            $prev = $path;
            $path = str_replace('../', '', $path);
        } while ($path !== $prev);
        // 额外防护：移除 ..\ 形式（Windows风格）
        $path = str_replace('..\\', '', $path);
        return ltrim($path, '/');
    }

    /**
     * 验证最终文件路径是否在视图目录内（防路径遍历）
     */
    private function validatePath(string $file): bool
    {
        $realPath = realpath($file);
        $realViewPath = realpath($this->viewPath);
        if ($realPath === false || $realViewPath === false) {
            return false;
        }
        return $realPath === $realViewPath || str_starts_with($realPath, $realViewPath . DIRECTORY_SEPARATOR);
    }

    /**
     * 输出原始 HTML（绕过转义）
     * 
     * @param string $raw 原始 HTML
     * @return string 原始 HTML
     */
    public function html(string $raw): string
    {
        return $raw;
    }
}