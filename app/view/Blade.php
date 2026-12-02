<?php
declare(strict_types=1);

namespace view;

/**
 * 轻量级模板编译器 - 参考 Laravel Blade
 * 编译自定义语法到原生PHP，带缓存机制
 *
 * 语法:
 *   {{ $var }}       → 转义输出
 *   {!! $html !!}    → 原始输出
 *   @if / @elseif / @else / @endif
 *   @foreach / @endforeach
 *   @for / @endfor
 *   @while / @endwhile
 *   @include('view', data)
 *   @extends('layout')
 *   @section('name') / @endsection
 *   @yield('name')
 *   @php / @endphp
 *   @isset($var) / @endisset
 *   @empty($var) / @endempty
 *   @csrf
 *   @json($data)
 */
class Blade
{
    /** @var string 模板文件目录 */
    private string $templatePath;

    /** @var string 编译缓存目录 */
    private string $cachePath;

    /** @var array 区块内容 */
    private array $sections = [];

    /** @var array 区块栈 */
    private array $stack = [];

    /** @var array push 内容栈 */
    private array $pushStack = [];

    /** @var array prepend 内容栈 */
    private array $prependStack = [];

    /** @var array 自定义指令 */
    private static array $directives = [];

    /**
     * 构造函数
     * 
     * @param string $templatePath 模板目录路径
     * @param string $cachePath 缓存目录路径
     */
    public function __construct(string $templatePath, string $cachePath)
    {
        $this->templatePath = rtrim($templatePath, '/') . '/';
        $this->cachePath = rtrim($cachePath, '/') . '/';

        if (!is_dir($this->cachePath)) {
            mkdir($this->cachePath, 0755, true);
        }
    }

    /**
     * 注册自定义指令
     * 
     * @param string $name 指令名称
     * @param callable $handler 指令处理器
     */
    public static function directive(string $name, callable $handler): void
    {
        self::$directives[$name] = $handler;
    }

    /**
     * 渲染模板
     * 
     * @param string $template 模板路径（不含扩展名）
     * @param array $data 视图数据
     * @return string 渲染结果
     */
    public function render(string $template, array $data = []): string
    {
        $this->sections = [];
        $this->stack = [];
        $this->pushStack = [];
        $this->prependStack = [];

        $rendered = [$template];
        $content = $this->renderTemplate($template, $data);

        while (isset($this->sections['__layout'])) {
            $layout = $this->sections['__layout'];
            unset($this->sections['__layout']);

            if (in_array($layout, $rendered, true)) {
                throw new \RuntimeException("Blade: Infinite recursion detected - layout '{$layout}' has already been rendered");
            }
            $rendered[] = $layout;

            $this->stack = [];
            $content = $this->renderTemplate($layout, $data);
        }

        return $content;
    }

    /**
     * 渲染单个模板文件（不处理布局继承）
     */
    private function renderTemplate(string $template, array $data = []): string
    {
        $cacheFile = $this->getCachePath($template);

        if (!$this->isCacheFresh($template, $cacheFile)) {
            $this->compile($template, $cacheFile);
        }

        if (!file_exists($cacheFile)) {
            trigger_error("Blade: Failed to compile template '{$template}', cache file missing", E_USER_WARNING);
            return '';
        }

        $initialObLevel = ob_get_level();
        if (!ob_start()) {
            return '';
        }
        try {
            $__blade = $this;
            extract($data, EXTR_SKIP);
            require $cacheFile;
        } catch (\Throwable $t) {
            while (ob_get_level() > $initialObLevel) {
                ob_end_clean();
            }
            throw $t;
        }
        $content = ob_get_clean();
        if ($content === false) {
            $content = '';
        }

        return $content;
    }

    /**
     * 编译模板文件
     * 
     * @param string $template 模板名
     * @param string $cacheFile 缓存文件路径
     */
    private function compile(string $template, string $cacheFile): void
    {
        $sourcePath = $this->templatePath . $template . '.blade.php';

        // 防止路径遍历：验证模板路径在模板目录内
        // 必须附加 DIRECTORY_SEPARATOR，否则 /app/view-evil 会匹配 /app/view 前缀
        $realSourceDir = realpath(dirname($sourcePath));
        $realTemplateDir = realpath($this->templatePath);
        if ($realSourceDir === false || $realTemplateDir === false
            || $realSourceDir !== $realTemplateDir
            && !str_starts_with($realSourceDir, $realTemplateDir . DIRECTORY_SEPARATOR)) {
            trigger_error("Blade: Template path traversal detected: {$template}", E_USER_WARNING);
            return;
        }

        $content = file_get_contents($sourcePath);
        if ($content === false) {
            trigger_error("Blade: Template source not found: {$sourcePath}", E_USER_WARNING);
            return;
        }

        $compiled = $this->compileString($content);
        // 原子写：先写临时文件再 rename。直接 file_put_contents 会让并发的另一请求
        // require 到写了一半的 PHP 文件，产生 ParseError 或执行残缺模板
        // （FileCache::write() 已采用同样的 tmp+rename 策略，此处对齐）。
        $tmpFile = $cacheFile . '.' . getmypid() . '.tmp';
        if (file_put_contents($tmpFile, $compiled, LOCK_EX) === false) {
            trigger_error("Blade: Failed to write compiled template cache: {$cacheFile}", E_USER_WARNING);
            return;
        }
        if (!@rename($tmpFile, $cacheFile)) {
            @unlink($tmpFile);
            trigger_error("Blade: Failed to publish compiled template cache: {$cacheFile}", E_USER_WARNING);
        }
    }

    /**
     * 编译字符串内容
     * 
     * @param string $content 模板内容
     * @return string 编译后的 PHP 代码
     */
    public function compileString(string $content): string
    {
        // 先剥离 Blade 注释 {{-- ... --}}：此前完全没有处理该语法，
        // 注释内的 `-- x --` 会被 {{ }} 的回显正则当成表达式编译，
        // 直接产生 ParseError（实测 "unexpected identifier comment"）。
        // 与 Laravel 一致：注释整体不输出任何内容。
        $content = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $content);

        // 先保护 verbatim 块，防止内部指令被编译
        $verbatimBlocks = [];
        $content = (string) preg_replace_callback(
            '/@verbatim(.*?)@endverbatim/s',
            function ($m) use (&$verbatimBlocks) {
                $key = '__VERBATIM_' . count($verbatimBlocks) . '__';
                $verbatimBlocks[$key] = $m[1];
                return $key;
            },
            $content
        );

        // 保护「邮箱形态」的 token：support@endif.com / user@endforeach
        // 否则其中的 @endif / @endforeach 会被当作指令编译，产生 ParseError。
        // 用 `@@` 转义指令的写法不冲突（这里匹配的是 xxx@yyy.zzz 形态）。
        $emailTokens = [];
        $content = (string) preg_replace_callback(
            '/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/',
            function ($m) use (&$emailTokens) {
                $key = '__EMAILETOKEN_' . count($emailTokens) . '__';
                $emailTokens[$key] = $m[0];
                return $key;
            },
            $content
        );

        // 保护 @@ 转义：@@if / @@endif 等应原样输出字面 @if / @endif，
        // 而非编译成指令（此前 @@if($x) 编译为 @<?php if...，既丢一个 @
        // 又产生未闭合控制结构导致 ParseError）。先换成占位 token，
        // 编译结束后还原为单个 @。
        $escapedAtTokens = [];
        $content = (string) preg_replace_callback(
            '/@@(?=[a-zA-Z])/',
            function () use (&$escapedAtTokens) {
                $key = '__ESCAPEDAT_' . count($escapedAtTokens) . '__';
                $escapedAtTokens[$key] = '@';
                return $key;
            },
            $content
        );

        $content = $this->compileEach($content);
        $content = $this->compileStatements($content);
        $content = $this->compileEchos($content);
        $content = $this->compileDirectives($content);
        $content = $this->compileIncludes($content);

        // 还原邮箱 token、verbatim 块与 @@ 转义 token
        $content = str_replace(array_keys($emailTokens), array_values($emailTokens), $content);
        $content = str_replace(array_keys($verbatimBlocks), array_values($verbatimBlocks), $content);
        return str_replace(array_keys($escapedAtTokens), array_values($escapedAtTokens), $content);
    }

    /**
     * 编译输出语句
     * 
     * @param string $content 模板内容
     * @return string 编译后的内容
     */
    private function compileEchos(string $content): string
    {
        $content = (string) preg_replace('/\{\!!\s*(.+?)\s*!!\}/s', '<?= $1 ?>', $content);
        $content = (string) preg_replace('/\{\{\{\s*(.+?)\s*\}\}\}/s', '<?= htmlspecialchars((string) ($1), ENT_QUOTES, \'UTF-8\') ?>', $content);
        // 表达式整体加括号：`{{ $a ? 'x' : $b }}` 若不括起，会被解析成
        // `htmlspecialchars((string) $a ? ...)`，导致三元分支绕过转义（XSS）。
        $content = (string) preg_replace('/\{\{(.+?)\}\}/s', '<?= htmlspecialchars((string) ($1), ENT_QUOTES, \'UTF-8\') ?>', $content);
        $content = (string) preg_replace_callback(
            '/@json\(((?:[^()]++|\((?1)\))*+)\)/s',
            fn ($m) => '<?= json_encode(' . $m[1] . ', JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP) ?>',
            $content
        );
        return $content;
    }

    /**
     * 编译控制语句
     *
     * @param string $content 模板内容
     * @return string 编译后的内容
     */
    private function compileStatements(string $content): string
    {
        // 需要解析平衡括号的指令：prefix / suffix 中的 $1 由平衡括号匹配替换
        $balanced = [
            ['if',          '<?php if (',                            '): ?>'],
            ['elseif',      '<?php elseif (',                        '): ?>'],
            ['unless',      '<?php if (!(',                           ')): ?>'],
            ['for',         '<?php for (',                            '): ?>'],
            ['while',       '<?php while (',                           '): ?>'],
            ['isset',       '<?php if (isset(',                        ')): ?>'],
            ['empty',       '<?php if (empty(',                        ')): ?>'],
            ['switch',      '<?php switch (',                           '): ?>'],
            ['case',        '<?php case ',                             ': ?>'],
            ['section',     '<?php $__blade->startSection(',           '); ?>'],
            ['yield',       '<?= $__blade->yieldSection(',             ') ?>'],
            ['extends',     '<?php $__blade->startLayout(',             '); ?>'],
            ['push',        '<?php $__blade->startPush(',              '); ?>'],
            ['prepend',     '<?php $__blade->startPrepend(',           '); ?>'],
            ['stack',       '<?= $__blade->yieldPushContent(',          ') ?>'],
            ['env',         '<?php if (env(\'APP_ENV\') === ',          '): ?>'],
            ['method',      '<input type="hidden" name="_method" value="<?= htmlspecialchars(', ', ENT_QUOTES, \'UTF-8\') ?>">'],
        ];

        foreach ($balanced as [$directive, $prefix, $suffix]) {
            $content = $this->compileBalanced($content, $directive, $prefix, $suffix);
        }

        // @foreach 单独编译：注入 $loop 元信息并保存/恢复父级 $loop。
        // 此前只是裸 `foreach (...)`，文档承诺的 $loop->index 等全部不可用。
        $content = $this->compileForeach($content);

        $statements = [
            '@endsection(?!\w)'              => '<?php $__blade->endSection(); ?>',
            '@csrf(?:\(\s*\))?(?!\w)'       => '<input type="hidden" name="_token" value="<?= htmlspecialchars(\core\Session::token(), ENT_QUOTES, \'UTF-8\') ?>">',
            '@php(?!\w)'                   => '<?php ',
            '@endphp(?!\w)'                => '?>',
            '@else(?!\w)'                  => '<?php else: ?>',
            '@endif(?!\w)'                 => '<?php endif; ?>',
            '@endunless(?!\w)'             => '<?php endif; ?>',
            '@endforeach(?!\w)'            => '<?php endforeach; ?>',
            '@endfor(?!\w)'                => '<?php endfor; ?>',
            '@endwhile(?!\w)'              => '<?php endwhile; ?>',
            '@endisset(?!\w)'              => '<?php endif; ?>',
            '@endempty(?!\w)'              => '<?php endif; ?>',
            '@break(?!\w)'                 => '<?php break; ?>',
            '@default(?!\w)'               => '<?php default: ?>',
            '@endswitch(?!\w)'             => '<?php endswitch; ?>',
            '@continue(?!\w)'              => '<?php continue; ?>',
            '@verbatim(?!\w)'              => '',
            '@endverbatim(?!\w)'           => '',
            '@endpush(?!\w)'               => '<?php $__blade->endPush(); ?>',
            '@endprepend(?!\w)'            => '<?php $__blade->endPrepend(); ?>',
            '@production(?!\w)'            => '<?php if (env(\'APP_ENV\') === \'production\'): ?>',
            '@endproduction(?!\w)'         => '<?php endif; ?>',
            '@endenv(?!\w)'                => '<?php endif; ?>',
        ];

        foreach ($statements as $pattern => $replacement) {
            $content = (string) preg_replace('/' . $pattern . '/', $replacement, $content);
        }

        return $content;
    }

    /**
     * 编译 @foreach 并注入 $loop 元信息
     *
     * 编译产物保持原生 foreach 语义，仅额外维护 `$loop`：
     *
     * ```php
     * <?php $__loopPrev1 = $loop ?? null; $__loopIter1 = $items;
     *       $__loopCnt1 = is_array($__loopIter1) ? count($__loopIter1) : null; $__loopIdx1 = 0;
     *       foreach ($__loopIter1 as $item):
     *         $loop = new \view\Loop($__loopCnt1, $__loopIdx1, 1, $__loopPrev1); ?>
     *   ...body...
     * <?php $__loopIdx1++; endforeach; $loop = $__loopPrev1; unset(...); ?>
     * ```
     *
     * 通过递归配对 `@endforeach` 支持嵌套循环：每层使用独立的变量名，
     * 内层结束后恢复外层 `$loop`，因此 `$loop->parent` 可用。
     *
     * @param string $content 模板内容
     * @return string 编译后的内容
     */
    private function compileForeach(string $content, ?int &$counter = null): string
    {
        // 计数器跨递归共享：嵌套 @foreach 必须使用不同的临时变量名，
        // 否则内层会覆盖外层的 $loopPrev/$loopIter（实测嵌套循环读到父级 $loop 对象）
        if ($counter === null) {
            $counter = 0;
        }
        $result = '';
        $offset = 0;
        $len = strlen($content);

        while (preg_match('/@foreach(?!\w)/', $content, $m, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $start = (int) $m[0][1];
            $result .= substr($content, $offset, $start - $offset);

            // 定位括号起点
            $parenOpen = $start + strlen($m[0][0]);
            while ($parenOpen < $len && ctype_space($content[$parenOpen])) {
                $parenOpen++;
            }
            if (($content[$parenOpen] ?? '') !== '(') {
                // 不是标准写法，原样输出该 token 并继续
                $result .= substr($content, $start, $parenOpen - $start);
                $offset = $parenOpen;
                continue;
            }

            $parenClose = $this->findMatchingParen($content, $parenOpen);
            if ($parenClose === null) {
                $result .= substr($content, $start);
                return $result;
            }

            $expr = trim(substr($content, $parenOpen + 1, $parenClose - $parenOpen - 1));
            $afterOpen = $parenClose + 1;

            $bodyEnd = $this->findMatchingEndforeach($content, $afterOpen);
            if ($bodyEnd === null) {
                $result .= substr($content, $start);
                return $result;
            }
            [$bodyEndPos, $bodyEndLen] = $bodyEnd;

            $body = substr($content, $afterOpen, $bodyEndPos - $afterOpen);
            // 递归编译 body，保证嵌套 @foreach 各自注入 $loop
            $bodyCompiled = $this->compileForeach($body, $counter);

            // 只增强标准 `$items as $key => $value` / `$items as $value`
            if (!preg_match('/^(.+?)\s+as\s+(?:\$([a-zA-Z_]\w*)\s*=>\s*)?\$([a-zA-Z_]\w*)$/s', $expr, $parts)) {
                $result .= '<?php foreach (' . $expr . '): ?>' . $bodyCompiled . '<?php endforeach; ?>';
                $offset = $bodyEndPos + $bodyEndLen;
                continue;
            }

            $iterable = $parts[1];
            $keyVar = $parts[2] ?? '';
            $valueVar = $parts[3];
            $n = $counter++;
            $iterVar = "__loopIter{$n}";
            $idxVar = "__loopIdx{$n}";
            $cntVar = "__loopCnt{$n}";
            $prevVar = "__loopPrev{$n}";

            $asClause = $keyVar !== ''
                ? "\${$keyVar} => \${$valueVar}"
                : "\${$valueVar}";

            // 数组可直接 count()；其他 Traversable 无法预知总数，count=null（last 恒 false）
            // 初始化放在独立块，保证原生 `<?php foreach (` 形态保留（测试/文档均依赖该形态）
            $open = '<?php '
                . "\${$prevVar} = \$loop ?? null; "
                . "\${$iterVar} = ({$iterable}); "
                . "\${$cntVar} = is_array(\${$iterVar}) ? count(\${$iterVar}) : null; "
                . "\${$idxVar} = 0; ?>"
                . "<?php foreach (\${$iterVar} as {$asClause}): "
                . "\$loop = new \\view\\Loop(\${$cntVar}, \${$idxVar}, \${$prevVar} === null ? 1 : 2, \${$prevVar}); ?>";
            $close = '<?php '
                . "\${$idxVar}++; "
                . "endforeach; "
                . "\$loop = \${$prevVar}; "
                . "unset(\${$prevVar}, \${$iterVar}, \${$cntVar}, \${$idxVar}); ?>";

            $result .= $open . $bodyCompiled . $close;
            $offset = $bodyEndPos + $bodyEndLen;
        }

        $result .= substr($content, $offset);
        return $result;
    }

    /**
     * 从指定 '(' 位置找到配对的 ')'（跳过引号内的括号与转义）
     *
     * @param string $content 内容
     * @param int $openPos '(' 的字节位置
     * @return int|null ')' 的位置；不闭合时返回 null
     */
    private function findMatchingParen(string $content, int $openPos): ?int
    {
        $len = strlen($content);
        $depth = 0;
        $quote = null;

        for ($i = $openPos; $i < $len; $i++) {
            $ch = $content[$i];
            if ($quote !== null) {
                if ($ch === '\\') {
                    $i++;
                    continue;
                }
                if ($ch === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
                continue;
            }
            if ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }
        }

        return null;
    }

    /**
     * 从 @foreach 之后找到配对的 @endforeach（感知嵌套）
     *
     * @param string $content 内容
     * @param int $fromPos 搜索起点（@foreach(...) 之后）
     * @return array{0: int, 1: int}|null [位置, token 长度]
     */
    private function findMatchingEndforeach(string $content, int $fromPos): ?array
    {
        $depth = 0;
        $offset = $fromPos;

        while (preg_match('/@(foreach|endforeach)(?!\w)/', $content, $m, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $pos = (int) $m[0][1];
            $token = $m[1][0];
            $len = strlen($m[0][0]);

            if ($token === 'foreach') {
                $depth++;
            } else {
                if ($depth === 0) {
                    return [$pos, $len];
                }
                $depth--;
            }
            $offset = $pos + $len;
        }

        return null;
    }

    /**
     * 编译带平衡括号的指令
     *
     * 使用递归正则匹配成对括号，避免 @if($a && ($b || $c)) 等嵌套表达式被截断。
     *
     * @param string $content 模板内容
     * @param string $directive 指令名
     * @param string $prefix 参数前的前缀
     * @param string $suffix 参数后的后缀
     * @return string 编译后的内容
     */
    private function compileBalanced(string $content, string $directive, string $prefix, string $suffix): string
    {
        // 允许 `@if($x)` 与 `@if ($x)` 两种写法（后者是 Blade/Laravel 的惯用形式）。
        //
        // 注意：不要在此追加 (?!\w) 后向断言。参数部分使用了 possessive 量词 *+，
        // 一旦匹配失败就不允许回溯，追加断言会让 `@if ($x)` 这类写法整体失配
        // （实测 plus_both 变体无法编译，而仅加 \s* 的 plus_ws 正常）。
        // 指令名误匹配（如 @iffy）由 compileDirectives / 词形完整名约束规避。
        return (string) preg_replace_callback(
            '/@' . preg_quote($directive, '/') . '\s*\(((?:[^()]++|\((?1)\))*+)\)/s',
            fn ($m) => $prefix . $m[1] . $suffix,
            $content
        );
    }

    /**
     * 按顶层逗号分割平衡括号内的参数
     *
     * 支持参数内部包含圆括号、方括号、花括号以及引号字符串。
     *
     * @param string $args 参数字符串
     * @return array 分割后的参数数组
     */
    private function splitBalancedArgs(string $args): array
    {
        $parts = [];
        $current = '';
        $depth = 0;
        $len = strlen($args);
        $inQuote = null;

        for ($i = 0; $i < $len; $i++) {
            $ch = $args[$i];
            if ($inQuote !== null) {
                $current .= $ch;
                if ($ch === $inQuote && ($i === 0 || $args[$i - 1] !== '\\')) {
                    $inQuote = null;
                }
                continue;
            }
            if ($ch === '"' || $ch === "'") {
                $current .= $ch;
                $inQuote = $ch;
                continue;
            }
            if ($ch === '(' || $ch === '[' || $ch === '{') {
                $depth++;
                $current .= $ch;
                continue;
            }
            if ($ch === ')' || $ch === ']' || $ch === '}') {
                $depth--;
                $current .= $ch;
                continue;
            }
            if ($ch === ',' && $depth === 0) {
                $parts[] = trim($current);
                $current = '';
                continue;
            }
            $current .= $ch;
        }

        $trimmed = trim($current);
        if ($trimmed !== '' || !empty($parts)) {
            $parts[] = $trimmed;
        }

        return $parts;
    }

    /**
     * 编译自定义指令
     *
     * @param string $content 模板内容
     * @return string 编译后的内容
     */
    private function compileDirectives(string $content): string
    {
        $content = (string) preg_replace_callback(
            '/@(\w+)\s*\(((?:[^()]++|\((?2)\))*)\)/',
            function ($match) {
                $name = $match[1];
                if (isset(self::$directives[$name])) {
                    $handler = self::$directives[$name];
                    $result = $handler($match[2]);
                    return '<?php ' . $result . ' ?>';
                }
                return $match[0];
            },
            $content
        );
        return $content;
    }

    /**
     * 编译 include 语句
     *
     * @param string $content 模板内容
     * @return string 编译后的内容
     */
    private function compileIncludes(string $content): string
    {
        $counter = 0;
        return (string) preg_replace_callback(
            '/@include\(((?:[^()]++|\((?1)\))*)\)/',
            function ($match) use (&$counter) {
                $suffix = $counter++;
                $parts = $this->splitBalancedArgs($match[1]);
                $view = trim($parts[0] ?? '', "'\"");
                $vars = $parts[1] ?? '[]';

                $sourcePath = $this->templatePath . $view . '.blade.php';

                // 防止路径遍历：验证 include 路径在模板目录内
                $realIncludeDir = realpath(dirname($sourcePath));
                $realTemplateDir = realpath($this->templatePath);
                if ($realIncludeDir === false || $realTemplateDir === false
                    || $realIncludeDir !== $realTemplateDir
                    && !str_starts_with($realIncludeDir, $realTemplateDir . DIRECTORY_SEPARATOR)) {
                    trigger_error("Blade: Include path traversal detected: {$view}", E_USER_WARNING);
                    return '';
                }

                // 运行时解析 include，确保子模板修改后能触发重编译
                // 使用唯一变量名，防止嵌套 include 时保存的状态被内层覆盖。
                //
                // extract 必须用 EXTR_OVERWRITE：父作用域已存在同名变量时，
                // EXTR_SKIP 会静默丢弃 @include 传入的值
                // （实测 @include('row', ['name'=>'OVERRIDE']) 在父模板已有
                //   $name 时渲染出父模板的值，文档承诺的「覆盖」语义失效）。
                // include 结束后恢复父作用域，避免污染后续模板代码。
                return '<?php $__prevSections_' . $suffix . ' = $__blade->getSections(); $__prevStack_' . $suffix . ' = $__blade->getStack(); '
                     . 'if ($__inc_' . $suffix . ' = $__blade->resolveInclude(\'' . addslashes($view) . '\')) { '
                     . '$__incKeys_' . $suffix . ' = array_keys(' . $vars . '); '
                     . '$__incPrev_' . $suffix . ' = []; $__incFresh_' . $suffix . ' = []; '
                     . '$__incDefined_' . $suffix . ' = get_defined_vars(); '
                     . 'foreach ($__incKeys_' . $suffix . ' as $__incK' . $suffix . ') { '
                     . 'if (array_key_exists($__incK' . $suffix . ', $__incDefined_' . $suffix . ')) { '
                     . '$__incPrev_' . $suffix . '[$__incK' . $suffix . '] = $$__incK' . $suffix . '; '
                     . '} else { $__incFresh_' . $suffix . '[] = $__incK' . $suffix . '; } '
                     . '} '
                     . 'extract(' . $vars . ', EXTR_OVERWRITE); '
                     . 'require $__inc_' . $suffix . '; '
                     . 'foreach ($__incPrev_' . $suffix . ' as $__incK' . $suffix . ' => $__incV' . $suffix . ') { $$__incK' . $suffix . ' = $__incV' . $suffix . '; } '
                     . 'foreach ($__incFresh_' . $suffix . ' as $__incK' . $suffix . ') { unset($$__incK' . $suffix . '); } '
                     . '} '
                     . '$__blade->restoreState($__prevSections_' . $suffix . ', $__prevStack_' . $suffix . '); ?>';
            },
            $content
        );
    }

    /**
     * 编译 each 语句
     *
     * @param string $content 模板内容
     * @return string 编译后的内容
     */
    private function compileEach(string $content): string
    {
        return (string) preg_replace_callback(
            '/@each\(((?:[^()]++|\((?1)\))*)\)/',
            function ($match) {
                $parts = $this->splitBalancedArgs($match[1]);
                if (count($parts) < 3) {
                    return $match[0];
                }
                $view = trim($parts[0], "'\"");
                $items = $parts[1];
                $var = trim($parts[2], "'\"");
                // 循环变量用完即恢复/清理：此前 foreach 直接写在父作用域，
                // @each 结束后 $row 泄漏到父模板（实测 isset($row) 为 true），
                // 覆盖父模板同名变量。与 @include 的作用域隔离语义对齐。
                return '<?php $__eachPrev = array_key_exists(\'' . addslashes($var) . '\', get_defined_vars()) ? $' . $var . ' : null; '
                     . '$__eachHad = array_key_exists(\'' . addslashes($var) . '\', get_defined_vars()); '
                     . 'foreach ((array)(' . $items . ') as $__key => $' . $var . '): ?>'
                     . '<?php $__inc_each = $__blade->resolveInclude(\'' . addslashes($view) . '\'); if ($__inc_each) { require $__inc_each; } ?>'
                     . '<?php endforeach; '
                     . 'if ($__eachHad) { $' . $var . ' = $__eachPrev; } else { unset($' . $var . '); } '
                     . 'unset($__eachPrev, $__eachHad, $__inc_each, $__key); ?>';
            },
            $content
        );
    }

    /**
     * 获取缓存文件路径
     * 
     * @param string $template 模板名
     * @return string 缓存文件路径
     */
    private function getCachePath(string $template): string
    {
        return $this->cachePath . hash('sha256', $template) . '.php';
    }

    /**
     * 检查缓存是否过期
     * 
     * @param string $template 模板名
     * @param string $cacheFile 缓存文件路径
     * @return bool 是否新鲜
     */
    private function isCacheFresh(string $template, string $cacheFile): bool
    {
        $sourcePath = $this->templatePath . $template . '.blade.php';
        if (!file_exists($cacheFile) || !file_exists($sourcePath)) {
            return false;
        }
        $cacheMtime = filemtime($cacheFile);
        $sourceMtime = filemtime($sourcePath);
        if ($cacheMtime === false || $sourceMtime === false) {
            return false;
        }
        return $cacheMtime >= $sourceMtime;
    }

    // ─── 模板继承辅助 ───

    public function startLayout(string $layout): void
    {
        $this->sections['__layout'] = $layout;
    }

    /**
     * 开始区块
     *
     * 支持两种写法：
     *   @section('title') ... @endsection      —— 典型块形式（开缓冲区）
     *   @section('title', '首页')              —— 内联形式（立即写值，不开缓冲区）
     *
     * 此前只声明了单个 $name 参数，文档承诺的内联形式
     * `@section('title', '首页')` 会把第二个参数静默丢弃并遗留一个未关闭的输出缓冲区
     * （实测 @yield('title') 为空且 ob 层级 +1）。
     *
     * @param string $name 区块名
     * @param string|null $value 内联内容；为 null 时进入块模式
     */
    public function startSection(string $name, ?string $value = null): void
    {
        if ($value !== null) {
            // 内联形式：与 Laravel 一致，直接定义内容，不进入缓冲区
            $this->sections[$name] = $value;
            return;
        }
        $this->stack[] = $name;
        ob_start();
    }

    public function endSection(): void
    {
        if (empty($this->stack)) {
            return;
        }
        $content = ob_get_clean();
        if ($content === false) {
            $content = '';
        }
        $name = array_pop($this->stack);
        if ($name === null) {
            return;
        }
        if (!isset($this->sections[$name])) {
            $this->sections[$name] = '';
        }
        $this->sections[$name] .= $content;
    }

    public function yieldSection(string $name, string $default = ''): string
    {
        return $this->sections[$name] ?? $default;
    }

    public function startPush(string $name): void
    {
        $this->stack[] = 'push:' . $name;
        ob_start();
    }

    public function endPush(): void
    {
        if (empty($this->stack)) {
            return;
        }
        $content = ob_get_clean();
        if ($content === false) {
            $content = '';
        }
        $name = array_pop($this->stack);
        if ($name === null) {
            return;
        }
        $name = substr($name, 5);
        if (!isset($this->pushStack[$name])) {
            $this->pushStack[$name] = [];
        }
        $this->pushStack[$name][] = $content;
    }

    public function startPrepend(string $name): void
    {
        $this->stack[] = 'prepend:' . $name;
        ob_start();
    }

    public function endPrepend(): void
    {
        if (empty($this->stack)) {
            return;
        }
        $content = ob_get_clean();
        if ($content === false) {
            $content = '';
        }
        $name = array_pop($this->stack);
        if ($name === null) {
            return;
        }
        $name = substr($name, 8);
        if (!isset($this->prependStack[$name])) {
            $this->prependStack[$name] = [];
        }
        array_unshift($this->prependStack[$name], $content);
    }

    public function yieldPushContent(string $name, string $default = ''): string
    {
        $prepend = $this->prependStack[$name] ?? [];
        $push = $this->pushStack[$name] ?? [];
        $all = array_merge($prepend, $push);
        return empty($all) ? $default : implode('', $all);
    }

    public function includeView(string $view): void
    {
        $prevSections = $this->sections;
        $prevStack = $this->stack;
        try {
            echo $this->renderTemplate($view, []);
        } finally {
            $this->sections = $prevSections;
            $this->stack = $prevStack;
        }
    }

    /**
     * 运行时解析 include 模板，检查缓存新鲜度并按需重编译
     */
    public function resolveInclude(string $view): string
    {
        $cacheFile = $this->getCachePath($view);
        if (!$this->isCacheFresh($view, $cacheFile)) {
            $this->compile($view, $cacheFile);
        }
        if (!file_exists($cacheFile)) {
            return '';
        }
        $realCachePath = realpath(dirname($cacheFile));
        $expectedCacheDir = realpath($this->cachePath);
        if ($realCachePath === false || $expectedCacheDir === false || !str_starts_with($realCachePath, $expectedCacheDir)) {
            return '';
        }
        return $cacheFile;
    }

    public function clear(): void
    {
        $this->sections = [];
        $this->stack = [];
    }

    public function getSections(): array
    {
        return $this->sections;
    }

    public function getStack(): array
    {
        return $this->stack;
    }

    public function restoreState(array $sections, array $stack): void
    {
        $this->sections = $sections;
        $this->stack = $stack;
    }
}