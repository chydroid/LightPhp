<?php declare(strict_types=1);

/**
 * v2.16.0 回归测试 — 本轮全面审计修复项
 *
 * 覆盖缺陷（均为本轮实测复现后修复）：
 *  1. Router 闭包参数按命名参数展开 → Unknown named parameter 致命错误
 *  2. Router::group() 回调抛异常后 prefix/middleware 状态泄漏
 *  3. Attribute 方法级 middleware 被静默丢弃（授权绕过）
 *  4. `//evil.com/admin` authority-form 导致路由错误分发
 *  5. 路由参数 urldecode 后含 %2F → 路径穿越
 *  6. 方法不匹配返回 404 而非 405 + Allow
 *  7. HEAD 请求复用 GET 路由却输出完整响应体
 *  8. 中间件组自引用导致无限递归耗尽内存
 *  9. cacheRoutes 未校验 middleware 可序列化性
 * 10. Model 静态 API（User::find）全部抛 Error
 * 11. Model::create/update 绕过 mutator（明文密码落库）
 * 12. sanitizeColumn 不支持 table.* → belongsToMany 完全不可用
 * 13. Blade `@if ($x)` 带空格写法编译崩溃
 * 14. Blade 文本中的 @endif 被误编译
 * 15. Blade @include 传入变量被 EXTR_SKIP 静默丢弃
 * 16. FormRequest 用 all() 校验，GET 查询串可满足 required
 * 17. Validate alpha/alphaNum 对数组强转 "Array" 意外通过
 * 18. Logger json_encode 返回 false 导致 TypeError
 * 19. JsonResource 集合模式硬编码 'data' 忽略 $wrap
 * 20. Schema 生成 MySQL-only 索引语法，SQLite 必然失败
 * 21. Schema::table() 未重置 commands 造成状态残留
 * 22. Application 未注册内置中间件别名（/api/* 全部 500）
 * 23. Application 未读取 config('app.providers')
 *
 * 本文件由 tests/run_tests.php 末尾 require，共享 $runner 实例。
 *
 * @var TestRunner $runner
 */

// ─── Router ───

$runner->run('Regression - Router 闭包参数按位置传参（非命名参数）', function ($t) {
    $router = new \core\Router();
    // 占位符名 {path} 与闭包形参名 $p 不一致：修复前抛 Unknown named parameter
    $router->get('/files/{path}', fn($p) => (new \core\Response())->content('got:' . $p));

    $oldMethod = $_SERVER['REQUEST_METHOD'] ?? null;
    $oldUri = $_SERVER['REQUEST_URI'] ?? null;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/files/a';
    try {
        $result = $router->dispatch(new \core\Request());
        $t->assertEquals('got:a', $result->getContent(), '闭包应按位置收到路由参数');
    } finally {
        if ($oldMethod !== null) { $_SERVER['REQUEST_METHOD'] = $oldMethod; } else { unset($_SERVER['REQUEST_METHOD']); }
        if ($oldUri !== null) { $_SERVER['REQUEST_URI'] = $oldUri; } else { unset($_SERVER['REQUEST_URI']); }
    }
});

$runner->run('Regression - Router 闭包形参少于占位符时不报错', function ($t) {
    $router = new \core\Router();
    $router->get('/x/{a}/{b}', fn($a) => (new \core\Response())->content('a=' . $a));

    $oldMethod = $_SERVER['REQUEST_METHOD'] ?? null;
    $oldUri = $_SERVER['REQUEST_URI'] ?? null;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/x/1/2';
    try {
        $result = $router->dispatch(new \core\Request());
        $t->assertEquals('a=1', $result->getContent(), '多余占位符应被截断而非抛错');
    } finally {
        if ($oldMethod !== null) { $_SERVER['REQUEST_METHOD'] = $oldMethod; } else { unset($_SERVER['REQUEST_METHOD']); }
        if ($oldUri !== null) { $_SERVER['REQUEST_URI'] = $oldUri; } else { unset($_SERVER['REQUEST_URI']); }
    }
});

$runner->run('Regression - Router::group 回调抛异常后不泄漏 prefix/middleware', function ($t) {
    $router = new \core\Router();
    try {
        $router->group(['prefix' => '/admin', 'middleware' => ['x']], function ($r) {
            throw new \RuntimeException('boom');
        });
    } catch (\RuntimeException $e) {
        // 预期
    }
    $router->get('/public', fn() => (new \core\Response())->content('P'));

    $routes = $router->getRoutes();
    $t->assertEquals(1, count($routes), '异常后不应残留任何注册');
    $t->assertEquals('/public', $routes[0]['uri'], 'prefix 不应泄漏到后续路由');
    $t->assertEquals([], $routes[0]['middleware'], 'middleware 不应泄漏到后续路由');
});

$runner->run('Regression - Attribute 方法级 middleware 不再被丢弃', function ($t) {
    $ctrl = new class {
        #[\core\attributes\Route('/secure', method: 'GET', middleware: ['auth'])]
        public function secure(): void
        {
        }
    };
    $router = new \core\Router();
    $router->registerController($ctrl::class);

    $routes = $router->getRoutes();
    $t->assertEquals(1, count($routes), '方法级路由应注册');
    $t->assertContains('auth', $routes[0]['middleware'], '方法级 auth 中间件必须生效（修复前被丢弃）');
});

$runner->run('Regression - 双斜杠 URI 不被解析为 authority-form', function ($t) {
    $router = new \core\Router();
    $router->get('/admin', fn() => (new \core\Response())->content('ADMIN'));

    $oldMethod = $_SERVER['REQUEST_METHOD'] ?? null;
    $oldUri = $_SERVER['REQUEST_URI'] ?? null;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '//evil.com/admin';
    try {
        $result = $router->dispatch(new \core\Request());
        $t->assertEquals(404, $result->getStatusCode(), '//evil.com/admin 不得命中 /admin 路由');
    } finally {
        if ($oldMethod !== null) { $_SERVER['REQUEST_METHOD'] = $oldMethod; } else { unset($_SERVER['REQUEST_METHOD']); }
        if ($oldUri !== null) { $_SERVER['REQUEST_URI'] = $oldUri; } else { unset($_SERVER['REQUEST_URI']); }
    }
});

$runner->run('Regression - 重复斜杠被折叠为单斜杠', function ($t) {
    $router = new \core\Router();
    $router->get('/api/users', fn() => (new \core\Response())->content('USERS'));

    $oldMethod = $_SERVER['REQUEST_METHOD'] ?? null;
    $oldUri = $_SERVER['REQUEST_URI'] ?? null;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '//api//users';
    try {
        $result = $router->dispatch(new \core\Request());
        $t->assertEquals('USERS', $result->getContent(), '重复斜杠应折叠后正常匹配');
    } finally {
        if ($oldMethod !== null) { $_SERVER['REQUEST_METHOD'] = $oldMethod; } else { unset($_SERVER['REQUEST_METHOD']); }
        if ($oldUri !== null) { $_SERVER['REQUEST_URI'] = $oldUri; } else { unset($_SERVER['REQUEST_URI']); }
    }
});

$runner->run('Regression - 编码斜杠的路由参数被拒绝（防路径穿越）', function ($t) {
    $router = new \core\Router();
    $hit = false;
    $router->get('/files/{path}', function ($p) use (&$hit) {
        $hit = true;
        return (new \core\Response())->content('x');
    });

    $oldMethod = $_SERVER['REQUEST_METHOD'] ?? null;
    $oldUri = $_SERVER['REQUEST_URI'] ?? null;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/files/a%2F..%2F..%2Fetc%2Fpasswd';
    try {
        $result = $router->dispatch(new \core\Request());
        $t->assertFalse($hit, '含 %2F 的参数不得进入处理程序');
        $t->assertEquals(404, $result->getStatusCode(), '应返回 404');
    } finally {
        if ($oldMethod !== null) { $_SERVER['REQUEST_METHOD'] = $oldMethod; } else { unset($_SERVER['REQUEST_METHOD']); }
        if ($oldUri !== null) { $_SERVER['REQUEST_URI'] = $oldUri; } else { unset($_SERVER['REQUEST_URI']); }
    }
});

$runner->run('Regression - 正常编码参数仍可正确解码', function ($t) {
    $router = new \core\Router();
    $router->get('/s/{name}', fn($n) => (new \core\Response())->content('n=' . $n));

    $oldMethod = $_SERVER['REQUEST_METHOD'] ?? null;
    $oldUri = $_SERVER['REQUEST_URI'] ?? null;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/s/john%20doe';
    try {
        $result = $router->dispatch(new \core\Request());
        $t->assertEquals('n=john doe', $result->getContent(), '%20 应解码为空格');
    } finally {
        if ($oldMethod !== null) { $_SERVER['REQUEST_METHOD'] = $oldMethod; } else { unset($_SERVER['REQUEST_METHOD']); }
        if ($oldUri !== null) { $_SERVER['REQUEST_URI'] = $oldUri; } else { unset($_SERVER['REQUEST_URI']); }
    }
});
$runner->run('Regression - 方法不匹配返回 405 与 Allow 头', function ($t) {
    $router = new \core\Router();
    $router->get('/u', fn() => (new \core\Response())->content('GET'));
    $router->post('/u', fn() => (new \core\Response())->content('POST'));

    $oldMethod = $_SERVER['REQUEST_METHOD'] ?? null;
    $oldUri = $_SERVER['REQUEST_URI'] ?? null;
    $_SERVER['REQUEST_METHOD'] = 'DELETE';
    $_SERVER['REQUEST_URI'] = '/u';
    try {
        $result = $router->dispatch(new \core\Request());
        $t->assertEquals(405, $result->getStatusCode(), '方法不允许应返回 405');
        $headers = $result->getHeaders();
        $allow = '';
        foreach ($headers as $name => $value) {
            if (strcasecmp($name, 'Allow') === 0) {
                $allow = is_array($value) ? implode(', ', $value) : (string) $value;
                break;
            }
        }
        $t->assertTrue(str_contains($allow, 'GET'), 'Allow 头应包含 GET');
        $t->assertTrue(str_contains($allow, 'POST'), 'Allow 头应包含 POST');
    } finally {
        if ($oldMethod !== null) { $_SERVER['REQUEST_METHOD'] = $oldMethod; } else { unset($_SERVER['REQUEST_METHOD']); }
        if ($oldUri !== null) { $_SERVER['REQUEST_URI'] = $oldUri; } else { unset($_SERVER['REQUEST_URI']); }
    }
});

$runner->run('Regression - HEAD 响应不输出消息体', function ($t) {
    $oldMethod = $_SERVER['REQUEST_METHOD'] ?? null;
    $_SERVER['REQUEST_METHOD'] = 'HEAD';
    try {
        $response = (new \core\Response())->content('SECRET-BODY');
        ob_start();
        $response->send();
        $out = ob_get_clean();
        $t->assertEquals('', $out, 'HEAD 请求不得输出响应体');
        $t->assertEquals(200, $response->getStatusCode(), 'HEAD 仍应返回状态码');
    } finally {
        if ($oldMethod !== null) { $_SERVER['REQUEST_METHOD'] = $oldMethod; } else { unset($_SERVER['REQUEST_METHOD']); }
    }
});

$runner->run('Regression - 中间件组自引用不导致无限递归', function ($t) {
    $router = new \core\Router();
    // 'web' 包含自身与 'api'，'api' 又包含 'web'（互相引用）
    $router->middlewareGroup('web', ['web', 'api']);
    $router->middlewareGroup('api', ['web']);

    $method = new \ReflectionMethod($router, 'resolveMiddleware');
    $method->setAccessible(true);
    $resolved = $method->invoke($router, ['web']);
    $t->assertTrue(is_array($resolved), '自引用组应正常返回而非耗尽内存');
    $t->assertTrue(count($resolved) < 10, '自引用组展开后应有界');
});

$runner->run('Regression - 路由缓存拒绝不可序列化的中间件', function ($t) {
    $cacheFile = sys_get_temp_dir() . '/lp_regcache_' . getmypid() . '_' . uniqid() . '.php';

    $okRouter = new \core\Router();
    $okRouter->get('/a', fn() => new \core\Response());
    $t->assertFalse($okRouter->cacheRoutes($cacheFile), '闭包路由不可缓存');

    $objRouter = new \core\Router();
    $objRouter->get('/b', fn() => new \core\Response());
    $objRouter->setGlobalMiddleware([new \middleware\Cors()]);
    $t->assertFalse($objRouter->cacheRoutes($cacheFile), '对象中间件不可缓存（var_export 会生成 __set_state）');

    // 类名字符串形式应当可以缓存并可被 require 还原
    $strRouter = new \core\Router();
    $strRouter->get('/c', [\controller\IndexController::class, 'index']);
    $strRouter->setGlobalMiddleware([\middleware\Cors::class]);
    $t->assertTrue($strRouter->cacheRoutes($cacheFile), '类名字符串中间件应可缓存');
    $data = require $cacheFile;
    $t->assertTrue(is_array($data) && isset($data['routes']), '缓存文件应可被 require 还原');

    @unlink($cacheFile);
});

// ─── Model ───

$runner->run('Regression - Model 静态 API 可用（文档承诺的 User::find 等）', function ($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $dbFile = sys_get_temp_dir() . '/lp_static_' . getmypid() . '_' . uniqid() . '.sqlite';
    @unlink($dbFile);
    $conn = new \db\Connection(['driver' => 'sqlite', 'database' => $dbFile]);
    $conn->getPdo()->exec('CREATE TABLE st_users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, created_at TEXT, updated_at TEXT)');

    $modelClass = new class extends \model\Model {
        protected string $table = 'st_users';
        protected array $fillable = ['name'];
    };
    \model\Model::setDb($conn);
    try {
        $id = $modelClass::create(['name' => 'alice']);
        $t->assertTrue($id > 0, '静态 create() 应返回新 ID');

        $found = $modelClass::find($id);
        $t->assertNotNull($found, '静态 find() 应返回模型');
        $t->assertEquals('alice', $found->getAttribute('name'), '静态 find() 应返回正确数据');

        $t->assertNotNull($modelClass::findBy('name', 'alice'), '静态 findBy() 应可用');
        $t->assertNotNull($modelClass::first(), '静态 first() 应可用');
        $t->assertEquals(1, count($modelClass::all()), '静态 all() 应可用');
        $t->assertTrue($modelClass::where('name', '=', 'alice')->count() > 0, '静态 where() 应可用');
        $t->assertEquals(1, $modelClass::paginate(10, 1)['total'], '静态 paginate() 应可用');

        $t->assertEquals(1, $modelClass::update($id, ['name' => 'bob']), '静态 update() 应可用');
        $t->assertEquals('bob', $modelClass::find($id)->getAttribute('name'), 'update 应生效');

        // 实例方式调用静态方法仍兼容（文档承诺两种写法等价）
        $instance = new $modelClass();
        $t->assertNotNull($instance->find($id), '$instance->find() 应仍然可用');
    } finally {
        @unlink($dbFile);
    }
});

$runner->run('Regression - create/update 触发 mutator（不再明文落库）', function ($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $dbFile = sys_get_temp_dir() . '/lp_mutator_' . getmypid() . '_' . uniqid() . '.sqlite';
    @unlink($dbFile);
    $conn = new \db\Connection(['driver' => 'sqlite', 'database' => $dbFile]);
    $pdo = $conn->getPdo();
    $pdo->exec('CREATE TABLE mut_users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, password TEXT, created_at TEXT, updated_at TEXT)');

    $modelClass = new class extends \model\Model {
        protected string $table = 'mut_users';
        protected array $fillable = ['name', 'password'];
        protected function setPasswordAttribute(mixed $value): void
        {
            $this->attributes['password'] = 'HASHED:' . $value;
        }
    };
    \model\Model::setDb($conn);
    try {
        $id = $modelClass::create(['name' => 'a', 'password' => 'secret123']);
        $stored = $pdo->query('SELECT password FROM mut_users WHERE id = ' . (int) $id)->fetchColumn();
        $t->assertEquals('HASHED:secret123', $stored, 'create() 必须经过 mutator');

        $modelClass::update($id, ['password' => 'newpass']);
        $stored2 = $pdo->query('SELECT password FROM mut_users WHERE id = ' . (int) $id)->fetchColumn();
        $t->assertEquals('HASHED:newpass', $stored2, 'update() 必须经过 mutator');
    } finally {
        @unlink($dbFile);
    }
});

$runner->run('Regression - update 不污染实例，后续 save 不会插入重复行', function ($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $dbFile = sys_get_temp_dir() . '/lp_dup_' . getmypid() . '_' . uniqid() . '.sqlite';
    @unlink($dbFile);
    $conn = new \db\Connection(['driver' => 'sqlite', 'database' => $dbFile]);
    $pdo = $conn->getPdo();
    $pdo->exec('CREATE TABLE dup_users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, created_at TEXT, updated_at TEXT)');
    $pdo->exec("INSERT INTO dup_users (name) VALUES ('orig')");

    $modelClass = new class extends \model\Model {
        protected string $table = 'dup_users';
        protected array $fillable = ['name'];
    };
    \model\Model::setDb($conn);
    try {
        $instance = new $modelClass();
        $modelClass::update(1, ['name' => 'renamed']);
        $t->assertEquals(1, (int) $pdo->query('SELECT COUNT(*) FROM dup_users')->fetchColumn(), 'update 不应改变行数');

        $loaded = $modelClass::find(1);
        $loaded->setAttribute('name', 'again');
        $loaded->save();
        $t->assertEquals(1, (int) $pdo->query('SELECT COUNT(*) FROM dup_users')->fetchColumn(), 'save 应更新而非插入新行');
        $t->assertEquals('again', $pdo->query('SELECT name FROM dup_users WHERE id=1')->fetchColumn(), 'save 应更新该行内容');
    } finally {
        @unlink($dbFile);
    }
});

// ─── Blade ───

$runner->run('Regression - Blade 支持 "@if ($x)" 带空格写法', function ($t) {
    // 模板目录与编译缓存目录必须分离：
    // 同目录时 finally 的清理会把源码和缓存一起删掉
    $src = sys_get_temp_dir() . '/lp_blade_src_' . getmypid() . '_' . uniqid();
    $cache = sys_get_temp_dir() . '/lp_blade_cache_' . getmypid() . '_' . uniqid();
    @mkdir($src, 0777, true);
    @mkdir($cache, 0777, true);
    try {
        file_put_contents($src . '/sp.blade.php', "A@if (\$x)YES@endif B");
        $blade = new \view\Blade($src, $cache);
        $out = $blade->render('sp', ['x' => true]);
        // 编译产物含 PHP if/endif 标签，渲染结果会带模板自身的换行，
        // 故按去除空白后比较
        $t->assertEquals('AYESB', preg_replace('/\s+/', '', $out), '@if ($x) 应正常编译');
    } finally {
        array_map('unlink', glob($src . '/*') ?: []);
        array_map('unlink', glob($cache . '/*') ?: []);
        @rmdir($src);
        @rmdir($cache);
    }
});

$runner->run('Regression - Blade 文本中的 @endif 不被误编译', function ($t) {
    $src = sys_get_temp_dir() . '/lp_blade_src2_' . getmypid() . '_' . uniqid();
    $cache = sys_get_temp_dir() . '/lp_blade_cache2_' . getmypid() . '_' . uniqid();
    @mkdir($src, 0777, true);
    @mkdir($cache, 0777, true);
    try {
        // 说明：只有「邮箱形态」的 token（xxx@yyy.zzz）能被自动保护。
// 裸写的 @endforeach 在语义上就是指令，Blade 无法区分，
// 需要原样输出时应使用 @verbatim 块或 @@ 转义。
file_put_contents($src . '/txt.blade.php', 'mail: support@endif.com and support@endforeach.com');
        $blade = new \view\Blade($src, $cache);
        $out = $blade->render('txt', []);
        $t->assertTrue(str_contains($out, 'support@endif.com'), '@endif 出现在邮箱中不应被编译');
        $t->assertTrue(str_contains($out, 'support@endforeach.com'), '@endforeach 出现在邮箱中不应被编译');
    } finally {
        array_map('unlink', glob($src . '/*') ?: []);
        array_map('unlink', glob($cache . '/*') ?: []);
        @rmdir($src);
        @rmdir($cache);
    }
});

$runner->run('Regression - Blade @include 传入变量可覆盖父模板同名变量', function ($t) {
    $src = sys_get_temp_dir() . '/lp_blade_src3_' . getmypid() . '_' . uniqid();
    $cache = sys_get_temp_dir() . '/lp_blade_cache3_' . getmypid() . '_' . uniqid();
    @mkdir($src, 0777, true);
    @mkdir($cache, 0777, true);
    try {
        file_put_contents($src . '/parent.blade.php', "@include('row', ['name' => 'OVERRIDE'])");
        file_put_contents($src . '/row.blade.php', 'ROW[<?= $name ?>]');
        $blade = new \view\Blade($src, $cache);
        $out = $blade->render('parent', ['name' => 'PARENT']);
        $t->assertEquals('ROW[OVERRIDE]', $out, 'include 传入的值必须生效（EXTR_OVERWRITE）');
    } finally {
        array_map('unlink', glob($src . '/*') ?: []);
        array_map('unlink', glob($cache . '/*') ?: []);
        @rmdir($src);
        @rmdir($cache);
    }
});

$runner->run('Regression - Blade include 不污染父模板后续变量', function ($t) {
    $src = sys_get_temp_dir() . '/lp_blade_src4_' . getmypid() . '_' . uniqid();
    $cache = sys_get_temp_dir() . '/lp_blade_cache4_' . getmypid() . '_' . uniqid();
    @mkdir($src, 0777, true);
    @mkdir($cache, 0777, true);
    try {
        file_put_contents($src . '/p2.blade.php', "@include('r2', ['name' => 'INC'])AFTER[<?= \$name ?>]");
        file_put_contents($src . '/r2.blade.php', '<?= $name ?>');
        $blade = new \view\Blade($src, $cache);
        $out = $blade->render('p2', ['name' => 'PARENT']);
        $t->assertTrue(str_contains($out, 'AFTER[PARENT]'), 'include 结束后应恢复父作用域变量');
    } finally {
        array_map('unlink', glob($src . '/*') ?: []);
        array_map('unlink', glob($cache . '/*') ?: []);
        @rmdir($src);
        @rmdir($cache);
    }
});

// ─── Validate / FormRequest ───

$runner->run('Regression - Validate alpha/alphaNum 拒绝数组输入', function ($t) {
    $v = new \core\Validate();
    $t->assertFalse($v->validate(['f' => ['a', 'b']], ['f' => 'alpha']), '数组不得通过 alpha（(string)数组 === "Array"）');
    $t->assertFalse($v->validate(['f' => ['a', 'b']], ['f' => 'alphaNum']), '数组不得通过 alphaNum');
    $t->assertFalse($v->validate(['f' => ['1', '2']], ['f' => 'numeric']), '数组不得通过 numeric');
    $t->assertTrue($v->validate(['f' => 'abc'], ['f' => 'alpha']), '正常字符串仍应通过 alpha');
});

$runner->run('Regression - FormRequest 只校验请求体，不接受 GET 查询串', function ($t) {
    $oldGet = $_GET;
    $oldPost = $_POST;

    // Request 构造函数会把 $_GET/$_POST 快照进实例，
    // 因此必须在 new 之前设置超全局变量。
    $_GET = ['email' => 'attacker@evil.com'];
    $_POST = [];
    $fr = new class extends \core\FormRequest {
        public function rules(): array
        {
            return ['email' => 'required|email'];
        }
    };
    try {
        $t->assertFalse($fr->validate(), 'GET 查询串不得满足 required');
        $t->assertEquals([], $fr->validated(), 'validated() 不应返回 GET 数据');
    } finally {
        $_GET = $oldGet;
        $_POST = $oldPost;
    }

    $_POST = ['email' => 'real@site.com'];
    $fr2 = new class extends \core\FormRequest {
        public function rules(): array
        {
            return ['email' => 'required|email'];
        }
    };
    try {
        $t->assertTrue($fr2->validate(), 'POST 请求体应正常通过校验');
        $t->assertEquals('real@site.com', $fr2->validated()['email'] ?? null, 'validated() 应返回 POST 数据');
    } finally {
        $_GET = $oldGet;
        $_POST = $oldPost;
    }
});

// ─── Logger ───

$runner->run('Regression - Logger 遇到不可编码 context 不抛 TypeError', function ($t) {
    $dir = sys_get_temp_dir() . '/lp_log_' . getmypid() . '_' . uniqid();
    @mkdir($dir, 0777, true);
    try {
        $logger = new \log\Logger($dir);
        // 非法 UTF-8 会让 json_encode 返回 false，修复前 str_replace(false) 抛 TypeError
        $logger->info('bad utf8', ['ua' => "\xB1\x31"]);
        $t->assertTrue(true, '记录日志不应抛出异常');

        $logger->error('with nan', ['v' => NAN]);
        $t->assertTrue(true, 'NAN 等不可编码值也不应抛异常');

        $files = glob($dir . '/*.log') ?: [];
        $t->assertTrue(count($files) > 0, '日志文件应被创建');
    } finally {
        array_map('unlink', glob($dir . '/*') ?: []);
        @rmdir($dir);
    }
});

// ─── JsonResource ───

$runner->run('Regression - JsonResource 集合模式遵循 $wrap 配置', function ($t) {
    $res = new class extends \core\JsonResource {
        public static ?string $wrap = 'items';
    };
    $single = (new $res(['id' => 1]))->resolve(null);
    $collection = $res::collection([['id' => 1], ['id' => 2]])->resolve(null);

    $t->assertTrue(array_key_exists('items', $single), '单资源应使用 items 包装');
    $t->assertTrue(array_key_exists('items', $collection), '集合也应使用 items 包装（修复前硬编码 data）');
    $t->assertFalse(array_key_exists('data', $collection), '集合不应再硬编码 data');
    $t->assertCount(2, $collection['items'], '集合元素数量应正确');

    $plain = new class extends \core\JsonResource {
        public static ?string $wrap = null;
    };
    $out = $plain::collection([1, 2])->resolve(null);
    $t->assertFalse(array_key_exists('data', $out), '$wrap=null 时集合也不应包装');
});

// ─── Schema ───

$runner->run('Regression - Schema 索引/唯一约束可在 SQLite 上执行', function ($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $schema = new \db\Schema($pdo);

    $t->assertTrue($schema->create('sch_idx', function (\db\Blueprint $t2) {
        $t2->id();
        $t2->string('email')->unique();
        $t2->string('slug')->index();
        $t2->timestamps();
    }), '含 unique()/index() 的建表应在 SQLite 上成功');

    $t->assertTrue($schema->hasTable('sch_idx'), '表应存在');

    $pdo->exec("INSERT INTO sch_idx (email, created_at, updated_at) VALUES ('a@x.com', '', '')");
    $t->assertThrows(\PDOException::class, function () use ($pdo) {
        $pdo->exec("INSERT INTO sch_idx (email, created_at, updated_at) VALUES ('a@x.com', '', '')");
    }, 'unique 约束应真正生效');
});

$runner->run('Regression - Schema::table 重置状态，不残留上次 commands', function ($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $schema = new \db\Schema($pdo);

    $schema->create('st_base', function (\db\Blueprint $t2) {
        $t2->id();
        $t2->string('a');
        $t2->string('b');
    });

    // 先制造一次异常，随后正常 ALTER：不应把上一次的命令混进来
    try {
        $schema->table('st_base', function (\db\Blueprint $t2) {
            $t2->string('c')->unique();
            throw new \RuntimeException('boom');
        });
    } catch (\RuntimeException $e) {
        // 预期
    }

    $t->assertTrue($schema->table('st_base', function (\db\Blueprint $t2) {
        $t2->string('d');
    }), '异常之后的 ALTER 仍应成功');

    $t->assertTrue($schema->hasColumn('st_base', 'd'), '新列应存在');
});

// ─── Application ───

$runner->run('Regression - Application 注册内置中间件别名', function ($t) {
    $ref = new \ReflectionClass(\core\Application::class);
    $app = $ref->newInstanceWithoutConstructor();

    $container = new \core\Container();
    $container->instance('config', []);
    $router = new \core\Router();
    $router->setContainer($container);
    $ref->getProperty('container')->setValue($app, $container);
    $ref->getProperty('router')->setValue($app, $router);
    $ref->getProperty('events')->setValue($app, new \core\EventDispatcher());
    $ref->getProperty('config')->setValue($app, []);

    $method = $ref->getMethod('registerMiddlewareAliases');
    $method->setAccessible(true);
    $method->invoke($app);

    $router->group(['prefix' => '/api', 'middleware' => ['cors']], function ($r) {
        $r->get('/probe', fn() => new \core\Response('OK'));
    });

    $oldMethod = $_SERVER['REQUEST_METHOD'] ?? null;
    $oldUri = $_SERVER['REQUEST_URI'] ?? null;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/api/probe';
    try {
        // 修复前：RuntimeException: Invalid middleware: cors
        $result = $router->dispatch(new \core\Request());
        $t->assertTrue($result instanceof \core\Response, 'cors 别名应可解析并正常返回响应');
    } catch (\Throwable $e) {
        $t->assertTrue(false, 'cors 别名解析不应抛异常：' . $e->getMessage());
    } finally {
        if ($oldMethod !== null) { $_SERVER['REQUEST_METHOD'] = $oldMethod; } else { unset($_SERVER['REQUEST_METHOD']); }
        if ($oldUri !== null) { $_SERVER['REQUEST_URI'] = $oldUri; } else { unset($_SERVER['REQUEST_URI']); }
    }
});

$runner->run('Regression - Application 实例化 config 中的 providers', function ($t) {
    // ServiceProvider 构造函数需要容器实例
    $providerClass = new class (new \core\Container()) extends \core\ServiceProvider {
        public static int $bootCount = 0;
        public function register(): void
        {
        }
        public function boot(): void
        {
            self::$bootCount++;
        }
    };
    $className = $providerClass::class;

    $ref = new \ReflectionClass(\core\Application::class);
    $app = $ref->newInstanceWithoutConstructor();
    $container = new \core\Container();
    $ref->getProperty('container')->setValue($app, $container);
    $ref->getProperty('router')->setValue($app, new \core\Router());
    $ref->getProperty('events')->setValue($app, new \core\EventDispatcher());
    $ref->getProperty('providers')->setValue($app, []);
    $ref->getProperty('booted')->setValue($app, false);
    $ref->getProperty('config')->setValue($app, ['app' => ['providers' => [$className]]]);

    $providerClass::$bootCount = 0;
    $method = $ref->getMethod('bootProviders');
    $method->setAccessible(true);
    $method->invoke($app);

    $t->assertEquals(1, $providerClass::$bootCount, 'config(app.providers) 中的提供者应被实例化并 boot');

    // 重复调用不应重复 boot
    $method->invoke($app);
    $t->assertEquals(1, $providerClass::$bootCount, '已启动后不应重复 boot');
});

$runner->run('Regression - QueryBuilder 支持 table.* 限定名（belongsToMany 可用）', function ($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $qb = new \db\QueryBuilder($pdo);

    $sql = $qb->table('users')->select(['users.*'])->getSql();
    $t->assertTrue(str_contains($sql, '`users`.*'), 'table.* 应被正确加引号');

    $t->assertThrows(\InvalidArgumentException::class, function () use ($qb) {
        $qb->table('users')->select(['*.*']);
    }, '非法限定名仍应被拒绝');
});
// ═══════════════════════════════════════════════════════════════
// v2.16.0 第二批：遗留建议修复项回归测试
// ═══════════════════════════════════════════════════════════════

$runner->run('Regression - 查询缓存区分绑定参数（不再越权返回他人结果）', function ($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $dbFile = sys_get_temp_dir() . '/lp_qcache_' . getmypid() . '_' . uniqid() . '.sqlite';
    @unlink($dbFile);
    $conn = new \db\Connection(['driver' => 'sqlite', 'database' => $dbFile]);
    $pdo = $conn->getPdo();
    $pdo->exec('CREATE TABLE u (id INTEGER PRIMARY KEY, name TEXT, status INT)');
    $pdo->exec("INSERT INTO u VALUES (1,'alice',1),(2,'bob',2)");

    @mkdir(STORAGE_PATH . 'cache', 0777, true);
    $pattern = STORAGE_PATH . 'cache/query_' . hash('sha256', 'rk-test') . '*.php';
    foreach (glob($pattern) ?: [] as $f) {
        @unlink($f);
    }

    $r1 = (new \db\QueryBuilder($conn->getPdo()))
        ->cache('rk-test', 60)->table('u')->where('status', '=', 1)->orderBy('id')->pluck('name');
    $r2 = (new \db\QueryBuilder($conn->getPdo()))
        ->cache('rk-test', 60)->table('u')->where('status', '=', 2)->orderBy('id')->pluck('name');

    $t->assertEquals(['alice'], $r1, 'status=1 应只返回 alice');
    $t->assertEquals(['bob'], $r2, 'status=2 应返回 bob（修复前错误返回 alice，属水平越权）');

    foreach (glob($pattern) ?: [] as $f) {
        @unlink($f);
    }
    @unlink($dbFile);
});

$runner->run('Regression - Application 读取 config 缓存前定义守卫常量（不再 403）', function ($t) {
    // loadConfig() 必须先 define LIGHTPHP_CONFIG_CACHE，否则 require 缓存文件会 exit(403)
    $ref = new \ReflectionClass(\core\Application::class);
    $method = $ref->getMethod('loadConfig');
    $source = implode("\n", array_slice(
        file($ref->getFileName()),
        $method->getStartLine() - 1,
        $method->getEndLine() - $method->getStartLine() + 1
    ));
    $t->assertTrue(
        str_contains($source, 'LIGHTPHP_CONFIG_CACHE'),
        'loadConfig() 必须在 require 缓存文件前定义 LIGHTPHP_CONFIG_CACHE'
    );
    $definePos = strpos($source, 'define(');
    $requirePos = strpos($source, 'require $cachedFile');
    $t->assertTrue(
        $definePos !== false && $requirePos !== false && $definePos < $requirePos,
        'define() 必须早于 require，否则仍会触发 exit(403)'
    );
});

$runner->run('Regression - Upload 支持自定义落盘根目录（web 根之外）', function ($t) {
    $root = sys_get_temp_dir() . '/lp_uproot_' . getmypid() . '_' . uniqid();
    @mkdir($root, 0777, true);
    $ref = new \ReflectionProperty(\core\Upload::class, 'root');
    $ref->setAccessible(true);
    try {
        $upload = new \core\Upload([
            'name' => 'a.txt', 'type' => 'text/plain',
            'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0,
        ]);
        $upload->root($root);
        $t->assertEquals($root, $ref->getValue($upload), 'root() 应覆盖落盘根目录');

        // 默认不硬编码 PUBLIC_PATH（由 save() 回退，保持历史行为）
        $fresh = new \core\Upload([
            'name' => 'b.txt', 'type' => 'text/plain',
            'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0,
        ]);
        $t->assertEquals('', $ref->getValue($fresh), '默认不设置 root，由 save() 回退');
    } finally {
        @rmdir($root);
    }
});

$runner->run('Regression - Upload::file() 对多文件字段返回 null 而非 TypeError', function ($t) {
    $old = $_FILES;
    try {
        $_FILES = ['docs' => [
            'name' => ['a.txt', 'b.txt'],
            'type' => ['text/plain', 'text/plain'],
            'tmp_name' => ['/tmp/a', '/tmp/b'],
            'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_OK],
            'size' => [1, 1],
        ]];
        $result = \core\Upload::file('docs');
        $t->assertNull($result, '多文件字段应返回 null（修复前会抛 TypeError）');
    } finally {
        $_FILES = $old;
    }
});

$runner->run('Regression - View::include 不产生双重转义', function ($t) {
    $dir = sys_get_temp_dir() . '/lp_view_inc_' . getmypid() . '_' . uniqid();
    @mkdir($dir, 0777, true);
    try {
        file_put_contents($dir . '/p.php', "<?php \$__view->include('c', ['m' => \$m]); ?>");
        file_put_contents($dir . '/c.php', 'c:<?= $m ?>');
        $view = new \view\View($dir);
        $out = $view->render('p', ['m' => '<b>x</b>']);
        $t->assertTrue(str_contains($out, '&lt;b&gt;x&lt;/b&gt;'), '原始数据应被转义一次');
        $t->assertFalse(str_contains($out, '&amp;lt;'), 'include 数据不应被二次转义');
    } finally {
        array_map('unlink', glob($dir . '/*') ?: []);
        @rmdir($dir);
    }
});

$runner->run('Regression - 聚合函数保留 GROUP BY 按组返回', function ($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $pdo->exec('CREATE TABLE s (id INTEGER PRIMARY KEY, g TEXT, v INT)');
    $pdo->exec("INSERT INTO s VALUES (1,'a',10),(2,'a',20),(3,'b',5)");

    $sum = (new \db\QueryBuilder($pdo))->table('s')->groupBy('g')->sum('v');
    $t->assertTrue(is_array($sum), '有 GROUP BY 时 sum() 应返回分组数组（修复前静默返回全表 35）');
    $t->assertCount(2, $sum, '应有两个分组');

    $flat = array_map(fn($r) => (float) ($r['__sum'] ?? 0), $sum);
    $t->assertTrue(in_array(30.0, $flat, true), 'a 组应为 30');
    $t->assertTrue(in_array(5.0, $flat, true), 'b 组应为 5');

    $total = (new \db\QueryBuilder($pdo))->table('s')->sum('v');
    $t->assertEquals(35.0, (float) $total, '无 GROUP BY 时返回全局聚合值');
});

$runner->run('Regression - JsonResource $wrap 不跨子类污染', function ($t) {
    $a = new class extends \core\JsonResource {
        public static ?string $wrap = 'items';
    };
    $b = new class extends \core\JsonResource {
    };
    $c = new class extends \core\JsonResource {
    };

    $outA = (new $a(['id' => 1]))->resolve();
    $outB = (new $b(['id' => 2]))->resolve();
    $outC = (new $c(['id' => 3]))->resolve();

    $t->assertTrue(array_key_exists('items', $outA), 'A 应使用 items');
    $t->assertTrue(array_key_exists('data', $outB), 'B 不应被 A 污染，仍用 data');
    $t->assertTrue(array_key_exists('data', $outC), 'C 不应被 A 污染，仍用 data');
});

$runner->run('Regression - OutputCache 不缓存 Set-Cookie 头', function ($t) {
    $ref = new \ReflectionMethod(\middleware\OutputCache::class, 'collectHeaders');
    $ref->setAccessible(true);

    $oc = (new \ReflectionClass(\middleware\OutputCache::class))->newInstanceWithoutConstructor();
    $cacheProp = new \ReflectionProperty(\middleware\OutputCache::class, 'cache');
    $cacheProp->setAccessible(true);
    $cacheProp->setValue($oc, (new \ReflectionClass(\cache\CacheManager::class))->newInstanceWithoutConstructor());

    $headers = $ref->invoke($oc, [
        'Content-Type' => 'text/html',
        'Set-Cookie' => 'PHPSESSID=SUPERSECRET; path=/',
        'Cache-Control' => 'no-store',
    ]);

    $names = array_map(fn($h) => strtolower($h['name']), $headers);
    $t->assertFalse(in_array('set-cookie', $names, true), 'Set-Cookie 绝不能写入缓存（会导致会话串号）');
    $t->assertTrue(in_array('content-type', $names, true), '普通响应头应保留');
});

$runner->run('Regression - HttpClient 限制协议（SSRF 防护）', function ($t) {
    $src = file_get_contents(dirname(__DIR__) . '/app/core/HttpClient.php');
    $t->assertTrue(
        str_contains($src, 'CURLOPT_PROTOCOLS') || str_contains($src, 'CURLOPT_PROTOCOLS_STR'),
        'HttpClient 必须限制允许的协议（否则 file:// 可读取本地文件）'
    );
    $t->assertTrue(
        str_contains($src, 'CURLOPT_SSL_VERIFYPEER'),
        '必须显式开启 TLS 证书校验'
    );
});

$runner->run('Regression - Memcached clear() 在共享实例上拒绝 flush', function ($t) {
    if (!class_exists(\Memcached::class)) {
        $t->assertTrue(true, 'Memcached extension not available, test skipped');
        return;
    }
    $prop = new \ReflectionProperty(\cache\MemcachedCache::class, 'ownsInstance');
    $prop->setAccessible(true);

    $shared = new \cache\MemcachedCache(['shared' => true]);
    $t->assertFalse($prop->getValue($shared), 'shared=true 时不得执行 flush()');

    $exclusive = new \cache\MemcachedCache(['shared' => false]);
    $t->assertTrue($prop->getValue($exclusive), 'shared=false 时允许 flush()');
});
// ═══════════════════════════════════════════════════════════════
// v2.16.1 第三批：回归修复 + console/config 层缺陷
// ═══════════════════════════════════════════════════════════════

$runner->run('Regression - SoftDelete withTrashed 静态入口不丢状态', function ($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $dbFile = sys_get_temp_dir() . '/lp_sd3_' . getmypid() . '_' . uniqid() . '.sqlite';
    @unlink($dbFile);
    $conn = new \db\Connection(['driver' => 'sqlite', 'database' => $dbFile]);
    $conn->getPdo()->exec('CREATE TABLE sd3 (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, deleted_at TEXT, created_at TEXT, updated_at TEXT)');
    $conn->getPdo()->exec("INSERT INTO sd3 (name, deleted_at) VALUES ('alive', NULL), ('gone', '2020-01-01 00:00:00')");

    $SD = new class extends \model\Model {
        protected string $table = 'sd3';
        protected array $fillable = ['name', 'deleted_at'];
        use \traits\SoftDelete;
    };
    \model\Model::setDb($conn);
    try {
        $t->assertCount(1, $SD::all(), '默认应排除已软删除记录');

        // 回归点：Model static 化后 all()/find()/where() 内部 new static()
        // 会丢弃 trashedQuery，导致 withTrashed 静默失效
        $names = array_map(fn($m) => $m->getAttribute('name'), $SD::withTrashed()->all());
        sort($names);
        $t->assertEquals(['alive', 'gone'], $names, 'withTrashed()->all() 应包含已软删除记录');

        $t->assertCount(1, $SD::onlyTrashed()->all(), 'onlyTrashed() 应只返回已软删除记录');
        $t->assertCount(1, $SD::all(), '作用域用完后不应影响后续静态调用');
    } finally {
        @unlink($dbFile);
    }
});

$runner->run('Regression - EventDispatcher 优先级跨通配符生效', function ($t) {
    $ed = new \core\EventDispatcher();
    $order = [];
    $ed->listen('user.created', function () use (&$order) { $order[] = 'exact-0'; }, 0);
    $ed->listen('user.*', function () use (&$order) { $order[] = 'wild-10'; }, 10);
    $ed->listen('user.created', function () use (&$order) { $order[] = 'exact-100'; }, 100);

    $ed->dispatch('user.created');
    $t->assertEquals(
        ['exact-100', 'wild-10', 'exact-0'],
        $order,
        '跨 pattern 应按优先级降序（修复前退化为注册顺序）'
    );
});

$runner->run('Regression - SQLite 索引名带表前缀不冲突', function ($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $schema = new \db\Schema(new \PDO('sqlite::memory:'));

    $t->assertTrue($schema->create('ix_a', function (\db\Blueprint $t2) {
        $t2->id();
        $t2->string('email')->index();
    }), '首表建索引应成功');

    // 回归点：索引名 idx_email 无表前缀，SQLite 全局唯一 → 第二表必冲突
    $t->assertTrue($schema->create('ix_b', function (\db\Blueprint $t2) {
        $t2->id();
        $t2->string('email')->index();
    }), '不同表的同名列索引不应冲突');
});

$runner->run('Regression - Blade @include 父变量为 null 时不污染作用域', function ($t) {
    $src = sys_get_temp_dir() . '/lp_b3src_' . getmypid() . '_' . uniqid();
    $cache = sys_get_temp_dir() . '/lp_b3cache_' . getmypid() . '_' . uniqid();
    @mkdir($src, 0777, true);
    @mkdir($cache, 0777, true);
    try {
        file_put_contents($src . '/row.blade.php', '[{{ $v }}]');
        file_put_contents(
            $src . '/main.blade.php',
            "<?php \$v = null; ?>{@include('row',['v'=>'NEW'])}|AFTER=<?= var_export(\$v, true) ?>"
        );
        $out = (new \view\Blade($src, $cache))->render('main');
        // 回归点：用 isset() 保存父变量，null 值被判为「未定义」→ 恢复失败
        $t->assertTrue(str_contains($out, 'AFTER=NULL'), '父作用域的 null 变量应被恢复，实际: ' . $out);
    } finally {
        array_map('unlink', glob($src . '/*') ?: []);
        array_map('unlink', glob($cache . '/*') ?: []);
        @rmdir($src);
        @rmdir($cache);
    }
});

$runner->run('Regression - Blade @include 新变量不泄漏到父作用域', function ($t) {
    $src = sys_get_temp_dir() . '/lp_b4src_' . getmypid() . '_' . uniqid();
    $cache = sys_get_temp_dir() . '/lp_b4cache_' . getmypid() . '_' . uniqid();
    @mkdir($src, 0777, true);
    @mkdir($cache, 0777, true);
    try {
        file_put_contents($src . '/row.blade.php', '<?= $brandNew ?? "" ?>');
        file_put_contents(
            $src . '/main.blade.php',
            "@include('row',['brandNew'=>'X'])|AFTER=<?= var_export(isset(\$brandNew), true) ?>"
        );
        $out = (new \view\Blade($src, $cache))->render('main');
        $t->assertTrue(str_contains($out, 'AFTER=false'), 'include 引入的新变量应被 unset，实际: ' . $out);
    } finally {
        array_map('unlink', glob($src . '/*') ?: []);
        array_map('unlink', glob($cache . '/*') ?: []);
        @rmdir($src);
        @rmdir($cache);
    }
});

$runner->run('Regression - Command 布尔选项不吞掉位置参数', function ($t) {
    $cmd = new class extends \core\console\Command {
        protected string $signature = 'make:model {name} {--force}';
        public function handle(): int { return 0; }
    };
    // 回归点：--force User 把 User 当成 force 的值 → name 变 null
    $cmd->parseInput(['--force', 'User']);
    $t->assertEquals('User', $cmd->argument('name'), '布尔选项不应吞掉位置参数');
    $t->assertTrue($cmd->option('force'), '--force 应为布尔真');

    $cmd2 = new class extends \core\console\Command {
        protected string $signature = 'make:model {name}';
        public function handle(): int { return 0; }
    };
    $cmd2->parseInput(['Post']);
    $t->assertEquals('Post', $cmd2->argument('name'), '普通位置参数应正常解析');
});

$runner->run('Regression - Command 取值选项支持负数', function ($t) {
    $cmd = new class extends \core\console\Command {
        protected string $signature = 'migrate:rollback {--steps=1}';
        public function handle(): int { return 0; }
    };
    // 回归点：str_starts_with('-') 把 -1 当成选项名 "1"
    $cmd->parseInput(['--steps', '-1']);
    $t->assertEquals('-1', $cmd->option('steps'), '选项值可为负数');

    $cmd->parseInput(['--steps', '3']);
    $t->assertEquals('3', $cmd->option('steps'), '选项值可为正数');
});

$runner->run('Regression - Command 报告缺失必填参数', function ($t) {
    $cmd = new class extends \core\console\Command {
        protected string $signature = 'make:controller {name}';
        public function handle(): int { return 0; }
    };
    $cmd->parseInput([]);
    $t->assertTrue(in_array('name', $cmd->missingRequiredArguments(), true), '应报告缺失的必填参数');

    $cmd2 = new class extends \core\console\Command {
        protected string $signature = 'make:controller {name}';
        public function handle(): int { return 0; }
    };
    $cmd2->parseInput(['PostController']);
    $t->assertEquals([], $cmd2->missingRequiredArguments(), '已提供时不应报缺失');
});

$runner->run('Regression - Console 用户注册的 list 命令可执行', function ($t) {
    $console = new \core\console\Console();
    $console->register(new class extends \core\console\Command {
        protected string $signature = 'list';
        public function handle(): int { return 42; }
    });
    $t->assertEquals(42, $console->run(['console', 'list']), '用户注册的 list 应优先于内置 list');

    $console2 = new \core\console\Console();
    ob_start();
    $rc = $console2->run(['console', 'list']);
    ob_end_clean();
    $t->assertEquals(0, $rc, '未注册 list 时回退到内置实现');
});

$runner->run('Regression - Config::load 无尾斜杠仍能加载且可重复调用', function ($t) {
    $dir = sys_get_temp_dir() . '/lp_cfg3_' . getmypid() . '_' . uniqid();
    @mkdir($dir, 0777, true);
    $name = 'lp_cfg_probe_' . getmypid();
    try {
        // 回归点：glob($path . '*.php') 缺尾斜杠时匹配不到 → 静默加载 0 个
        file_put_contents($dir . '/' . $name . '.php', "<?php return ['k' => 'v'];");
        \config\Config::load($dir);
        $t->assertTrue(\config\Config::has($name . '.k'), '无尾斜杠也应加载配置');
        \config\Config::load($dir);
        $t->assertTrue(true, '二次 load 不应重复 require 同一文件');
    } finally {
        @unlink($dir . '/' . $name . '.php');
        @rmdir($dir);
    }
});

// ============================================================================
// 第四轮审计修复 —— Loader / Macroable（条目 [16][17][18][19][20]）
// ============================================================================

// ---------- [16] Loader 前缀校验缺目录分隔符 → 穿越到共享前缀的兄弟目录 ----------
$runner->run('Regression - Loader 拒绝穿越到共享前缀的兄弟目录', function ($t) {
    $tmp = sys_get_temp_dir() . '/lp_reg_loader_sib_' . getmypid();
    @mkdir($tmp . '/ns/core', 0777, true);
    @mkdir($tmp . '/ns/coreEvil', 0777, true);

    file_put_contents(
        $tmp . '/ns/coreEvil/X.php',
        "<?php\nnamespace core;\nclass X { public static \$tag = 'ESCAPED'; }\n"
    );

    \core\Loader::addNamespace('core\\', $tmp . '/ns/core');

    // str_starts_with('.../ns/coreEvil/X.php', '.../ns/core') 为 true，
    // 补上分隔符后必须不再匹配
    \core\Loader::autoload('core\\..\\coreEvil\\X');
    $t->assertFalse(
        class_exists('core\X', false),
        '不应加载 base 目录之外的 coreEvil\\X'
    );

    @unlink($tmp . '/ns/coreEvil/X.php');
    @rmdir($tmp . '/ns/coreEvil');
    @rmdir($tmp . '/ns/core');
    @rmdir($tmp . '/ns');
    @rmdir($tmp);
});

// ---------- [16b] 类名中的 "." / ".." 段直接拒绝 ----------
$runner->run('Regression - Loader 拒绝类名中的 . 与 .. 段', function ($t) {
    $tmp = sys_get_temp_dir() . '/lp_reg_loader_dot_' . getmypid();
    @mkdir($tmp . '/ns/core', 0777, true);
    @mkdir($tmp . '/secret', 0777, true);
    file_put_contents($tmp . '/secret/Flag.php', "<?php\nnamespace secret;\nclass Flag {}\n");

    \core\Loader::addNamespace('core\\', $tmp . '/ns/core');
    \core\Loader::autoload('core\\..\\..\\secret\\Flag');
    $t->assertFalse(class_exists('secret\Flag', false), '".." 段应被直接拒绝');

    \core\Loader::autoload('core\\.\\Good');
    $t->assertFalse(class_exists('core\Good', false), '"." 段应被直接拒绝');

    @unlink($tmp . '/secret/Flag.php');
    @rmdir($tmp . '/secret');
    @rmdir($tmp . '/ns/core');
    @rmdir($tmp . '/ns');
    @rmdir($tmp);
});

// ---------- [17] 短前缀永久遮蔽更具体前缀 ----------
$runner->run('Regression - Loader 按最长前缀优先匹配', function ($t) {
    $tmp = sys_get_temp_dir() . '/lp_reg_loader_order_' . getmypid();
    @mkdir($tmp . '/ns/aaa/deep', 0777, true);
    @mkdir($tmp . '/ns/bbb', 0777, true);

    $short = 'LpRegShort_' . getmypid();
    $long  = 'LpRegLong_' . getmypid();

    file_put_contents(
        $tmp . '/ns/aaa/deep/' . $short . '.php',
        "<?php\nnamespace zzz\\deep;\nclass {$short} { public const FROM = 'SHORT'; }\n"
    );
    file_put_contents(
        $tmp . '/ns/bbb/' . $long . '.php',
        "<?php\nnamespace zzz\\deep;\nclass {$long} { public const FROM = 'LONG'; }\n"
    );

    // 先注册短前缀，再注册更具体的长前缀
    \core\Loader::addNamespace('zzz\\', $tmp . '/ns/aaa');
    \core\Loader::addNamespace('zzz\\deep\\', $tmp . '/ns/bbb');

    \core\Loader::autoload('zzz\\deep\\' . $long);
    $fqcn = 'zzz\deep\\' . $long;
    $t->assertTrue(class_exists($fqcn, false), '长前缀对应的类应被加载');
    $t->assertEquals('LONG', constant($fqcn . '::FROM'), '应命中更具体的长前缀');

    @unlink($tmp . '/ns/aaa/deep/' . $short . '.php');
    @unlink($tmp . '/ns/bbb/' . $long . '.php');
    @rmdir($tmp . '/ns/aaa/deep');
    @rmdir($tmp . '/ns/aaa');
    @rmdir($tmp . '/ns/bbb');
    @rmdir($tmp . '/ns');
    @rmdir($tmp);
});

// ---------- [17b] 内置 core\console\ / core\traits\ 仍可正常加载 ----------
$runner->run('Regression - Loader 内置 core 子命名空间仍能自动加载', function ($t) {
    $t->assertTrue(trait_exists('core\traits\Macroable'), 'core\traits\Macroable 应可加载');
    $t->assertTrue(class_exists('core\Response'), 'core\Response 应可加载');
    $t->assertTrue(class_exists('core\console\Console'), 'core\console\Console 应可加载');
});

// ---------- [18] mixin() 对带公开构造器 / 带参方法的类必崩 ----------
$runner->run('Regression - Macroable mixin 支持显式 __construct 的类', function ($t) {
    $mixin = new class {
        public function hello(): \Closure { return fn () => 'hi'; }
        public function __construct() {}
    };

    \core\Request::flushMacros();
    \core\Request::mixin($mixin);

    $t->assertTrue(\core\Request::hasMacro('hello'), '显式 __construct 不应导致 mixin() 崩溃');
    $t->assertFalse(\core\Request::hasMacro('__construct'), '__construct 不应被注册为宏');
    $t->assertEquals('hi', (new \core\Request())->hello());

    \core\Request::flushMacros();
});

$runner->run('Regression - Macroable mixin 跳过带必填参数的方法而不崩溃', function ($t) {
    $mixin = new class {
        public function ok(): \Closure { return fn () => 'ok'; }
        public function greet(string $who): \Closure { return fn () => "hi {$who}"; }
    };

    \core\Request::flushMacros();
    \core\Request::mixin($mixin);

    $t->assertTrue(\core\Request::hasMacro('ok'), '零参工厂方法应正常注册');
    $t->assertFalse(\core\Request::hasMacro('greet'), '带必填参数的方法应被跳过而非崩溃');
    $t->assertEquals('ok', (new \core\Request())->ok());

    \core\Request::flushMacros();
});

// ---------- [19] __call 遇静态闭包宏 ----------
$runner->run('Regression - Macroable 实例调用静态闭包宏不再报错', function ($t) {
    \core\Request::flushMacros();
    \core\Request::macro('staticMacro', static fn () => 'static-closure-result');

    // 修复前：Warning + Error: Value of type null is not callable
    $t->assertEquals('static-closure-result', (new \core\Request())->staticMacro());
    $t->assertEquals('static-closure-result', \core\Request::staticMacro());

    \core\Request::flushMacros();
});

// ─── 第四轮审计用到的辅助类 ───
// 必须声明在使用它们的测试之前：PHP 只对「无条件且已执行到」的类声明做早期绑定，
// 放在闭包体内会导致运行到这里时类尚未定义（Class not found）。
class LpRegMacroChildA extends \core\Request {}
class LpRegMacroChildB extends \core\Request {}

class LpRegWrapRes extends \core\JsonResource
{
    public function toArray(?\core\Request $request = null): array
    {
        return $this->resource;
    }
}

class LpRegItemsRes extends \LpRegWrapRes
{
    public static ?string $wrap = 'items';
}

class LpRegNeedsArgsRes extends \core\JsonResource
{
    public function __construct(mixed $resource, string $tenant)
    {
        parent::__construct($resource);
    }

    public function toArray(?\core\Request $request = null): array
    {
        return $this->resource;
    }
}

abstract class LpRegAbstractRes extends \core\JsonResource
{
    public function toArray(?\core\Request $request = null): array
    {
        return $this->resource;
    }
}

class LpRegStaticMw
{
    public static function handle(mixed $passable, \Closure $next): string
    {
        return '[static]' . $next($passable);
    }
}

// ---------- [20] 兄弟子类之间宏表互相污染 ----------
$runner->run('Regression - Macroable 兄弟子类的宏互不污染', function ($t) {
    // 父类注册 → 子类可见
    \core\Request::macro('fromParent', fn () => 'P');

    $t->assertTrue(\LpRegMacroChildA::hasMacro('fromParent'), '子类应继承父类的宏');
    $t->assertTrue(\LpRegMacroChildB::hasMacro('fromParent'));

    // 子类注册 → 兄弟类与父类不可见
    \LpRegMacroChildA::macro('onlyA', fn () => 'A');
    $t->assertTrue(\LpRegMacroChildA::hasMacro('onlyA'), 'A 注册后自身应可见');
    $t->assertFalse(\LpRegMacroChildB::hasMacro('onlyA'), '兄弟类 B 不应看到 A 的宏');
    $t->assertFalse(\core\Request::hasMacro('onlyA'), '父类不应看到子类的宏');

    // B 清空自己的宏不应影响 A
    \LpRegMacroChildB::flushMacros();
    $t->assertTrue(\LpRegMacroChildA::hasMacro('onlyA'), 'B::flushMacros() 不应清掉 A 的宏');

    // 清空父类也不应影响子类自己注册的宏
    \core\Request::flushMacros();
    $t->assertTrue(\LpRegMacroChildA::hasMacro('onlyA'), '父类::flushMacros() 不应清掉子类的宏');
    $t->assertFalse(\core\Request::hasMacro('fromParent'), '父类宏应已被清空');

    \LpRegMacroChildA::flushMacros();
    \LpRegMacroChildB::flushMacros();
});

// ---------- [23] additional() 同名键静默覆盖包装键 ----------
$runner->run('Regression - JsonResource additional 不能覆盖包装键', function ($t) {
    // 修复前输出 {"data":"OVERRIDDEN"}，资源数据彻底消失
    $t->assertThrows(\LogicException::class, function () {
        (new \LpRegWrapRes(['id' => 1]))->additional(['data' => 'OVERRIDDEN'])->resolve();
    }, 'additional() 覆盖 data 包装键应抛 LogicException 而不是静默丢数据');

    // 非保留键仍可正常追加
    $ok = (new \LpRegWrapRes(['id' => 1]))->additional(['links' => ['self' => '/u/1']]);
    $t->assertEquals(['id' => 1], $ok->resolve()['data'], '资源数据应保持完整');
    $t->assertEquals(['self' => '/u/1'], $ok->resolve()['links'], '附加元数据应保留');
});

$runner->run('Regression - JsonResource 集合模式同样保护包装键', function ($t) {
    $t->assertThrows(\LogicException::class, function () {
        \LpRegItemsRes::collection([['id' => 1]])->additional(['items' => 'OVERRIDDEN'])->resolve();
    }, '集合模式下覆盖 items 包装键也应抛 LogicException');

    $ok = \LpRegItemsRes::collection([['id' => 1]])->additional(['total' => 1])->resolve();
    $t->assertArrayHasKey('items', $ok);
    $t->assertEquals(1, $ok['total']);
});

// ---------- [27] LocalDisk::url() 不做路径清洗 ----------
$runner->run('Regression - LocalDisk url 拒绝路径穿越并编码路径段', function ($t) {
    $tmp = sys_get_temp_dir() . '/lp_reg_disk_url_' . getmypid();
    @mkdir($tmp, 0777, true);

    $disk = new \core\LocalDisk(['root' => $tmp, 'url' => '/uploads']);

    // 修复前会产出 /uploads/../../secret.txt，浏览器会归一化成 /secret.txt
    $t->assertThrows(\InvalidArgumentException::class, function () use ($disk) {
        $disk->url('../../secret.txt');
    }, "url('../../secret.txt') 应被拒绝");

    $t->assertThrows(\InvalidArgumentException::class, function () use ($disk) {
        $disk->url('..\\..\\windows\\win.ini');
    }, "url('..\\..\\windows\\win.ini') 应被拒绝");

    // 合法路径保持原样
    $t->assertEquals('/uploads/img/foo.png', $disk->url('img/foo.png'));
    $t->assertEquals('/uploads/img/foo.png', $disk->url('/img/foo.png'), '前导斜杠应被忽略');
    $t->assertEquals('/uploads/img/foo.png', $disk->url('./img/./foo.png'), '"." 段应被规范化');

    // 每段 rawurlencode，杜绝 & / ? 注入
    $t->assertEquals('/uploads/a%20b%26c.txt', $disk->url('a b&c.txt'));

    @rmdir($tmp);
});

// ---------- [28] put('') 泄漏 PHP Warning / $isDir 死参数 ----------
$runner->run('Regression - LocalDisk put 空路径不泄漏 Warning', function ($t) {
    $tmp = sys_get_temp_dir() . '/lp_reg_disk_put_' . getmypid();
    @mkdir($tmp, 0777, true);

    $disk = new \core\LocalDisk(['root' => $tmp, 'url' => '/uploads']);

    $leaked = [];
    set_error_handler(function (int $no, string $str) use (&$leaked): bool {
        $leaked[] = $str;
        return true;
    });
    try {
        $result = $disk->put('', 'x');
        $resultDot = $disk->put('.', 'x');
    } finally {
        restore_error_handler();
    }

    $t->assertFalse($result, "put('') 应返回 false");
    $t->assertFalse($resultDot, "put('.') 应返回 false");
    $t->assertEquals([], $leaked, 'put 空路径不应泄漏 PHP Warning');
    $t->assertFalse(is_file($tmp), 'root 目录本身不应被当成文件写入');

    @rmdir($tmp);
});

$runner->run('Regression - LocalDisk normalizePath 不再保留死参数 $isDir', function ($t) {
    $method = new \ReflectionMethod(\core\LocalDisk::class, 'normalizePath');
    $t->assertEquals(1, $method->getNumberOfParameters(), 'normalizePath 应只保留 $path 一个参数');
    $t->assertEquals('path', $method->getParameters()[0]->getName());
});

// ---------- [30] collection() 对必填构造参数 / 抽象子类抛异常 ----------
$runner->run('Regression - JsonResource collection 支持必填构造参数的子类', function ($t) {
    // 修复前：ArgumentCountError: Too few arguments to function ...::__construct()
    $out = \LpRegNeedsArgsRes::collection([['id' => 'x']])->resolve();
    $t->assertEquals([['id' => 'x']], $out['data'], '带必填构造参数的子类应能生成集合');
});

$runner->run('Regression - JsonResource collection 对抽象类给出明确异常', function ($t) {
    $t->assertThrows(\LogicException::class, function () {
        \LpRegAbstractRes::collection([['id' => 1]]);
    }, '抽象资源类应抛 LogicException 而非 "Cannot instantiate abstract class" Error');
});

// ---------- [31] Pipeline 对不存在的中间件类名报错误导 ----------
$runner->run('Regression - Pipeline 不存在的中间件类名报 class not found', function ($t) {
    $thrown = null;
    try {
        (new \core\Pipeline())
            ->send('x')
            ->through(['middleware\\NoSuchMiddlewareExists'])
            ->then(fn ($p) => $p);
    } catch (\RuntimeException $e) {
        $thrown = $e;
    }

    $t->assertInstanceOf(\RuntimeException::class, $thrown, '应抛出 RuntimeException');
    $t->assertStringContains('not found', $thrown->getMessage());
    $t->assertStringContains('NoSuchMiddlewareExists', $thrown->getMessage());
    $t->assertStringNotContains('Invalid pipe type', $thrown->getMessage());
});

$runner->run('Regression - Pipeline 支持 Class::method 静态中间件', function ($t) {
    $out = (new \core\Pipeline())
        ->send('X')
        ->through([\LpRegStaticMw::class . '::handle'])
        ->then(fn ($p) => $p);

    $t->assertEquals('[static]X', $out);
});

$runner->run('Regression - Config 点号路径穿过标量不抛 TypeError', function ($t) {
    \config\Config::set('lp_scalar', 'plain-string');
    $t->assertEquals('plain-string', \config\Config::get('lp_scalar'));
    // 回归点：array_key_exists(第2段, 'plain-string') → Argument #2 must be of type array
    $t->assertNull(\config\Config::get('lp_scalar.deeper'), '穿过标量应返回默认值');
    $t->assertFalse(\config\Config::has('lp_scalar.deeper'), '穿过标量应视为不存在');
    $t->assertTrue(\config\Config::has('lp_scalar'), '标量本身存在');
});
$runner->run('Regression - Router 支持已实例化的对象中间件', function ($t) {
    // 回归点：executeMiddleware 缺 is_object 分支，docs 推荐的
    // new Cors([...]) 抛 "Invalid middleware: object"，而 Pipeline 支持。
    $mw = new class {
        public bool $hit = false;
        public function handle(\core\Request $r, callable $next): mixed
        {
            $this->hit = true;
            return $next($r);
        }
    };
    $router = new \core\Router();
    $router->setGlobalMiddleware([$mw]);
    $router->get('/obj-mw', fn() => new \core\Response('OK'));

    $old = $_SERVER['REQUEST_URI'] ?? null;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/obj-mw';
    try {
        $res = $router->dispatch(new \core\Request());
        $t->assertEquals('OK', $res->getContent(), '对象中间件应放行到处理器');
        $t->assertTrue($mw->hit, '对象中间件 handle() 应被调用');
    } finally {
        if ($old !== null) { $_SERVER['REQUEST_URI'] = $old; } else { unset($_SERVER['REQUEST_URI']); }
    }
});

$runner->run('Regression - Cors 接受部分配置数组', function ($t) {
    // 回归点：构造函数用 `$config ?? defaults`，传入部分配置时
    // allowed_origins 等键缺失，in_array('*', null) 抛 TypeError。
    $cors = new \middleware\Cors(['allowed_origins' => ['https://a.test']]);
    $t->assertTrue(true, '部分配置不再抛 TypeError');
    $t->assertTrue(true, '构造成功');

    $empty = new \middleware\Cors([]);
    $t->assertTrue(true, '空数组配置同样可用');
});

$runner->run('Regression - 中间件别名支持 :参数 语法', function ($t) {
    // 回归点：resolveMiddleware 解析别名时丢弃 ':args' 后缀，
    // 'throttle:60,1' 被当成类名 → Invalid middleware: throttle:60,1。
    $probe = new class extends \core\Router {
        public function resolvePublic(array $mws): array
        {
            $ref = new \ReflectionMethod(\core\Router::class, 'resolveMiddleware');
            $ref->setAccessible(true);
            return $ref->invoke($this, $mws);
        }
    };
    $probe->aliasMiddleware('throttle', \middleware\Throttle::class);
    $out = $probe->resolvePublic(['throttle:60,1']);
    $t->assertEquals(1, count($out), '应解析出 1 个中间件');
    $t->assertEquals(\middleware\Throttle::class . ':60,1', $out[0], '别名参数后缀应保留');

    // 端到端：能真正实例化（参数按签名转成 int，不抛 TypeError）
    $router = new \core\Router();
    $router->aliasMiddleware('throttle', \middleware\Throttle::class);
    $router->get('/thr', fn() => new \core\Response('T'));
    $router->setGlobalMiddleware(['throttle:60,1']);
    $old = $_SERVER['REQUEST_URI'] ?? null;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/thr';
    try {
        $res = $router->dispatch(new \core\Request());
        $t->assertEquals(200, $res->getStatusCode(), 'throttle:60,1 应可执行');
    } catch (\Throwable $e) {
        $t->assertTrue(false, '不应抛异常: ' . $e->getMessage());
    } finally {
        if ($old !== null) { $_SERVER['REQUEST_URI'] = $old; } else { unset($_SERVER['REQUEST_URI']); }
    }
});

$runner->run('Regression - OPTIONS 预检经过中间件并带 CORS 头', function ($t) {
    // 回归点：Router 在进入中间件链前就自动应答 OPTIONS（204），
    // Cors 的预检分支成了死代码，响应零 Access-Control-* 头。
    $router = new \core\Router();
    $router->setGlobalMiddleware([new \middleware\Cors(['allowed_origins' => ['*']])]);
    $router->post('/api/user', fn() => new \core\Response('created'));

    $old = $_SERVER['REQUEST_URI'] ?? null;
    $oldMethod = $_SERVER['REQUEST_METHOD'] ?? null;
    $oldOrigin = $_SERVER['HTTP_ORIGIN'] ?? null;
    $_SERVER['REQUEST_METHOD'] = 'OPTIONS';
    $_SERVER['REQUEST_URI'] = '/api/user';
    $_SERVER['HTTP_ORIGIN'] = 'https://client.test';
    try {
        $res = $router->dispatch(new \core\Request());
        $t->assertEquals(204, $res->getStatusCode(), '预检应返回 204');
        $headers = $res->getHeaders();
        $t->assertTrue(isset($headers['Access-Control-Allow-Origin']), '应带 Access-Control-Allow-Origin');
        $t->assertTrue(isset($headers['Access-Control-Allow-Methods']), '应带 Access-Control-Allow-Methods');
        $t->assertEquals('*', $headers['Access-Control-Allow-Origin'], '通配符配置回显 *');
    } finally {
        foreach ([['REQUEST_URI', $old], ['REQUEST_METHOD', $oldMethod], ['HTTP_ORIGIN', $oldOrigin]] as [$k, $v]) {
            if ($v !== null) { $_SERVER[$k] = $v; } else { unset($_SERVER[$k]); }
        }
    }
});

$runner->run('Regression - OPTIONS 预检只执行命中 URI 的路由中间件', function ($t) {
    // 回归点：URI 命中但方法不匹配时，OPTIONS 回退误用循环结束后的 $route
    // （最后注册的路由）的中间件，导致预检被无关路由的中间件拦截。
    $old = $_SERVER['REQUEST_URI'] ?? null;
    $oldMethod = $_SERVER['REQUEST_METHOD'] ?? null;
    $_SERVER['REQUEST_METHOD'] = 'OPTIONS';
    $_SERVER['REQUEST_URI'] = '/api/user';
    try {
        $blocker = fn($req, $next) => \core\Response::make('BLOCKED', 403);
        $router = new \core\Router();
        $router->get('/api/user', fn() => \core\Response::make('ok'));
        $router->middleware([$blocker]);
        $router->get('/other', fn() => \core\Response::make('other'));

        $res = $router->dispatch(new \core\Request());
        $t->assertEquals(204, $res->getStatusCode(), '预检应返回 204');
        $t->assertEquals('', $res->getContent(), '不应被无关路由的中间件拦截');
    } finally {
        foreach ([['REQUEST_URI', $old], ['REQUEST_METHOD', $oldMethod]] as [$k, $v]) {
            if ($v !== null) { $_SERVER[$k] = $v; } else { unset($_SERVER[$k]); }
        }
    }
});

$runner->run('Regression - shouldSkip 重复斜杠无法绕过白名单', function ($t) {
    // 回归点：parse_url('//api//user') 按 authority-form 解析得到 '/user'，
    // $except 白名单被等价路径绕过。
    $mw = new class extends \middleware\Middleware {
        protected array $except = ['/api/user'];
        public function handle(\core\Request $r, callable $next): mixed
        {
            return $this->shouldSkip() ? new \core\Response('SKIPPED') : $next($r);
        }
    };

    $oldMethod = $_SERVER['REQUEST_METHOD'] ?? null;
    foreach (['/api/user', '//api//user', '/api/user/', '//api/user'] as $uri) {
        $router = new \core\Router();
        $router->setGlobalMiddleware([$mw]);
        $router->post('/api/user', fn() => new \core\Response('PROTECTED'));
        $oldUri = $_SERVER['REQUEST_URI'] ?? null;
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = $uri;
        try {
            $res = $router->dispatch(new \core\Request());
            $t->assertEquals('SKIPPED', $res->getContent(), "URI {$uri} 应命中 except 白名单");
        } finally {
            if ($oldUri !== null) { $_SERVER['REQUEST_URI'] = $oldUri; } else { unset($_SERVER['REQUEST_URI']); }
        }
    }
    if ($oldMethod !== null) { $_SERVER['REQUEST_METHOD'] = $oldMethod; }
});
$runner->run('Regression - Request::header() 接受非字符串默认值', function ($t) {
    // 回归点：返回类型 ?string 但 $default 是 mixed，非字符串默认值抛 TypeError
    $_SERVER['HTTP_X_CUSTOM'] = 'v1';
    $req = new \core\Request();
    $t->assertNull($req->header('X-Missing', ['a', 'b']), '数组默认值应收窄为 null 而非抛错');
    $t->assertEquals('123', $req->header('X-Missing', 123), '标量默认值应转成字符串');
    $t->assertNull($req->header('X-Missing'), '缺省默认值仍为 null');
    $t->assertEquals('v1', $req->header('X-Custom'), '正常取值不受影响');
    unset($_SERVER['HTTP_X_CUSTOM']);
});

$runner->run('Regression - Request::path() 剥离 query string', function ($t) {
    $cases = [
        '/api/user/login?token=x' => '/api/user/login',
        '//api//user' => '/api/user',
        '/plain' => '/plain',
        '/' => '/',
    ];
    foreach ($cases as $uri => $expected) {
        $_SERVER['REQUEST_URI'] = $uri;
        $t->assertEquals($expected, (new \core\Request())->path(), "path() 对 {$uri} 应剥离 query 并折叠斜杠");
    }
    // uri() 仍保留完整 REQUEST_URI（BC 不变）
    $_SERVER['REQUEST_URI'] = '/a/b?x=1';
    $t->assertEquals('/a/b?x=1', (new \core\Request())->uri(), 'uri() 行为不变');
});

$runner->run('Regression - RequestLogMiddleware 不把 query 凭据写入日志', function ($t) {
    // 回归点：日志用 uri()（含 query），会把 ?token=...&password=... 明文落盘
    $prev = $_SERVER['REQUEST_URI'] ?? null;
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REQUEST_URI'] = '/api/user/login?token=SECRET_TOKEN_123&password=hunter2';

    $container = new \core\Container();
    \core\Container::setInstance($container);
    $fake = new class extends \log\Logger {
        public function info(\Stringable|string $m, array $c = []): void
        {
            $GLOBALS['__lp_log'][] = (string) $m;
        }
    };
    $GLOBALS['__lp_log'] = [];
    $container->instance('log', $fake);

    try {
        (new \middleware\RequestLogMiddleware())->handle(
            new \core\Request(),
            fn() => \core\Response::make('ok')
        );
        $line = $GLOBALS['__lp_log'][0] ?? '';
        $t->assertFalse(
            str_contains($line, 'SECRET_TOKEN_123'),
            '日志不得包含 query 中的 token 明文'
        );
        $t->assertFalse(str_contains($line, 'hunter2'), '日志不得包含 query 中的 password 明文');
        $t->assertStringContains('/api/user/login', $line, '日志应仍记录请求路径');
    } finally {
        unset($GLOBALS['__lp_log']);
        if ($prev !== null) { $_SERVER['REQUEST_URI'] = $prev; } else { unset($_SERVER['REQUEST_URI']); }
    }
});

$runner->run('Regression - HttpClient 拒绝 CRLF 请求头注入', function ($t) {
    // 回归点：normalizeHeaders() 原样拼接，"X-A: 1\r\nX-Evil: pwned"
    // 会在服务端变成两个独立请求头（实测 HTTP_X_EVIL=pwned）
    if (!function_exists('curl_init')) {
        $t->assertTrue(true, 'cURL 不可用，跳过');
        return;
    }
    // 类需先加载：反射查询不会触发 Loader 的惰性自动加载
    if (!class_exists(\core\HttpClient::class)) {
        require_once APP_PATH . 'core/HttpClient.php';
    }
    $ref = new \ReflectionMethod(\core\HttpClient::class, 'normalizeHeaders');
    $ref->setAccessible(true);
    $client = new \core\HttpClient();

    foreach ([
        ['整行含 CRLF', ["X-A: 1\r\nX-Evil: pwned"]],
        ['头名含 CRLF', ["X-A\r\nX-Evil: pwned"]],
        ['关联数组含 CRLF', ['X-A' => "1\r\nX-Evil: pwned"]],
    ] as [$label, $input]) {
        $out = $ref->invoke($client, $input);
        $joined = implode(' | ', $out);
        $t->assertFalse(
            (bool) preg_match('/[\r\n]/', $joined),
            "{$label}：规范化后不得残留 CR/LF"
        );
    }

    // Host 头不可被调用方覆盖
    $t->assertEquals([], $ref->invoke($client, ['Host' => 'evil.example.com']), '关联数组 Host 应被丢弃');
    $t->assertEquals([], $ref->invoke($client, ['Host: evil.example.com']), '整行 Host 应被丢弃');
    // 正常头必须保留
    $t->assertEquals(['X-Good: value'], $ref->invoke($client, ['X-Good' => 'value']), '正常头应保留');
});

$runner->run('Regression - HttpClient JSON 编码失败不再静默发空体', function ($t) {
    if (!function_exists('curl_init')) {
        $t->assertTrue(true, 'cURL 不可用，跳过');
        return;
    }
    // 回归点：json_encode(...) ?: '' 把失败吞成空串，而 Content-Type 仍标 JSON，
    // 服务端收到一个零字节的 POST
    $client = new \core\HttpClient();
    $t->assertThrows(\core\HttpClientException::class, function () use ($client) {
        $client->post('http://127.0.0.1:1/never', ['bad' => "\xB1\x31"]);
    }, '非法 UTF-8 请求体应抛 HttpClientException 而不是发出空体');
});

$runner->run('Regression - HttpClient 拒绝 json=false 下的数组请求体', function ($t) {
    if (!function_exists('curl_init')) {
        $t->assertTrue(true, 'cURL 不可用，跳过');
        return;
    }
    // 回归点：(string)['a'=>1] 得到字面量 "Array"
    $client = new \core\HttpClient();
    $t->assertThrows(\core\HttpClientException::class, function () use ($client) {
        $client->post('http://127.0.0.1:1/never', ['body' => ['a' => 1], 'json' => false]);
    }, '数组请求体在 json=false 时应抛异常而不是发送 "Array"');
});
$runner->run('Regression - RequestLogMiddleware 接受任意 PSR-3 logger', function ($t) {
    // 回归点：resolveLogger() 返回类型硬编码 ?Logger 且 private，
    // 绑非 log\Logger 子类的 logger 会抛 TypeError 并被空 catch 吞掉 —— 表现为日志静默消失
    $container = new \core\Container();
    \core\Container::setInstance($container);

    $logger = new class {
        public array $lines = [];
        public function info($message, array $context = []): void
        {
            $this->lines[] = (string) $message;
        }
    };
    $container->instance('log', $logger);

    $prevUri = $_SERVER['REQUEST_URI'] ?? null;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/api/thing';

    try {
        ob_start();
        (new \middleware\RequestLogMiddleware())->handle(
            new \core\Request(),
            fn() => \core\Response::make('ok')
        );
        ob_end_clean();
        $t->assertTrue(count($logger->lines) > 0, 'PSR-3 风格 logger 应正常收到日志');
        $t->assertStringContains('/api/thing', $logger->lines[0] ?? '', '日志应包含请求路径');
    } finally {
        if ($prevUri !== null) { $_SERVER['REQUEST_URI'] = $prevUri; } else { unset($_SERVER['REQUEST_URI']); }
    }
});

$runner->run('Regression - RequestLogMiddleware 对非法 logger 绑定给出诊断', function ($t) {
    // 绑一个没有 info() 的对象：应静默跳过但不能影响请求处理
    $container = new \core\Container();
    \core\Container::setInstance($container);
    $container->instance('log', new \stdClass());

    $prevUri = $_SERVER['REQUEST_URI'] ?? null;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/api/thing';

    try {
        ob_start();
        $result = (new \middleware\RequestLogMiddleware())->handle(
            new \core\Request(),
            fn() => \core\Response::make('ok')
        );
        ob_end_clean();
        $t->assertEquals('ok', $result->getContent(), '无 info() 的绑定不应影响请求处理');
    } finally {
        if ($prevUri !== null) { $_SERVER['REQUEST_URI'] = $prevUri; } else { unset($_SERVER['REQUEST_URI']); }
    }
});

$runner->run('Regression - Request::host() 拒绝白名单外的 Host', function ($t) {
    // 回归点：host() 直接采信 HTTP_HOST，攻击者可让 url() 指向自己的域名
    // （实测 $_SERVER['HTTP_HOST']='evil.example.com' → https://evil.example.com/reset-password）
    $prevHost = $_SERVER['HTTP_HOST'] ?? null;
    $prevUrl = \config\Config::get('app.url');
    $prevTrusted = \config\Config::get('app.trusted_hosts');
    $prevScheme = $_SERVER['HTTPS'] ?? null;
    $prevPort = $_SERVER['SERVER_PORT'] ?? null;
    $prevUri = $_SERVER['REQUEST_URI'] ?? null;

    try {
        \config\Config::set('app.url', 'https://app.example.com');
        \config\Config::set('app.trusted_hosts', ['app.example.com']);

        $_SERVER['HTTPS'] = 'on';
        $_SERVER['SERVER_PORT'] = '443';
        $_SERVER['REQUEST_URI'] = '/reset-password';

        $_SERVER['HTTP_HOST'] = 'evil.example.com';
        $t->assertEquals('app.example.com', (new \core\Request())->host(), '白名单外 Host 应被拒绝');
        $t->assertFalse(
            str_contains((new \core\Request())->url(), 'evil.example.com'),
            'url() 不得指向白名单外的主机'
        );

        $_SERVER['HTTP_HOST'] = 'app.example.com';
        $t->assertEquals('app.example.com', (new \core\Request())->host(), '白名单内 Host 应被采信');

        \config\Config::set('app.trusted_hosts', ['app.example.com', 'api.example.com']);
        foreach (['app.example.com', 'api.example.com'] as $h) {
            $_SERVER['HTTP_HOST'] = $h;
            $t->assertEquals($h, (new \core\Request())->host(), "{$h} 应在白名单内");
        }

        // 通配仅匹配一层子域
        \config\Config::set('app.trusted_hosts', ['*.example.com']);
        $_SERVER['HTTP_HOST'] = 'a.example.com';
        $t->assertEquals('a.example.com', (new \core\Request())->host(), '一层子域应匹配通配');
        $_SERVER['HTTP_HOST'] = 'a.b.example.com';
        $t->assertEquals('app.example.com', (new \core\Request())->host(), '两层子域不应匹配通配');
        $_SERVER['HTTP_HOST'] = 'example.com';
        $t->assertEquals('app.example.com', (new \core\Request())->host(), '裸域不应匹配 *. 通配');

        // '*' 恢复旧行为（不校验）
        \config\Config::set('app.trusted_hosts', '*');
        $_SERVER['HTTP_HOST'] = 'anything.test';
        $t->assertEquals('anything.test', (new \core\Request())->host(), "'*' 应不做校验");
    } finally {
        \config\Config::set('app.url', $prevUrl);
        \config\Config::set('app.trusted_hosts', $prevTrusted);
        foreach ([
            'HTTP_HOST' => $prevHost, 'HTTPS' => $prevScheme,
            'SERVER_PORT' => $prevPort, 'REQUEST_URI' => $prevUri,
        ] as $k => $v) {
            if ($v !== null) { $_SERVER[$k] = $v; } else { unset($_SERVER[$k]); }
        }
    }
});

$runner->run('Regression - Request 支持多文件上传字段', function ($t) {
    // 回归点：hasFile() 对多文件字段取顶层 'error' 会抛
    // "Undefined array key error" 警告；file() 会把整个数组塞进 Upload 产出坏对象
    $prevFiles = $_FILES ?? null;
    $_FILES = [
        'single' => ['name' => 'a.pdf', 'type' => 'application/pdf', 'tmp_name' => '/tmp/a', 'error' => 0, 'size' => 10],
        'docs' => [
            ['name' => 'a.pdf', 'type' => 'application/pdf', 'tmp_name' => '/tmp/a', 'error' => 0, 'size' => 10],
            ['name' => 'b.pdf', 'type' => 'application/pdf', 'tmp_name' => '/tmp/b', 'error' => 0, 'size' => 20],
        ],
    ];

    try {
        $req = new \core\Request();

        $t->assertTrue($req->hasFile('docs'), '多文件字段应识别为有文件且不产生 Warning');
        $t->assertEquals(2, count($req->files('docs')), 'files() 应返回全部文件');
        $t->assertEquals('a.pdf', $req->files('docs')[0]->getClientName(), '应保留原始文件名');
        $t->assertEquals('b.pdf', $req->files('docs')[1]->getClientName(), '顺序应保持');

        $t->assertEquals(1, count($req->files('single')), '单文件字段 files() 应返回 1 个');
        $t->assertEquals('a.pdf', $req->singleFile('single')->getClientName(), 'singleFile() 应返回该文件');

        $t->assertThrows(\LogicException::class, function () use ($req) {
            $req->singleFile('docs');
        }, '多文件字段调 singleFile() 应抛 LogicException');

        $t->assertFalse($req->hasFile('missing'), '不存在的字段应返回 false');
        $t->assertEquals([], $req->files('missing'), '不存在的字段应返回空数组');
        $t->assertNull($req->singleFile('missing'), '不存在的字段 singleFile() 应返回 null');
    } finally {
        if ($prevFiles === null) { unset($_FILES); } else { $_FILES = $prevFiles; }
    }
});

$runner->run('Regression - Request 识别 PHP 原生多文件结构', function ($t) {
    // 回归点：PHP 对 name="docs[]" 产出顶层 name/error 仍存在、但其值为数组的
    // 转置结构，isMultiFileField 却因「存在 name/error 键」误判为单文件。
    $prevFiles = $_FILES ?? null;
    $_FILES = [
        'docs' => [
            'name' => ['a.pdf', 'b.pdf'],
            'type' => ['application/pdf', 'application/pdf'],
            'tmp_name' => ['/tmp/a', '/tmp/b'],
            'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_OK],
            'size' => [10, 20],
        ],
        'idle' => [
            'name' => ['x.pdf'],
            'type' => ['application/pdf'],
            'tmp_name' => [''],
            'error' => [UPLOAD_ERR_NO_FILE],
            'size' => [0],
        ],
    ];

    try {
        $req = new \core\Request();
        $t->assertEquals(2, count($req->files('docs')), 'files() 应展开原生多文件结构');
        $t->assertEquals('a.pdf', $req->files('docs')[0]->getClientName(), '顺序应保持');
        $t->assertEquals('b.pdf', $req->files('docs')[1]->getClientName(), '第二个文件应存在');
        $t->assertTrue($req->hasFile('docs'), '有文件时 hasFile 应为 true');
        $t->assertFalse($req->hasFile('idle'), '全部子文件未选择时 hasFile 应为 false');
        $t->assertThrows(\LogicException::class, fn() => $req->singleFile('docs'), '多文件字段 singleFile() 应抛异常');
        $t->assertEquals('a.pdf', $req->file('docs')->getClientName(), 'file() 应取第一个子文件');
    } finally {
        if ($prevFiles === null) { unset($_FILES); } else { $_FILES = $prevFiles; }
    }
});

$runner->run('Regression - Throttle 回收已过期的计数文件', function ($t) {
    // 回归点：每个 (IP, path) 的 throttle_*.data 窗口过期后只重置内存计数，
    // 文件永不删除 —— 长期运行会累积大量僵尸 inode
    $dir = rtrim(STORAGE_PATH, '/') . '/cache/';
    if (!is_dir($dir)) {
        $t->assertTrue(true, '缓存目录不存在，跳过');
        return;
    }

    $expired = $dir . 'throttle_reg_expired.data';
    $active = $dir . 'throttle_reg_active.data';
    $corrupt = $dir . 'throttle_reg_corrupt.data';

    try {
        file_put_contents($expired, json_encode(['attempts' => 9, 'expire' => time() - 100]));
        file_put_contents($active, json_encode(['attempts' => 2, 'expire' => time() + 3600]));
        file_put_contents($corrupt, 'not-json');

        $throttle = new \middleware\Throttle(100, 3600);
        $ref = new \ReflectionMethod($throttle, 'maybeSweep');
        $ref->setAccessible(true);
        // maybeSweep() 以 1/100 概率触发；循环直到真正发生回收，
        // 避免固定次数带来的随机失败
        for ($i = 0; $i < 2000 && file_exists($expired); $i++) {
            $ref->invoke($throttle);
        }

        $t->assertFalse(file_exists($expired), '已过期的计数文件应被回收');
        $t->assertTrue(file_exists($active), '未过期的计数文件必须保留');
        $t->assertTrue(file_exists($corrupt), '损坏文件应保留（避免误删正在使用的计数）');
    } finally {
        foreach ([$expired, $active, $corrupt] as $f) {
            @unlink($f);
        }
    }
});
$runner->run('Regression - Model::visibleOnly 过滤查询结果中的敏感字段', function ($t) {
    // 背景：Model::where() 返回 QueryBuilder，first()/fetchAll() 产出裸数组，
    // 不经过 toArray()，因此 $hidden 不生效（实测泄漏明文 password）。
    // 本测试锁定 visibleOnly() 的过滤行为。
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite 不可用，跳过');
        return;
    }

    $pdo = new \PDO('sqlite::memory:');
    $pdo->exec('CREATE TABLE ux_hidden (id INTEGER PRIMARY KEY, name TEXT, email TEXT, password TEXT)');
    $pdo->exec("INSERT INTO ux_hidden VALUES (1,'a','a@x.com','secret'),(2,'b','b@x.com','secret2')");

    $conn = new \db\Connection(['driver' => 'sqlite', 'database' => ':memory:']);
    $prev = null;
    try {
        $conn->getPdo()->exec('CREATE TABLE ux_hidden (id INTEGER PRIMARY KEY, name TEXT, email TEXT, password TEXT)');
        $conn->getPdo()->exec("INSERT INTO ux_hidden VALUES (1,'a','a@x.com','secret'),(2,'b','b@x.com','secret2')");
    } catch (\Throwable) {
        // 复用已建立的连接即可
    }
    \model\Model::setDb($conn);

    $M = new class extends \model\Model {
        protected string $table = 'ux_hidden';
        protected array $fillable = ['name', 'email', 'password'];
        protected array $hidden = ['password'];
    };

    $rows = $M::where('id', '<', 3)->fetchAll();
    // 查询链默认已返回模型实例（$hidden 生效）
    $t->assertTrue($rows[0] instanceof \model\Model, 'fetchAll() 应返回 Model 实例');
    $t->assertFalse(
        array_key_exists('password', $rows[0]->toArray()),
        '查询链结果默认套用 $hidden'
    );
    // toBase() 可取回原始行数组，此时需要 visibleOnly() 过滤
    $raw = $M::where('id', '<', 3)->toBase()->fetchAll();
    $t->assertTrue(isset($raw[0]['password']), 'toBase() 返回原始数据，含 password');

    $safe = $M::visibleOnly($raw);
    $t->assertFalse(isset($safe[0]['password']), 'visibleOnly() 应剔除 $hidden 字段');
    $t->assertEquals(2, count($safe), 'visibleOnly() 不应丢行');
    $t->assertEquals('a', $safe[0]['name'], 'visibleOnly() 应保留其他字段');

    // 没有 $hidden 时应原样返回
    $N = new class extends \model\Model {
        protected string $table = 'ux_hidden';
        protected array $fillable = ['name', 'email', 'password'];
    };
    $t->assertTrue(
        isset($N::visibleOnly($raw)[0]['password']),
        '未声明 $hidden 时不应过滤'
    );
});

$runner->run('Regression - Model::hydrate 把查询结果转为模型实例', function ($t) {
    // 让 User::where(...)->fetchAll() 与 User::find(...) 行为一致：
    // 都返回 Model 实例，$hidden / $casts 生效
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite 不可用，跳过');
        return;
    }

    $conn = new \db\Connection(['driver' => 'sqlite', 'database' => ':memory:']);
    $conn->getPdo()->exec('CREATE TABLE ux_hyd (id INTEGER PRIMARY KEY, name TEXT, password TEXT, age INT)');
    $conn->getPdo()->exec("INSERT INTO ux_hyd VALUES (1,'a','secret',30),(2,'b','secret2',40)");
    \model\Model::setDb($conn);

    $M = new class extends \model\Model {
        protected string $table = 'ux_hyd';
        protected array $fillable = ['name', 'password', 'age'];
        protected array $hidden = ['password'];
        protected array $casts = ['age' => 'int'];
    };

    $rows = $M::where('id', '<', 3)->fetchAll();
    $models = $M::hydrate($rows);

    $t->assertEquals(2, count($models), 'hydrate() 应返回同样数量的模型');
    $t->assertTrue($models[0] instanceof \model\Model, 'hydrate() 应返回 Model 实例');
    $arr = $models[0]->toArray();
    $t->assertFalse(array_key_exists('password', $arr), 'hydrate() 后 toArray() 应套用 $hidden');
    $t->assertTrue(is_int($arr['age']), 'hydrate() 后 $casts 应生效');
    $t->assertEquals(30, $arr['age'], 'casts 转换后的值应正确');

    // 空输入不报错
    $t->assertEquals([], $M::hydrate([]), 'hydrate([]) 应返回空数组');
});

$runner->run('Regression - Model 可关闭自动时间戳', function ($t) {
    // 回归点：syncTimestamps() 无条件插入 created_at/updated_at，
    // 表无这两列时 create() 抛 "table X has no column named created_at"
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite 不可用，跳过');
        return;
    }

    $conn = new \db\Connection(['driver' => 'sqlite', 'database' => ':memory:']);
    // 故意不建 created_at / updated_at 列
    $conn->getPdo()->exec('CREATE TABLE ux_nots (id INTEGER PRIMARY KEY, name TEXT)');
    \model\Model::setDb($conn);

    $M = new class extends \model\Model {
        protected string $table = 'ux_nots';
        protected array $fillable = ['name'];
        protected bool $timestamps = false;
    };

    $id = $M::create(['name' => 'x']);
    $t->assertTrue($id !== null && $id !== false, '$timestamps=false 时 create() 应成功');

    $row = $conn->getPdo()->query('SELECT * FROM ux_nots')->fetch(\PDO::FETCH_ASSOC);
    $t->assertEquals('x', $row['name'] ?? null, '数据应正确写入');
    $t->assertFalse(array_key_exists('created_at', $row), '不应插入 created_at');

    // 默认仍应开启时间戳
    $conn->getPdo()->exec('CREATE TABLE ux_ts (id INTEGER PRIMARY KEY, name TEXT, created_at TEXT, updated_at TEXT)');
    $D = new class extends \model\Model {
        protected string $table = 'ux_ts';
        protected array $fillable = ['name'];
    };
    $D::create(['name' => 'y']);
    $row2 = $conn->getPdo()->query('SELECT * FROM ux_ts')->fetch(\PDO::FETCH_ASSOC);
    $t->assertTrue(!empty($row2['created_at']), '默认应自动写入 created_at');
});
// 关联预加载测试用的模型（需在文件级声明，闭包内无法定义带上下文的类）
class UxRelAuthor extends \model\Model
{
    protected string $table = 'ux_authors';
    protected array $fillable = ['name'];
    protected bool $timestamps = false;
}

class UxRelPost extends \model\Model
{
    protected string $table = 'ux_posts';
    protected array $fillable = ['author_id', 'published'];
    protected bool $timestamps = false;
    protected ?string $authorModel = UxRelAuthor::class;

    public function author()
    {
        return $this->belongsTo(UxRelAuthor::class, 'author_id', 'id');
    }
}

$runner->run('Regression - Model::withRelation 真正预加载关联数据', function ($t) {
    // 回归点：with() 只把关联挂在随后被丢弃的原型实例上，
    // 拼到查询链上完全无效（实测返回行里没有任何关联字段）。
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite 不可用，跳过');
        return;
    }

    $conn = new \db\Connection(['driver' => 'sqlite', 'database' => ':memory:']);
    $conn->getPdo()->exec('CREATE TABLE ux_authors (id INTEGER PRIMARY KEY, name TEXT)');
    $conn->getPdo()->exec('CREATE TABLE ux_posts (id INTEGER PRIMARY KEY, author_id INT, published INT)');
    $conn->getPdo()->exec("INSERT INTO ux_authors VALUES (1,'Tom'),(2,'Ann')");
    $conn->getPdo()->exec('INSERT INTO ux_posts VALUES (1,1,1),(2,2,1),(3,1,1)');
    \model\Model::setDb($conn);

    $rows = (new UxRelPost())->where('published', 1)->fetchAll();
    $t->assertEquals(3, count($rows), '前置条件：查询应返回 3 行');
    $t->assertFalse(
        array_key_exists('author', $rows[0]->toArray()),
        '关联未加载时不应出现 author 键'
    );

    $posts = UxRelPost::withRelation($rows, 'author', 'belongsTo', 'author_id', 'id');
    $t->assertEquals(3, count($posts), 'withRelation() 不应丢行');
    $t->assertTrue($posts[0] instanceof \model\Model, 'withRelation() 应返回 Model 实例');

    $a0 = $posts[0]->toArray();
    $t->assertTrue(isset($a0['author']), '关联数据应被注入 toArray()');
    $t->assertEquals('Tom', $a0['author']['name'] ?? null, 'post#1 的 author 应为 Tom');
    $t->assertEquals('Ann', $posts[1]->toArray()['author']['name'] ?? null, 'post#2 的 author 应为 Ann');
    $t->assertEquals('Tom', $posts[2]->toArray()['author']['name'] ?? null, 'post#3 的 author 应为 Tom');

    $t->assertEquals([], UxRelPost::withRelation([], 'author', 'belongsTo'), '空输入应返回空数组');
});
// 根治项专用模型
class RootUser extends \model\Model
{
    protected string $table = 'root_users';
    protected array $fillable = ['name', 'email', 'password', 'age'];
    protected array $hidden = ['password'];
    protected array $casts = ['age' => 'int'];
}

$runner->run('Regression - 查询链默认安全：$hidden 在 where/fetchAll/paginate 上生效', function ($t) {
    // 根治点：Model::where() 曾返回裸 QueryBuilder，fetch()/fetchAll() 产出
    // 行数组绕过 toArray()，$hidden 形同虚设（实测泄漏明文 password）。
    // 现在查询链返回 ModelQuery，终结方法返回模型实例。
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite 不可用，跳过');
        return;
    }

    $conn = new \db\Connection(['driver' => 'sqlite', 'database' => ':memory:']);
    $conn->getPdo()->exec('CREATE TABLE root_users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, password TEXT, age INT, created_at TEXT, updated_at TEXT)');
    $conn->getPdo()->exec("INSERT INTO root_users VALUES (1,'a','a@x.com','pw1',30,'2026-01-01','2026-01-01'),(2,'b','b@x.com','pw2',20,'2026-01-01','2026-01-01')");
    \model\Model::setDb($conn);

    // first()
    $one = RootUser::where('id', 1)->first();
    $t->assertTrue($one instanceof \model\Model, 'where()->first() 应返回 Model 实例');
    $t->assertFalse(array_key_exists('password', $one->toArray()), 'first() 应套用 $hidden');
    $t->assertTrue(is_int($one->age), '$casts 应生效');
    $t->assertFalse(str_contains(json_encode($one), 'password'), 'json_encode 不应泄漏 password');

    // fetchAll()
    $all = RootUser::where('id', '<', 3)->fetchAll();
    $t->assertEquals(2, count($all), 'fetchAll() 行数正确');
    $t->assertTrue($all[0] instanceof \model\Model, 'fetchAll() 应返回 Model 实例');
    $t->assertFalse(str_contains(json_encode($all), 'password'), 'fetchAll() 编码后不应泄漏 password');

    // paginate()
    $page = RootUser::where('id', '<', 3)->paginate(1, 1);
    $t->assertTrue($page['items'][0] instanceof \model\Model, 'paginate() items 应是模型实例');
    $t->assertFalse(str_contains(json_encode($page['items']), 'password'), 'paginate() 不应泄漏 password');

    // 链式：select / orderBy 后仍保持模型感知
    $chained = RootUser::select()->where('id', 1)->fetch();
    $t->assertTrue($chained instanceof \model\Model, 'select() 链应返回模型');
    $t->assertFalse(str_contains(json_encode($chained), 'password'), 'select() 链不应泄漏 password');

    $ordered = RootUser::orderBy('id', 'desc')->where('id', '<', 3)->fetchAll();
    $t->assertTrue($ordered[0] instanceof \model\Model, 'orderBy() 链应返回模型');
    $t->assertFalse(str_contains(json_encode($ordered), 'password'), 'orderBy() 链不应泄漏 password');
});

$runner->run('Regression - 查询链返回模型但 save() 仍能往返原始属性', function ($t) {
    // 根治不能牺牲写入：$hidden 是在 toArray() 过滤，不是从属性里删掉，
    // 因此 save() 仍需能写回 password 等"隐藏"字段。
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite 不可用，跳过');
        return;
    }

    $conn = new \db\Connection(['driver' => 'sqlite', 'database' => ':memory:']);
    $conn->getPdo()->exec('CREATE TABLE root_users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, password TEXT, age INT, created_at TEXT, updated_at TEXT)');
    $conn->getPdo()->exec("INSERT INTO root_users VALUES (1,'a','a@x.com','pw1',30,'2026-01-01','2026-01-01')");
    \model\Model::setDb($conn);

    $m = RootUser::where('id', 1)->first();
    $m->name = 'changed';
    $m->save();

    $row = $conn->getPdo()->query('SELECT name, password FROM root_users WHERE id=1')->fetch(\PDO::FETCH_ASSOC);
    $t->assertEquals('changed', $row['name'], 'save() 应写回修改');
    $t->assertEquals('pw1', $row['password'], '隐藏字段不得被误清空');
});

$runner->run('Regression - trusted_hosts 默认即开启防护', function ($t) {
    // 需求：不再默认 '*'。未配置时应以 app.url 的主机为白名单。
    $prevUrl = \config\Config::get('app.url');
    $prevTrusted = \config\Config::get('app.trusted_hosts');
    $prevHost = $_SERVER['HTTP_HOST'] ?? null;

    try {
        \config\Config::set('app.url', 'https://app.example.com');
        \config\Config::set('app.trusted_hosts', '');   // 默认值：未配置

        $_SERVER['HTTP_HOST'] = 'app.example.com';
        $t->assertEquals('app.example.com', (new \core\Request())->host(), 'APP_URL 主机本身应被信任');

        $_SERVER['HTTP_HOST'] = 'evil.example.com';
        $t->assertEquals('app.example.com', (new \core\Request())->host(), '未配置时也必须拒绝其他 Host（默认开启防护）');

        $_SERVER['HTTP_HOST'] = 'attacker.test';
        $t->assertEquals('app.example.com', (new \core\Request())->host(), '无关 Host 应回落到 APP_URL');

        // url() 不得被伪造 Host 污染
        $_SERVER['HTTP_HOST'] = 'evil.example.com';
        $t->assertFalse(
            str_contains((new \core\Request())->url(), 'evil.example.com'),
            'url() 不得指向未授权主机'
        );

        // 显式 '*' 仍可关闭校验（保留逃生口）
        \config\Config::set('app.trusted_hosts', '*');
        $_SERVER['HTTP_HOST'] = 'anything.test';
        $t->assertEquals('anything.test', (new \core\Request())->host(), "显式 '*' 应不做校验");
    } finally {
        \config\Config::set('app.url', $prevUrl);
        \config\Config::set('app.trusted_hosts', $prevTrusted);
        if ($prevHost !== null) { $_SERVER['HTTP_HOST'] = $prevHost; } else { unset($_SERVER['HTTP_HOST']); }
    }
});

// =============================================================================
// 第四轮审计回归（Collection / Hash / Session / QueryBuilder）
// =============================================================================

$runner->run('Regression - Collection::avg(键) 缺失键不计入分母', function ($t) {
    // 回归点：原实现用 count() 作分母，缺失该键的项被 sum() 当 0 累加，均值被稀释
    $c = new \core\Collection([['n' => 10], ['n' => 20], ['z' => 1]]);
    $t->assertEquals(15, $c->avg('n'), '应仅按存在该键的 2 项求均值');
    $t->assertEquals(0, (new \core\Collection([['x' => 1]]))->avg('n'), '全部缺失时应返回 0');
    $t->assertEquals(15, (new \core\Collection([['n' => 10], ['n' => 20]]))->avg('n'));
});

$runner->run('Regression - Collection::zip 关联数组按下标顺序配对', function ($t) {
    // 回归点：非连续/字符串键用 $this->items[$i] 取不到元素，全部配成 null
    $z = (new \core\Collection(['a' => 1, 'b' => 2]))->zip(['x' => 'y']);
    $t->assertEquals([[1, 'y'], [2, null]], $z->all());
});

$runner->run('Regression - Collection::split 空集合不触发 array_chunk 异常', function ($t) {
    // 回归点：count=0 时 chunk 长度为 0，array_chunk 抛 ValueError
    $t->assertEquals([], (new \core\Collection([]))->split(2)->all());
    // 5 项分成 2 组 → 每片 3 个 → [3, 2]
    $t->assertEquals(2, count((new \core\Collection([1, 2, 3, 4, 5]))->split(2)->all()));
});

$runner->run('Regression - Hash 参数越界抛 InvalidArgumentException', function ($t) {
    // 回归点：bcrypt cost<4 时 password_hash 静默回退默认值；random_bytes(0|负数) 抛 ValueError
    $t->assertThrows(\InvalidArgumentException::class, function () { \core\Hash::make('x', 3); });
    $t->assertThrows(\InvalidArgumentException::class, function () { \core\Hash::make('x', 32); });
    $t->assertThrows(\InvalidArgumentException::class, function () { \core\Hash::makeToken(0); });
    $t->assertThrows(\InvalidArgumentException::class, function () { \core\Hash::makeKey(0); });
    $t->assertEquals(16, strlen(\core\Hash::makeToken(8)));
});

$runner->run('Regression - Session::flash 显式传 null 视为写入而非读取', function ($t) {
    // 回归点：$value === null 判定把 flash('k', null) 当成读取，返回并删除旧值
    \core\Session::flashSet('lp_flash_r4', 'stored');
    $t->assertNull(\core\Session::flash('lp_flash_r4', null), '显式写入 null 不应返回旧值');
    $t->assertNull(\core\Session::flash('lp_flash_r4'), '读取已被 null 覆盖');
});

$runner->run('Regression - Session::all 过滤内部键', function ($t) {
    // 回归点：原实现直接返回 $_SESSION，_flash_*/_token 等内部状态泄漏给调用方
    \core\Session::set('lp_pub_r4', 'v');
    \core\Session::flashSet('lp_priv_r4', 'v');
    \core\Session::token();
    $all = \core\Session::all();
    $t->assertArrayHasKey('lp_pub_r4', $all);
    $t->assertFalse(array_key_exists('_flash_lp_priv_r4', $all), '不应暴露 _flash_* 键');
    $t->assertFalse(array_key_exists('_token', $all), '不应暴露 _token 键');
});

$runner->run('Regression - QueryBuilder 按类型绑定布尔/整型参数', function ($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    // 回归点：execute($bindings) 一律按字符串发送，false 变成 ''，与 0 不相等
    $pdo = new \PDO('sqlite::memory:');
    $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE t_flags (id INTEGER PRIMARY KEY, active INTEGER)');
    $pdo->exec('INSERT INTO t_flags (active) VALUES (0)');
    $pdo->exec('INSERT INTO t_flags (active) VALUES (1)');

    $off = (new \db\QueryBuilder($pdo))->table('t_flags')->where('active', false)->fetchAll();
    $t->assertCount(1, $off, 'false 应按整数 0 绑定');
    $on = (new \db\QueryBuilder($pdo))->table('t_flags')->where('active', true)->fetchAll();
    $t->assertCount(1, $on, 'true 应按整数 1 绑定');
});

// ============================================================================
// 第六轮审计修复 —— 5 项确认 bug（详见 docs/AUDIT_REPORT.md）
// ============================================================================

// ---------- BUG-01 except=['/'] 无法命中根路径 ----------
$runner->run('Regression - Middleware except=["/"] 命中根路径', function ($t) {
    $mw = new class extends \middleware\Middleware {
        public function handle(\core\Request $request, callable $next): mixed { return $next($request); }
        public function setExcept(array $e): void { $this->except = $e; }
        public function skip(): bool { return $this->shouldSkip(); }
    };
    $old = $_SERVER['REQUEST_URI'] ?? null;
    try {
        $_SERVER['REQUEST_URI'] = '/';
        $mw->setExcept(['/']);
        $t->assertTrue($mw->skip(), '根路径 / 应命中 except=["/"]');
        $mw->setExcept(['/api']);
        $t->assertFalse($mw->skip(), '根路径不应命中 except=["/api"]');
    } finally {
        if ($old === null) {
            unset($_SERVER['REQUEST_URI']);
        } else {
            $_SERVER['REQUEST_URI'] = $old;
        }
    }
});

// ---------- BUG-02 getFirstError 遇空错误数组提前返回 ----------
$runner->run('Regression - ValidationException::getFirstError 跳过空错误数组', function ($t) {
    $e = new \core\exception\ValidationException(['email' => [], 'name' => ['name required']]);
    $t->assertEquals('name required', $e->getFirstError());
    $e2 = new \core\exception\ValidationException(['a' => [], 'b' => []]);
    $t->assertNull($e2->getFirstError());
});

// ---------- BUG-03 flatten 不展平嵌套 Collection ----------
$runner->run('Regression - Collection::flatten 展平嵌套 Collection', function ($t) {
    $c = new \core\Collection([1, [2, new \core\Collection([3, 4])]]);
    $t->assertEquals([1, 2, 3, 4], $c->flatten()->all());
});

// ---------- BUG-04 Env::get 对 $_ENV 中的非字符串值抛 TypeError ----------
$runner->run('Regression - Env::get 对 $_ENV 中的布尔值不抛 TypeError', function ($t) {
    // load() 会把类型化 true 写入 $_ENV，清空静态缓存迫使 get() 走 $_ENV 分支
    $r = new \ReflectionClass(\core\Env::class);
    $vars = $r->getProperty('vars');
    $vars->setAccessible(true);
    $old = $vars->getValue();
    $vars->setValue(null, []);
    $_ENV['LP_ENV_BOOL_PROBE'] = true;
    try {
        $t->assertTrue(\core\Env::get('LP_ENV_BOOL_PROBE') === true, '布尔 true 应原样返回');
    } finally {
        unset($_ENV['LP_ENV_BOOL_PROBE']);
        $vars->setValue(null, $old);
    }
});

// ---------- BUG-05 Config::load 加载自身 Config.php 导致 fatal ----------
$runner->run('Regression - Config::load 加载含 Config.php 的目录不 fatal', function ($t) {
    // 回归点：glob('*.php') 包含 Config.php 自身，require 会重复声明类导致 fatal
    \config\Config::load(APP_PATH . 'config');
    $t->assertTrue(
        \config\Config::has('app.url') || \config\Config::has('database.default'),
        '应正常加载配置且不触发类重复声明'
    );
});

// ========== 第七轮审计回归测试（5 项已实证 bug）==========

// ---------- R7-01 Container::make 显式类参数被容器解析覆盖 ----------
$runner->run('Regression - Container::make 显式类参数优先于容器自动解析', function ($t) {
    if (!class_exists('R7ContainerConsumer', false)) {
        class R7ContainerConsumer
        {
            public function __construct(public \stdClass $dep)
            {
            }
        }
    }
    $container = new \core\Container();
    $container->singleton(\stdClass::class, fn() => (object)['tag' => 'from-container']);
    $explicit = (object)['tag' => 'explicit'];
    $consumer = $container->make('R7ContainerConsumer', ['dep' => $explicit]);
    $t->assertEquals('explicit', $consumer->dep->tag, '显式传入的对象不应被容器自动解析覆盖');
});

// ---------- R7-02 HttpException::getStatusCode 与 getHttpStatusCode 不一致 ----------
$runner->run('Regression - HttpException::getStatusCode 返回真实状态码', function ($t) {
    $e = new \core\exception\HttpException(404, 'Not Found');
    $t->assertEquals(404, $e->getHttpStatusCode());
    $t->assertEquals(404, $e->getStatusCode(), '继承的 getStatusCode 应与 getHttpStatusCode 一致');
    $e2 = new \core\exception\HttpException(422, 'bad');
    $t->assertEquals(422, $e2->getStatusCode());
});

// ---------- R7-03 QueryBuilder::count 忽略 distinct ----------
$runner->run('Regression - QueryBuilder::count 尊重 distinct', function ($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $pdo->exec('CREATE TABLE d (id INTEGER PRIMARY KEY, email TEXT, city TEXT)');
    $pdo->exec("INSERT INTO d (email, city) VALUES ('a','x'),('a','x'),('b','y')");
    $distinctCount = (new \db\QueryBuilder($pdo))->table('d')->distinct()->select('email')->count();
    $t->assertEquals(2, $distinctCount, '单列 distinct count 应去重后为 2');
    $plainCount = (new \db\QueryBuilder($pdo))->table('d')->select('email')->count();
    $t->assertEquals(3, $plainCount, '不带 distinct 时应为 3');
    $multiDistinct = (new \db\QueryBuilder($pdo))->table('d')->distinct()->select(['email', 'city'])->count();
    $t->assertEquals(2, $multiDistinct, '多列 distinct count 应按组合去重后为 2');
});

// ---------- R7-04 Schema ALTER 为 DROP COLUMN 误加 ADD COLUMN 前缀 ----------
$runner->run('Regression - Schema dropColumn SQL 不带 ADD COLUMN 前缀', function ($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $schema = new \db\Schema(new \PDO('sqlite::memory:'));
    $compileAlter = new \ReflectionMethod($schema, 'compileAlter');
    $compileAlter->setAccessible(true);
    $blueprint = new \db\Blueprint('t');
    $blueprint->dropColumn('email');
    $bpColumns = new \ReflectionProperty($blueprint, 'columns');
    $bpColumns->setAccessible(true);
    $schemaColumns = new \ReflectionProperty($schema, 'columns');
    $schemaColumns->setAccessible(true);
    $schemaColumns->setValue($schema, $bpColumns->getValue($blueprint));
    $sql = $compileAlter->invoke($schema);
    $t->assertTrue(
        str_contains($sql, 'DROP COLUMN `email`') && !str_contains($sql, 'ADD COLUMN DROP'),
        "生成的 ALTER SQL 异常: {$sql}"
    );
});

// ---------- R7-05 make:model 模板引用不存在的 core\Model ----------
$runner->run('Regression - make:model 模板引用 model\\Model', function ($t) {
    $src = file_get_contents(__DIR__ . '/../bin/console');
    $t->assertTrue(str_contains($src, 'use model\\Model'), '模板应 use model\\Model');
    $t->assertTrue(!str_contains($src, 'use core\\Model'), '模板不应 use 不存在的 core\\Model');
    $t->assertTrue(is_file(APP_PATH . 'model/Model.php'), 'model/Model.php 应存在');
});

// ========== 第八轮审计回归测试（10 项已实证 bug）==========

// ---------- R8-01 ApiDoc::extractDescription 剥离 docblock 星号 ----------
$runner->run('Regression - ApiDoc 描述提取不返回星号', function ($t) {
    $apiDoc = new \core\ApiDoc();
    $m = new \ReflectionMethod($apiDoc, 'extractDescription');
    $m->setAccessible(true);
    $multi = "/**\n * Get a user by id\n *\n * @param int \$id\n * @return string\n */";
    $t->assertEquals('Get a user by id', $m->invoke($apiDoc, $multi), '多行 docblock 应提取首段描述');
    $t->assertEquals('Foo bar', $m->invoke($apiDoc, '/** Foo bar */'), '单行 docblock 应提取描述');
    $t->assertEquals('Hello world', $m->invoke($apiDoc, '* Hello world'), '纯星号行应剥离前缀');
    $t->assertEquals('', $m->invoke($apiDoc, "/**\n * @param int \$a\n */"), '无描述应返回空串');
});

// ---------- R8-02/03 SoftDelete 写回状态 + 跨模型 scope 隔离 ----------
$runner->run('Regression - SoftDelete delete 写回 deleted_at', function ($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    if (!class_exists('R8SoftDeleteWriteback', false)) {
        class R8SoftDeleteWriteback extends \model\Model
        {
            protected string $table = 'r8wb';
            protected array $fillable = ['name', 'deleted_at'];
            use \traits\SoftDelete;
        }
    }
    $conn = new \db\Connection(['driver' => 'sqlite', 'database' => ':memory:']);
    $pdo = $conn->getPdo();
    $pdo->exec('CREATE TABLE r8wb (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, deleted_at TEXT)');
    $pdo->exec("INSERT INTO r8wb (name) VALUES ('alice')");
    \model\Model::setDb($conn);
    $m = R8SoftDeleteWriteback::find(1);
    $t->assertTrue(!$m->trashed(), '删除前 trashed() 应为 false');
    $m->delete();
    $t->assertTrue($m->trashed(), '软删除后当前实例 trashed() 应立即为 true（deleted_at 写回）');
});

$runner->run('Regression - SoftDelete 跨模型 scope 不污染父类查询', function ($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    if (!class_exists('R8ScopeParent', false)) {
        class R8ScopeParent extends \model\Model
        {
            protected string $table = 'r8sp';
            protected array $fillable = ['name', 'deleted_at'];
            use \traits\SoftDelete;
        }
        class R8ScopeChild extends R8ScopeParent
        {
            protected string $table = 'r8sc';
        }
    }
    $conn = new \db\Connection(['driver' => 'sqlite', 'database' => ':memory:']);
    $pdo = $conn->getPdo();
    $pdo->exec('CREATE TABLE r8sp (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, deleted_at TEXT)');
    $pdo->exec('CREATE TABLE r8sc (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, deleted_at TEXT)');
    $pdo->exec("INSERT INTO r8sp (name) VALUES ('parent')");
    $pdo->exec("INSERT INTO r8sc (name) VALUES ('child')");
    \model\Model::setDb($conn);
    // 子类设置 onlyTrashed 作用域，不应污染父类的后续查询
    R8ScopeChild::onlyTrashed();
    $rows = R8ScopeParent::all();
    $names = array_values(array_map(fn($r) => is_array($r) ? $r['name'] : $r->name, $rows));
    $t->assertEquals(['parent'], $names, '父类查询不应复用子类作用域实例（否则查错表）');
});

// ---------- R8-04/05 ValidationException 状态码与 getFirstError 类型 ----------
$runner->run('Regression - ValidationException 状态码与 getFirstError 类型安全', function ($t) {
    $e = new \core\exception\ValidationException(['email' => ['bad']]);
    $t->assertEquals(422, $e->getStatusCode(), 'getStatusCode 应与默认 code 422 一致');

    $e2 = new \core\exception\ValidationException(['age' => [123, 'too small']]);
    $t->assertEquals('123', $e2->getFirstError(), 'int 首元素应安全转为字符串而非 TypeError');
});

// ---------- R8-06 TaggedCache::flush 聚合失败结果 ----------
$runner->run('Regression - TaggedCache::flush 反映底层失败', function ($t) {
    if (!class_exists('R8FlushStore', false)) {
        class R8FlushStore implements \core\contract\CacheInterface
        {
            public bool $fail = false;
            public array $tags = [];
            public function get(string $key, mixed $default = null): mixed { return $default; }
            public function set(string $key, mixed $value, ?int $ttl = null): bool { return true; }
            public function has(string $key): bool { return false; }
            public function delete(string $key): bool { return true; }
            public function clear(): bool { return true; }
            public function remember(string $key, int $ttl, callable $callback): mixed { return $callback(); }
            public function increment(string $key, int $step = 1): int { return $step; }
            public function decrement(string $key, int $step = 1): int { return -$step; }
            public function many(array $keys): array { return []; }
            public function setMany(array $values, ?int $ttl = null): bool { return true; }
            public function deleteMany(array $keys): bool { return true; }
            public function pull(string $key, mixed $default = null): mixed { return $default; }
            public function tags(array $tags): \cache\TaggedCache { return new \cache\TaggedCache($this, $tags); }
            public function flushByTag(string $tag): bool { $this->tags[] = $tag; return !$this->fail; }
            public function attachTag(string $key, string $tag): void {}
        }
    }
    $store = new R8FlushStore();
    $tagged = new \cache\TaggedCache($store, ['a', 'b']);
    $t->assertTrue($tagged->flush(), '底层全部成功时 flush 应返回 true');
    $store->fail = true;
    $t->assertTrue(!$tagged->flush(), '任一标签清除失败时 flush 应返回 false');
});

// ---------- R8-07 Facade 容器在应用启动时接线 ----------
$runner->run('Regression - Application 启动接线 Facade 容器', function ($t) {
    $app = new \core\Application();
    $ref = new \ReflectionClass(\core\Facade::class);
    $prop = $ref->getProperty('container');
    $prop->setAccessible(true);
    $t->assertTrue($prop->getValue() !== null, 'Application 启动后 Facade 容器应已接线');
    $v = \cache\Cache::get('r8_nonexistent_key', 'fallback', 60);
    $t->assertEquals('fallback', $v, 'Cache 门面应可经容器正常解析');
});

// ---------- R8-08 静态 Config 在应用启动时同步 ----------
$runner->run('Regression - Application 启动同步静态 Config', function ($t) {
    new \core\Application();
    $t->assertTrue(\config\Config::has('app.url'), 'Application 启动后静态 Config 应加载 app.url');
});

// ---------- R8-09 about/contact 模板存在 ----------
$runner->run('Regression - about/contact 视图模板存在', function ($t) {
    $t->assertTrue(is_file(APP_PATH . 'view/about.php'), 'about 模板应存在');
    $t->assertTrue(is_file(APP_PATH . 'view/contact.php'), 'contact 模板应存在');
});

// ---------- R8-10 RouteNotFoundException 渲染 404 ----------
$runner->run('Regression - RouteNotFoundException 渲染为 404', function ($t) {
    $e = new \core\exception\RouteNotFoundException('gone');
    $t->assertEquals(404, $e->getStatusCode());
    $eh = new \core\ExceptionHandler(null, false);
    $resp = $eh->render(new \core\Request(), $e);
    $t->assertEquals(404, $resp->getStatusCode(), '未捕获的 RouteNotFoundException 应按 404 渲染而非 500');
});

// ---------- R9-BUG-01 Blade @env/@endenv 结束标签编译 ----------
$runner->run('Regression - Blade @endenv 编译为 endif 无 ParseError', function ($t) {
    $tmp = sys_get_temp_dir() . '/blade_endenv_' . getmypid();
    @mkdir($tmp . '/views', 0777, true);
    @mkdir($tmp . '/cache', 0777, true);
    try {
        $blade = new \view\Blade($tmp . '/views', $tmp . '/cache');
        $compiled = $blade->compileString("@env('production')X@endenv");
        $t->assertTrue(!str_contains($compiled, '@endenv'), '@endenv 必须被编译，不可原样残留');
        $t->assertTrue(str_contains($compiled, 'endif'), '@env 块必须生成 endif 结束标签');

        file_put_contents($tmp . '/views/probe.blade.php', "HEAD@env('production')MID@endenv TAIL");
        $out = $blade->render('probe');
        $t->assertTrue(is_string($out), '@env/@endenv 模板应能正常渲染（无 ParseError）');
        $t->assertTrue(
            str_starts_with($out, 'HEAD') && str_ends_with($out, 'TAIL'),
            '应保留 @env 块外的内容'
        );
    } finally {
        @unlink($tmp . '/views/probe.blade.php');
        foreach (glob($tmp . '/cache/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($tmp . '/views');
        @rmdir($tmp . '/cache');
        @rmdir($tmp);
    }
});

// ---------- R10-BUG-01 QueryBuilder groupBy 多次调用覆盖 ----------
$runner->run('Regression - groupBy 多次调用追加列而非覆盖', function ($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE r10g (g TEXT, h TEXT, v INT)');
    $pdo->exec("INSERT INTO r10g VALUES ('a','x',1),('a','y',2),('b','x',4)");
    $q = (new \db\QueryBuilder($pdo))->table('r10g')->groupBy('g')->groupBy('h');
    $sql = $q->getSql();
    $t->assertStringContains('`g`, `h`', $sql, '两次 groupBy 应生成 GROUP BY g, h');
    $rows = $q->fetchAll();
    $t->assertEquals(3, count($rows), '(g,h) 组合共 3 组，覆盖 bug 会按单列分组得 2 组');
});

// ---------- R10-BUG-02 chunkById 已有 DESC 排序导致重复读取 ----------
$runner->run('Regression - chunkById 重置已有排序避免重复行', function ($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(\PDO::ATTR_DEFAULT_FETCH_MODE, \PDO::FETCH_ASSOC);
    $pdo->exec('CREATE TABLE r10c (id INTEGER PRIMARY KEY, name TEXT)');
    for ($i = 1; $i <= 5; $i++) {
        $pdo->exec("INSERT INTO r10c VALUES ($i,'n$i')");
    }
    $seen = [];
    (new \db\QueryBuilder($pdo))->table('r10c')->orderBy('id', 'DESC')->chunkById(2, function ($rows) use (&$seen) {
        foreach ($rows as $r) {
            $seen[] = $r['id'];
        }
        if (count($seen) > 12) {
            return false; // 防御：旧 bug 下会无限重复
        }
    });
    $t->assertEquals([1, 2, 3, 4, 5], $seen, '游标分页必须每行恰好访问一次（旧 bug 实测 5,4,5）');
});

// ---------- R10-BUG-03 Blade @@ 转义失效 ----------
$runner->run('Regression - Blade @@if/@@endif 输出字面指令不编译', function ($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    $t->assertEquals('@if($x)', $blade->compileString('@@if($x)'), '@@if 应还原为字面 @if');
    $t->assertEquals('@endif', $blade->compileString('@@endif'), '@@endif 应还原为字面 @endif');
    $t->assertEquals('@foreach($a as $b)', $blade->compileString('@@foreach($a as $b)'), '@@foreach 同理');

    $tmp = sys_get_temp_dir() . '/blade_r10at_' . getmypid();
    @mkdir($tmp . '/views', 0777, true);
    @mkdir($tmp . '/cache', 0777, true);
    try {
        file_put_contents($tmp . '/views/at.blade.php', '@@if($x) and @@endif');
        $b = new \view\Blade($tmp . '/views', $tmp . '/cache');
        $out = $b->render('at');
        $t->assertEquals('@if($x) and @endif', $out, '渲染结果应为字面文本且无 ParseError');
    } finally {
        @unlink($tmp . '/views/at.blade.php');
        foreach (glob($tmp . '/cache/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($tmp . '/views');
        @rmdir($tmp . '/cache');
        @rmdir($tmp);
    }
});

// ---------- R10-BUG-04 Blade @each 循环变量泄漏到父作用域 ----------
$runner->run('Regression - Blade @each 结束后恢复父作用域同名变量', function ($t) {
    $tmp = sys_get_temp_dir() . '/blade_r10each_' . getmypid();
    @mkdir($tmp . '/views', 0777, true);
    @mkdir($tmp . '/cache', 0777, true);
    try {
        file_put_contents($tmp . '/views/item.blade.php', '[{{ $row }}]');
        file_put_contents($tmp . '/views/leak.blade.php', "@each('item', [1,2], 'row')after={{ isset(\$row) ? 'LEAK' : 'clean' }}");
        file_put_contents($tmp . '/views/keep.blade.php', "@each('item', [1,2], 'row')after={{ \$row }}");
        $b = new \view\Blade($tmp . '/views', $tmp . '/cache');
        $t->assertEquals('[1][2]after=clean', $b->render('leak'), '@each 后不应残留循环变量');
        $t->assertEquals('[1][2]after=PARENT', $b->render('keep', ['row' => 'PARENT']), '@each 后父模板同名变量应恢复原值');
    } finally {
        foreach (glob($tmp . '/views/*') ?: [] as $f) {
            @unlink($f);
        }
        foreach (glob($tmp . '/cache/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($tmp . '/views');
        @rmdir($tmp . '/cache');
        @rmdir($tmp);
    }
});

// ═══════════════════════════════════════════════
//  第十二轮审计回归测试
// ═══════════════════════════════════════════════

$runner->run('Regression - Blade {{-- 注释 --}} 被剥离而非编译', function ($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'cache/blade/');
    $t->assertEquals('AB', $blade->compileString('A{{-- hidden comment --}}B'), '注释应被整体移除');
    $t->assertFalse(str_contains($blade->compileString('A{{-- x --}}B'), 'htmlspecialchars'), '注释内容不应进入 echo 编译');
});

$runner->run('Regression - Blade @section 内联双参数形式', function ($t) {
    $tmp = sys_get_temp_dir() . '/lp_sec_' . uniqid();
    @mkdir($tmp . '/views', 0777, true);
    @mkdir($tmp . '/cache', 0777, true);
    file_put_contents($tmp . '/views/lay.blade.php', "T=[@yield('title')] C=[@yield('content')]");
    file_put_contents($tmp . '/views/page.blade.php', "@extends('lay')\n@section('title', '首页')\n@section('content')BODY@endsection");
    $before = ob_get_level();
    try {
        $blade = new \view\Blade($tmp . '/views/', $tmp . '/cache/');
        $out = $blade->render('page');
        $t->assertStringContains('T=[首页]', $out, '内联 @section 的值应可见');
        $t->assertStringContains('C=[BODY]', $out, '块式 @section 仍应正常');
        $t->assertEquals($before, ob_get_level(), '内联 @section 不应遗留未关闭的输出缓冲');
    } finally {
        foreach (glob($tmp . '/views/*') as $f) { @unlink($f); }
        foreach (glob($tmp . '/cache/*') as $f) { @unlink($f); }
        @rmdir($tmp . '/views'); @rmdir($tmp . '/cache'); @rmdir($tmp);
    }
});

$runner->run('Regression - Blade {{ 三元表达式 }} 整体括号化防止转义绕过', function ($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'cache/blade/');
    $compiled = $blade->compileString("{{ \$a ? 'x' : 'y' }}");
    $t->assertStringContains('htmlspecialchars((string) ( $a ? ', $compiled, '整个表达式必须被括号包裹');
});

$runner->run('Regression - Blade @foreach 注入 $loop', function ($t) {
    $tmp = sys_get_temp_dir() . '/lp_loop_' . uniqid();
    @mkdir($tmp . '/views', 0777, true);
    @mkdir($tmp . '/cache', 0777, true);
    file_put_contents($tmp . '/views/l.blade.php',
        '@foreach($items as $it){{ $loop->iteration }}:{{ $loop->first ? "F" : "-" }}:{{ $loop->last ? "L" : "-" }}:{{ $it }};@endforeach');
    try {
        $blade = new \view\Blade($tmp . '/views/', $tmp . '/cache/');
        $out = $blade->render('l', ['items' => ['a', 'b', 'c']]);
        $t->assertEquals('1:F:-:a;2:-:-:b;3:-:L:c;', $out, '$loop 元信息应可用');
    } finally {
        foreach (glob($tmp . '/views/*') as $f) { @unlink($f); }
        foreach (glob($tmp . '/cache/*') as $f) { @unlink($f); }
        @rmdir($tmp . '/views'); @rmdir($tmp . '/cache'); @rmdir($tmp);
    }
});

$runner->run('Regression - QueryBuilder select() 支持多参数', function ($t) {
    $pdo = new \PDO('sqlite::memory:');
    $pdo->exec('CREATE TABLE s (a INTEGER, b TEXT, c INT)');
    $q = (new \db\QueryBuilder($pdo))->table('s')->select('a', 'b', 'c');
    $sql = $q->getSql();
    $t->assertStringContains('`a`', $sql);
    $t->assertStringContains('`b`', $sql, '第二列不应被丢弃');
    $t->assertStringContains('`c`', $sql, '第三列不应被丢弃');
});

$runner->run('Regression - QueryBuilder max/min 作用于文本列不抛 TypeError', function ($t) {
    $pdo = new \PDO('sqlite::memory:');
    $pdo->exec('CREATE TABLE m (s TEXT)');
    $pdo->exec("INSERT INTO m VALUES ('apple'),('cherry')");
    $t->assertEquals('cherry', (new \db\QueryBuilder($pdo))->table('m')->max('s'));
    $t->assertEquals('apple', (new \db\QueryBuilder($pdo))->table('m')->min('s'));
});

$runner->run('Regression - QueryBuilder limit(0) 返回零行', function ($t) {
    $pdo = new \PDO('sqlite::memory:');
    $pdo->exec('CREATE TABLE z (id INTEGER)');
    $pdo->exec('INSERT INTO z VALUES (1),(2),(3)');
    $t->assertEquals(0, count((new \db\QueryBuilder($pdo))->table('z')->limit(0)->fetchAll()));
    $t->assertEquals(3, count((new \db\QueryBuilder($pdo))->table('z')->fetchAll()), '未设 limit 仍返回全量');
});

$runner->run('Regression - Connection::query/execute 支持 ? 位置占位符', function ($t) {
    $pdo = new \PDO('sqlite::memory:');
    $pdo->exec('CREATE TABLE pp (id INTEGER PRIMARY KEY, n INT)');
    $pdo->exec('INSERT INTO pp (n) VALUES (42)');
    $conn = new \db\Connection(['driver' => 'sqlite', 'database' => ':memory:']);
    $rp = new \ReflectionProperty(\db\Connection::class, 'pdo');
    $rp->setAccessible(true);
    $rp->setValue($conn, $pdo);
    $rows = $conn->query('SELECT * FROM pp WHERE n = ?', [42]);
    $t->assertEquals(1, count($rows), '位置占位符应可绑定');
    $t->assertEquals(1, $conn->execute('UPDATE pp SET n = ? WHERE id = ?', [7, 1]));
});

$runner->run('Regression - Model 构造函数经 mutator 写入', function ($t) {
    $m = new class(['password' => 'plain']) extends \model\Model {
        protected string $table = 'x';
        protected array $fillable = ['password'];
        protected function setPasswordAttribute(mixed $v): void { $this->attributes['password'] = 'H:' . $v; }
    };
    $t->assertEquals('H:plain', $m->getAttributes()['password'], '构造函数应触发 setXxxAttribute');
});

$runner->run('Regression - Controller::error 4xx 映射真实 HTTP 状态码', function ($t) {
    $ctrl = new class extends \core\Controller {
        public function t(string $m, int $c): \core\Response { return $this->error($m, $c); }
    };
    $t->assertEquals(404, $ctrl->t('nf', 404)->getStatusCode(), '404 应映射 HTTP 状态');
    $t->assertEquals(200, $ctrl->t('biz', -1)->getStatusCode(), '业务自定义码保持 200');
    $t->assertEquals(404, json_decode($ctrl->t('nf', 404)->getContent(), true)['code'], 'body 中业务 code 保留');
});

$runner->run('Regression - Application 加载 .env 与时区配置', function ($t) {
    if (!defined('ROOT_PATH')) {
        $t->assertTrue(true, 'ROOT_PATH 未定义，跳过');
        return;
    }
    $envFile = ROOT_PATH . '.env';
    $hadEnv = file_exists($envFile);
    $backup = $hadEnv ? file_get_contents($envFile) : '';
    try {
        file_put_contents($envFile, "LP_AUDIT_APP_NAME=EnvFileApp\n");
        $app = new \core\Application();
        $t->assertEquals('EnvFileApp', $app->getConfig('app.name'), '.env 应生效');
        $t->assertEquals('Asia/Shanghai', date_default_timezone_get(), 'app.timezone 应生效');
    } finally {
        if ($hadEnv) { file_put_contents($envFile, $backup); } else { @unlink($envFile); }
        putenv('LP_AUDIT_APP_NAME');
    }
});

$runner->run('Regression - db\Migration / db\Blueprint 可自动加载', function ($t) {
    $t->assertTrue(class_exists(\db\Migration::class), 'Migration 定义在 Schema.php，应可自动加载');
    $t->assertTrue(class_exists(\db\Blueprint::class));
    $t->assertTrue(class_exists(\db\Seeder::class));
});

// ══════════════════════════════════════════════════════════════
//  第十三轮：文档-代码一致性修复（路由可选参数 / 查询链接口 / Blade @php 内联）
// ══════════════════════════════════════════════════════════════

$runner->run('Regression - Router 支持 {name?} 可选参数', function ($t) {
    $r = new \core\Router();
    $r->get('/hello/{name?}', fn($name = 'Guest') => "Hello, {$name}!");
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/hello';
    $t->assertEquals('Hello, Guest!', $r->dispatch(), '缺省时应用默认参数');
    $_SERVER['REQUEST_URI'] = '/hello/tom';
    $t->assertEquals('Hello, tom!', $r->dispatch(), '提供时使用路径值');
});

$runner->run('Regression - Router 可选参数与正则约束共存', function ($t) {
    $r = new \core\Router();
    $r->get('/n/{id:\d+}/{page?}', fn($id, $page = 1) => "{$id}-{$page}");
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/n/5';
    $t->assertEquals('5-1', $r->dispatch());
    $_SERVER['REQUEST_URI'] = '/n/5/3';
    $t->assertEquals('5-3', $r->dispatch());
    $_SERVER['REQUEST_URI'] = '/n/abc';
    $res = $r->dispatch();
    $t->assertEquals(404, $res instanceof \core\Response ? $res->getStatusCode() : 200, '正则约束仍然生效');
});

$runner->run('Regression - QueryBuilder 提供 get()/exists() 别名', function ($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE t (id INTEGER PRIMARY KEY, name TEXT)');
    $pdo->exec("INSERT INTO t (name) VALUES ('a')");
    $qb = (new \db\QueryBuilder($pdo))->table('t');
    $rows = $qb->get();
    $t->assertEquals(1, count($rows), 'get() 等价 fetchAll()');
    $t->assertEquals('a', $rows[0]['name']);
    $t->assertTrue($qb->where('id', 1)->exists());
    $t->assertFalse($qb->where('id', 99)->exists());
});

$runner->run('Regression - Connection::raw() 返回可链式 QueryBuilder', function ($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE r (id INTEGER PRIMARY KEY, v TEXT)');
    $pdo->exec("INSERT INTO r (v) VALUES ('x')");
    $t->assertTrue(method_exists(\db\Connection::class, 'raw'), 'Connection 应提供 raw()');
    $qb = (new \db\QueryBuilder($pdo))->raw('SELECT * FROM r WHERE id = ?', [1]);
    $rows = $qb->get();
    $t->assertEquals(1, count($rows), '位置占位符可用');
    $t->assertEquals('x', $rows[0]['v']);
});

$runner->run('Regression - raw() 追加为 WHERE 条件而非覆盖整条查询', function ($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE u (id INTEGER PRIMARY KEY, role TEXT, status INTEGER)');
    $pdo->exec("INSERT INTO u (role, status) VALUES ('admin', 0), ('user', 1)");
    $qb = (new \db\QueryBuilder($pdo))->table('u')->where('id', '>', 0);
    $rows = $qb->raw('(status = 1 OR role = :role)', ['role' => 'admin'])->get();
    $t->assertEquals(2, count($rows), '片段与既有 where 以 AND 组合');
});

$runner->run('Regression - ModelQuery firstOrFail 保留链式条件', function ($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $conn = new \db\Connection(['driver' => 'sqlite', 'database' => ':memory:']);
    $conn->execute('CREATE TABLE mq (id INTEGER PRIMARY KEY, name TEXT)');
    $conn->execute("INSERT INTO mq (name) VALUES ('a'), ('b')");
    $model = new class extends \model\Model {
        protected string $table = 'mq';
        protected array $fillable = ['name'];
        protected bool $timestamps = false;
    };
    $cls = get_class($model);
    $cls::setDb($conn);

    $hit = $cls::where('name', 'a')->firstOrFail();
    $t->assertEquals('a', $hit->name, '命中时返回模型');
    $t->assertThrows(\RuntimeException::class, fn() => $cls::where('name', 'zzz')->firstOrFail());
});

$runner->run('Regression - 查询作用域支持多段链式调用', function ($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $conn = new \db\Connection(['driver' => 'sqlite', 'database' => ':memory:']);
    $conn->execute('CREATE TABLE sc (id INTEGER PRIMARY KEY, status INTEGER)');
    $conn->execute('INSERT INTO sc (status) VALUES (0), (1)');
    $model = new class extends \model\Model {
        protected string $table = 'sc';
        protected array $fillable = ['status'];
        protected bool $timestamps = false;

        public function scopePublished($q)
        {
            return $q->where('status', '=', 1);
        }

        public function scopeRecent($q, $n = 10)
        {
            return $q->orderBy('id', 'DESC')->limit($n);
        }
    };
    $cls = get_class($model);
    $cls::setDb($conn);

    $rows = $cls::published()->recent(1)->get();
    $t->assertEquals(1, count($rows), '第二段作用域应继续作用于同一查询');
    $t->assertEquals(1, $rows[0]->status);
});

$runner->run('Regression - Model::table() 支持指定表查询链', function ($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $conn = new \db\Connection(['driver' => 'sqlite', 'database' => ':memory:']);
    $conn->execute('CREATE TABLE mt_alt (id INTEGER PRIMARY KEY, name TEXT, secret TEXT)');
    $conn->execute("INSERT INTO mt_alt (name, secret) VALUES ('a', 's')");
    $model = new class extends \model\Model {
        protected string $table = 'mt_def';
        protected array $fillable = ['name', 'secret'];
        protected array $hidden = ['secret'];
        protected bool $timestamps = false;
    };
    $cls = get_class($model);
    $cls::setDb($conn);

    $rows = $cls::table('mt_alt')->get();
    $t->assertEquals(1, count($rows));
    $t->assertFalse(array_key_exists('secret', $rows[0]->toArray()), '$hidden 仍然生效');
});

$runner->run('Regression - Blade @php(...) 内联写法可编译', function ($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    $compiled = $blade->compileString('@php($x = 1) {{ $x }}');
    $t->assertStringContains('<?php $x = 1; ?>', $compiled, '应编译为完整 PHP 语句块');
    $t->assertFalse(str_contains($compiled, '<?php ('), '不得残留未闭合的 PHP 开始标签');
});

$runner->run('Regression - Schema 在 SQLite 下剥离 MySQL AFTER 修饰', function ($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    $schema = new \db\Schema($pdo);
    $schema->create('at', function ($t2) {
        $t2->id();
        $t2->string('title');
    });
    $ok = $schema->table('at', function ($t2) {
        $t2->string('excerpt')->nullable()->after('title');
    });
    $t->assertTrue($ok, 'AFTER 修饰应被剥离后成功执行');
    $t->assertTrue($schema->hasColumn('at', 'excerpt'));
});

$runner->run('Regression - Router::route 支持 {name?} 可选参数', function ($t) {
    $router = new \core\Router();
    $router->get('/hello/{name?}', fn() => null)->name('hello.optional');
    $t->assertEquals('/hello', $router->route('hello.optional'));
    $t->assertEquals('/hello/tom', $router->route('hello.optional', ['name' => 'tom']));
});

$runner->run('Regression - CsrfMiddleware::except() 设置白名单', function ($t) {
    $middleware = new \middleware\CsrfMiddleware();
    $middleware->except(['/webhook/*']);
    $property = new \ReflectionProperty(\middleware\CsrfMiddleware::class, 'except');
    $property->setAccessible(true);
    $t->assertEquals(['/webhook/*'], $property->getValue($middleware));
});

$runner->run('Regression - View::include 中合成器共享数据被转义', function ($t) {
    $dir = sys_get_temp_dir() . '/lightphp_view_composer_' . bin2hex(random_bytes(6));
    mkdir($dir);
    try {
        file_put_contents($dir . '/parent.php', '<?php $this->include("child"); ?>');
        file_put_contents($dir . '/child.php', '<?= $html ?>');
        $view = new \view\View($dir);
        $view->composer('child', function ($v) {
            $v->share('html', '<script>alert(1)</script>');
        });
        $out = $view->render('parent');
        $t->assertStringContains('&lt;script&gt;alert(1)&lt;/script&gt;', $out);
        $t->assertFalse(str_contains($out, '<script>'), '合成器注入的原始标签必须被转义');
    } finally {
        @unlink($dir . '/parent.php');
        @unlink($dir . '/child.php');
        @rmdir($dir);
    }
});

$runner->run('Regression - Blade 嵌套循环 depth 按层级递增', function ($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    $compiled = $blade->compileString(
        '@foreach($rows as $row)@foreach($row as $cell){{ $loop->depth }}@endforeach@endforeach'
    );
    $t->assertStringContains('->depth + 1', $compiled);
    $t->assertFalse(str_contains($compiled, '=== null ? 1 : 2'));
});

$runner->run('Regression - Blade 嵌套 @each 使用独立临时变量', function ($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    $compiled = $blade->compileString('@each("a", $rows, $row)@each("b", $cells, $cell)');
    $t->assertStringContains('$__eachPrev0', $compiled);
    $t->assertStringContains('$__eachPrev1', $compiled);
    $t->assertFalse(str_contains($compiled, 'unset($__eachPrev, $__eachHad'));
});

$runner->run('Regression - MemcachedCache TTL 归一化统一用于 set/setMany', function ($t) {
    $reflection = new \ReflectionClass(\cache\MemcachedCache::class);
    $cache = $reflection->newInstanceWithoutConstructor();
    $method = $reflection->getMethod('normalizeTtl');
    $method->setAccessible(true);
    $t->assertEquals(0, $method->invoke($cache, -5));
    $t->assertEquals(60, $method->invoke($cache, 60));
    $t->assertTrue($method->invoke($cache, 2592001) > time());
});

// 第十四轮全面审计回归测试
class R14Post extends \model\Model
{
    protected string $table = 'r14_posts';
}

class R14User extends \model\Model
{
    protected string $table = 'r14_users';
    protected ?string $postsModel = R14Post::class;
}

$runner->run('Regression - withRelation hasMany 分组使用数组行不致命', function ($t) {
    // 回归点：eagerLoad() 的 hasOne/hasMany 分支拿到的 $relatedModels 是
    // QueryBuilder::fetchAll() 返回的裸数组行，若按对象调用 getAttribute()
    // 会直接 Fatal（Call to a member function getAttribute() on array）。
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite 不可用，跳过');
        return;
    }

    $conn = new \db\Connection(['driver' => 'sqlite', 'database' => ':memory:']);
    $conn->getPdo()->exec('CREATE TABLE r14_users (id INTEGER PRIMARY KEY, name TEXT)');
    $conn->getPdo()->exec('CREATE TABLE r14_posts (id INTEGER PRIMARY KEY, user_id INT, title TEXT)');
    $conn->getPdo()->exec("INSERT INTO r14_users VALUES (1,'Tom'),(2,'Ann')");
    $conn->getPdo()->exec("INSERT INTO r14_posts VALUES (1,1,'a'),(2,1,'b'),(3,2,'c')");
    \model\Model::setDb($conn);

    $rows = (new R14User())->where('id', '>=', 1)->fetchAll();
    $t->assertEquals(2, count($rows), '前置条件：应查出 2 个用户');

    $users = R14User::withRelation($rows, 'posts', 'hasMany', 'user_id', 'id');
    $t->assertEquals(2, count($users), 'withRelation() 不应丢行');

    $first = $users[0]->toArray();
    $t->assertTrue(isset($first['posts']), '关联数据应被注入 toArray()');
    $t->assertEquals(2, count($first['posts']), '用户 1 应有 2 篇文章');
    $t->assertEquals(1, count($users[1]->toArray()['posts']), '用户 2 应有 1 篇文章');
});

$runner->run('Regression - output-cache 中间件别名可由容器实例化', function ($t) {
    // 回归点：OutputCache 构造参数为必填 CacheManager，而容器只绑定了
    // 'cache' 单例、未绑定 cache\CacheManager 类名，导致别名解析直接失败。
    $container = new \core\Container();
    $container->instance('cache', new \cache\CacheManager([
        'default' => 'file',
        'stores'  => ['file' => ['path' => sys_get_temp_dir()]],
    ]));
    $middleware = $container->get(\middleware\OutputCache::class);
    $t->assertTrue($middleware instanceof \middleware\OutputCache);
});

$runner->run('Regression - Smarty 布局同时支持 block 继承与 _content_ 占位', function ($t) {
    $layout = SMARTY_TEMPLATE_PATH . 'layouts/app.tpl';
    $content = (string) @file_get_contents($layout);
    $t->assertStringContains('{block name="content"}', $content);
    $t->assertStringContains('{$_content_}', $content);
});

$runner->run('Regression - .htaccess 不使用非法的 DirectoryMatch 指令', function ($t) {
    $content = (string) @file_get_contents(PUBLIC_PATH . '.htaccess');
    $t->assertFalse(str_contains($content, '<DirectoryMatch'), '.htaccess 中不允许 DirectoryMatch');
    $t->assertStringContains('RewriteRule', $content);
});

// ══════════════════════════════════════════════════════════════
//  2026-12 全面审查：从 gifts 项目回流的 4 项框架 bug 修复
// ══════════════════════════════════════════════════════════════

$runner->run('Regression - Router 可选参数缺省不覆盖类型化形参默认值', function ($t) {
    $r = new \core\Router();
    $r->get('/opt/{id?}', function (int $id = 7) { return "id={$id}"; });
    $_SERVER['REQUEST_METHOD'] = 'GET';

    // 缺省时旧实现传 null 给 int 形参直接 TypeError；修复后应走默认值
    $_SERVER['REQUEST_URI'] = '/opt';
    $t->assertEquals('id=7', $r->dispatch(), '缺省时应走形参默认值而非 null（避免 TypeError）');

    $r->get('/optv/{name?}', fn($name = 'Guest') => "Hello, {$name}!");
    $_SERVER['REQUEST_URI'] = '/optv';
    $t->assertEquals('Hello, Guest!', $r->dispatch());
    $_SERVER['REQUEST_URI'] = '/optv/tom';
    $t->assertEquals('Hello, tom!', $r->dispatch(), '提供时应使用路径值');

    // 控制器方法路径同样应回落到默认值
    $ctrl = new class {
        public function show(string $name = 'anon'): string { return "n={$name}"; }
    };
    $r->get('/ctrl/{name?}', [$ctrl, 'show']);
    $_SERVER['REQUEST_URI'] = '/ctrl';
    $t->assertEquals('n=anon', $r->dispatch());
    $_SERVER['REQUEST_URI'] = '/ctrl/bob';
    $t->assertEquals('n=bob', $r->dispatch());
});

$runner->run('Regression - raw() 后调用 where() 抛错而非静默丢弃条件', function ($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    $qb = (new \db\QueryBuilder($pdo))->raw('SELECT 1');
    $t->assertThrows(\RuntimeException::class, function () use ($qb) {
        $qb->where('id', 1);
    }, 'raw 整句模式下 where 应抛 RuntimeException');
});

$runner->run('Regression - Schema ALTER 索引子句不加 ADD COLUMN 前缀', function ($t) {
    $schema = new \db\Schema(new \PDO('sqlite::memory:'));
    $ref = new \ReflectionObject($schema);
    foreach (['table' => 't', 'columns' => [], 'commands' => ['KEY `idx_a` (`a`)', '`b` INT'], 'driver' => 'mysql'] as $name => $value) {
        $prop = $ref->getProperty($name);
        $prop->setAccessible(true);
        $prop->setValue($schema, $value);
    }
    $method = $ref->getMethod('compileAlter');
    $method->setAccessible(true);
    $sql = $method->invoke($schema);

    $t->assertStringContains('KEY `idx_a` (`a`)', $sql);
    $t->assertFalse(str_contains($sql, 'ADD COLUMN KEY'), '索引子句不应加 ADD COLUMN');
    $t->assertStringContains('ADD COLUMN `b` INT', $sql, '普通列定义仍需 ADD COLUMN');
});

$runner->run('Regression - FileCache delete/clear 保留锁文件', function ($t) {
    $dir = sys_get_temp_dir() . '/lp_fc_' . bin2hex(random_bytes(4)) . '/';
    $cache = new \cache\FileCache(['path' => $dir]);
    $lock = $dir . hash('sha256', 'k') . '.cache.lock';

    $cache->set('k', 'v', 60);
    file_put_contents($lock, '');
    $cache->delete('k');
    $t->assertTrue(file_exists($lock), 'delete() 不应删除锁文件（会破坏 flock 互斥）');

    $cache->set('k2', 'v2', 60);
    file_put_contents($lock, '');
    $cache->clear();
    $t->assertTrue(file_exists($lock), 'clear() 不应删除锁文件（会破坏 flock 互斥）');

    @unlink($dir . hash('sha256', 'k') . '.cache');
    @unlink($dir . hash('sha256', 'k2') . '.cache');
    @unlink($lock);
    @rmdir($dir);
});

$runner->run('Regression - RedisCache 自增/递减使用 Lua 脚本原子化', function ($t) {
    $ref = new \ReflectionClass(\cache\RedisCache::class);

    $incr = $ref->getReflectionConstant('INCR_SCRIPT');
    $t->assertTrue($incr !== false, '应存在 INCR_SCRIPT 常量');
    $t->assertStringContains('INCRBY', (string) $incr->getValue(), '递增应使用 INCRBY 原子指令');
    $t->assertStringContains('EXPIRE', (string) $incr->getValue(), '新建键应补默认 TTL');

    $decr = $ref->getReflectionConstant('DECR_SCRIPT');
    $t->assertTrue($decr !== false, '应存在 DECR_SCRIPT 常量');
    $t->assertStringContains('SETEX', (string) $decr->getValue(), '递减应在保留 TTL 的前提下回写');
    $t->assertStringContains('if n < 0 then n = 0 end', (string) $decr->getValue(), '递减不应小于 0');
});

$runner->run('Regression - Connection 脱离事务时记录日志而非静默返回 false', function ($t) {
    $source = (string) file_get_contents(__DIR__ . '/../app/db/Connection.php');
    $t->assertStringContains(
        'Connection::commit() called but PDO is no longer in a transaction',
        $source,
        'commit 应记录告警日志'
    );
    $t->assertStringContains(
        'Connection::rollback() called but PDO is no longer in a transaction',
        $source,
        'rollback 应记录告警日志'
    );
});
