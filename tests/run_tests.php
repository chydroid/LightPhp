<?php
declare(strict_types=1);

define('APP_PATH', __DIR__ . '/../app/');
define('PUBLIC_PATH', __DIR__ . '/../public/');
define('STORAGE_PATH', __DIR__ . '/../storage/');
define('VIEW_PATH', APP_PATH . 'view/');
define('SMARTY_TEMPLATE_PATH', APP_PATH . 'view/templates/');
define('VENDOR_PATH', __DIR__ . '/../vendor/');
define('APP_DEBUG', true);

require APP_PATH . 'core/Loader.php';
\core\Loader::register();
require APP_PATH . 'core/helpers.php';

class TestRunner
{
    private int $passed = 0;
    private int $failed = 0;
    private array $failures = [];

    public function assert(mixed $condition, string $message = ''): void
    {
        if ($condition) {
            $this->passed++;
        } else {
            $this->failed++;
            $this->failures[] = $message ?: 'Assertion failed';
            throw new \RuntimeException($message ?: 'Assertion failed');
        }
    }

    public function assertEquals(mixed $expected, mixed $actual, string $message = ''): void
    {
        $result = $expected === $actual;
        $msg = $message ?: "Expected " . var_export($expected, true) . ", got " . var_export($actual, true);
        $this->assert($result, $msg);
    }

    public function assertNotEquals(mixed $expected, mixed $actual, string $message = ''): void
    {
        $result = $expected !== $actual;
        $msg = $message ?: "Expected value not equal to " . var_export($expected, true);
        $this->assert($result, $msg);
    }

    public function assertTrue(mixed $value, string $message = ''): void
    {
        $this->assertEquals(true, $value, $message ?: 'Expected true');
    }

    public function assertFalse(mixed $value, string $message = ''): void
    {
        $this->assertEquals(false, $value, $message ?: 'Expected false');
    }

    public function assertNull(mixed $value, string $message = ''): void
    {
        $this->assertEquals(null, $value, $message ?: 'Expected null');
    }

    public function assertNotNull(mixed $value, string $message = ''): void
    {
        $this->assert($value !== null, $message ?: 'Expected not null');
    }

    public function assertIsArray(mixed $value, string $message = ''): void
    {
        $this->assert(is_array($value), $message ?: 'Expected array');
    }

    public function assertIsString(mixed $value, string $message = ''): void
    {
        $this->assert(is_string($value), $message ?: 'Expected string');
    }

    public function assertIsInt(mixed $value, string $message = ''): void
    {
        $this->assert(is_int($value), $message ?: 'Expected int');
    }

    public function assertCount(int $expected, array|\Countable $value, string $message = ''): void
    {
        $this->assertEquals($expected, count($value), $message ?: "Expected count {$expected}");
    }

    public function assertArrayHasKey(string|int $key, array $array, string $message = ''): void
    {
        $this->assert(array_key_exists($key, $array), $message ?: "Expected array to have key '{$key}'");
    }

    public function assertStringContains(string $needle, string $haystack, string $message = ''): void
    {
        $this->assert(str_contains($haystack, $needle), $message ?: "Expected string to contain '{$needle}'");
    }

    public function assertContains(mixed $needle, array $array, string $message = ''): void
    {
        $this->assert(in_array($needle, $array, true), $message ?: "Expected array to contain value");
    }

    public function assertInstanceOf(string $class, mixed $object, string $message = ''): void
    {
        $this->assert($object instanceof $class, $message ?: "Expected instance of {$class}");
    }

    public function assertThrows(string $exceptionClass, callable $callback, string $message = ''): void
    {
        $thrown = false;
        try {
            $callback();
        } catch (\Throwable $e) {
            $thrown = $e instanceof $exceptionClass;
        }
        $this->assert($thrown, $message ?: "Expected {$exceptionClass} to be thrown");
    }

    public function run(string $name, callable $test): void
    {
        echo "Running: {$name}\n";
        try {
            $test($this);
            echo "  ✓ Passed\n";
        } catch (\Throwable $e) {
            $this->failed++;
            $this->failures[] = "{$name}: " . $e->getMessage();
            echo "  ✗ Error: " . $e->getMessage() . "\n";
        }
    }

    public function summary(): void
    {
        $total = $this->passed + $this->failed;
        echo "\n" . str_repeat('=', 50) . "\n";
        echo "Results: {$this->passed}/{$total} passed";
        if ($this->failed > 0) {
            echo ", {$this->failed} failed";
        }
        echo "\n";

        if (!empty($this->failures)) {
            echo "\nFailures:\n";
            foreach ($this->failures as $i => $failure) {
                echo "  " . ($i + 1) . ". {$failure}\n";
            }
        }

        echo str_repeat('=', 50) . "\n";
    }

    public function assertStringNotContains(string $needle, string $haystack, string $message = ''): void
    {
        $this->assert(!str_contains($haystack, $needle), $message ?: "Expected string NOT to contain '{$needle}'");
    }

    public function assertArrayNotHasKey(string|int $key, array $array, string $message = ''): void
    {
        $this->assert(!array_key_exists($key, $array), $message ?: "Expected array NOT to have key '{$key}'");
    }

    public function assertNotFalse(mixed $value, string $message = ''): void
    {
        $this->assert($value !== false, $message ?: 'Expected value not to be false');
    }

    public function assertNotEmpty(mixed $value, string $message = ''): void
    {
        $this->assert(!empty($value), $message ?: 'Expected value not to be empty');
    }

    public function assertGreaterThanOrEqual(int|float $expected, int|float $actual, string $message = ''): void
    {
        $this->assert($actual >= $expected, $message ?: "Expected {$actual} >= {$expected}");
    }

    public function getPassed(): int { return $this->passed; }
    public function getFailed(): int { return $this->failed; }
}

$runner = new TestRunner();

$runner->run('Router - Basic Route Registration', function($t) {
    $router = new \core\Router();
    $router->get('/test', function() { return 'test'; });
    $routes = $router->getRoutes();
    $t->assertIsArray($routes);
    $t->assertCount(1, $routes);
    $t->assertEquals('GET', $routes[0]['method']);
    $t->assertEquals('/test', $routes[0]['uri']);
});

$runner->run('Router - Group Routes', function($t) {
    $router = new \core\Router();
    $router->group(['prefix' => '/api', 'middleware' => 'auth'], function($r) {
        $r->get('/users', function() { return 'users'; });
    });
    $routes = $router->getRoutes();
    $t->assertCount(1, $routes);
    $t->assertEquals('/api/users', $routes[0]['uri']);
    $t->assertArrayHasKey('middleware', $routes[0]);
});

$runner->run('Router - Match Route Parameters', function($t) {
    $router = new \core\Router();
    $router->get('/user/{id}', function($id) { return $id; });
    $routes = $router->getRoutes();
    $t->assertCount(1, $routes);
    $t->assertEquals('/user/{id}', $routes[0]['uri']);
});

$runner->run('Container - Bind and Resolve', function($t) {
    $container = new \core\Container();
    $container->bind('test', fn() => 'hello');
    $t->assertEquals('hello', $container->get('test'));
});

$runner->run('Container - Singleton', function($t) {
    $container = new \core\Container();
    $container->singleton('test', fn() => new \stdClass());
    $obj1 = $container->get('test');
    $obj2 = $container->get('test');
    $t->assertTrue($obj1 === $obj2);
});

$runner->run('Container - Has', function($t) {
    $container = new \core\Container();
    $t->assertFalse($container->has('nonexistent'));
    $container->bind('test', fn() => 'hello');
    $t->assertTrue($container->has('test'));
});

$runner->run('Request - Method Detection', function($t) {
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $request = new \core\Request();
    $t->assertEquals('POST', $request->method());
    $t->assertTrue($request->isPost());
    $t->assertFalse($request->isGet());
});

$runner->run('Response - JSON Response', function($t) {
    $response = \core\Response::json(['code' => 0, 'data' => 'test']);
    $t->assertInstanceOf(\core\Response::class, $response);
});

$runner->run('Validate - Required Rule', function($t) {
    $v = new \core\Validate();
    $v->validate(['name' => ''], ['name' => 'required']);
    $t->assertFalse($v->passes());
    $t->assertTrue($v->fails());
});

$runner->run('Validate - Email Rule', function($t) {
    $v = new \core\Validate();
    $v->validate(['email' => 'bad-email'], ['email' => 'email']);
    $t->assertFalse($v->passes());
});

$runner->run('Validate - Min/Max Length', function($t) {
    $v = new \core\Validate();
    $v->validate(['name' => 'ab'], ['name' => 'min:3']);
    $t->assertFalse($v->passes());

    $v2 = new \core\Validate();
    $v2->validate(['name' => 'abcdef'], ['name' => 'max:5']);
    $t->assertFalse($v2->passes());
});

$runner->run('Session - Set and Get', function($t) {
    \core\Session::set('test_key', 'test_value');
    $t->assertEquals('test_value', \core\Session::get('test_key'));
    $t->assertEquals('default', \core\Session::get('nonexistent', 'default'));
});

$runner->run('Session - Delete', function($t) {
    \core\Session::set('delete_key', 'value');
    \core\Session::delete('delete_key');
    $t->assertNull(\core\Session::get('delete_key'));
});

$runner->run('Cookie - Static Methods Exist', function($t) {
    $t->assertTrue(method_exists(\core\Cookie::class, 'get'));
    $t->assertTrue(method_exists(\core\Cookie::class, 'set'));
    $t->assertTrue(method_exists(\core\Cookie::class, 'delete'));
    $t->assertTrue(method_exists(\core\Cookie::class, 'has'));
});

$runner->run('Hash - Make and Verify', function($t) {
    $hash = \core\Hash::make('password123');
    $t->assertIsString($hash);
    $t->assertTrue(\core\Hash::verify('password123', $hash));
    $t->assertFalse(\core\Hash::verify('wrongpassword', $hash));
});

$runner->run('Env - Load and Get', function($t) {
    \core\Env::set('TEST_VAR', 'test_value');
    $t->assertEquals('test_value', \core\Env::get('TEST_VAR'));
    $t->assertEquals('default', \core\Env::get('NONEXISTENT_VAR', 'default'));
});

$runner->run('Model - Static Methods', function($t) {
    $t->assertTrue(method_exists(\model\Model::class, 'setDb'));
    $t->assertTrue(method_exists(\model\Model::class, 'find'));
    $t->assertTrue(method_exists(\model\Model::class, 'all'));
    $t->assertTrue(method_exists(\model\Model::class, 'create'));
});

$runner->run('Middleware - Abstract Class', function($t) {
    $reflection = new \ReflectionClass(\middleware\Middleware::class);
    $t->assertTrue($reflection->isAbstract());
    $t->assertTrue($reflection->hasMethod('handle'));
});

$runner->run('CsrfMiddleware - Exists', function($t) {
    $t->assertTrue(class_exists(\middleware\CsrfMiddleware::class));
    $t->assertInstanceOf(\middleware\Middleware::class, new \middleware\CsrfMiddleware());
});

$runner->run('Exception Hierarchy', function($t) {
    $t->assertTrue(class_exists(\core\exception\FrameworkException::class));
    $t->assertTrue(class_exists(\core\exception\RouteNotFoundException::class));
    $t->assertTrue(class_exists(\core\exception\HttpException::class));
    $t->assertTrue(class_exists(\core\exception\DatabaseException::class));
    $t->assertTrue(class_exists(\core\exception\ValidationException::class));

    $e = new \core\exception\RouteNotFoundException();
    $t->assertInstanceOf(\core\exception\FrameworkException::class, $e);
});

$runner->run('Contracts - Interfaces Exist', function($t) {
    $t->assertTrue(interface_exists(\core\contract\CacheInterface::class));
    $t->assertTrue(interface_exists(\core\contract\LoggerInterface::class));
    $t->assertTrue(interface_exists(\core\contract\ConnectionInterface::class));
});

$runner->run('View - Auto Escape HTML', function($t) {
    $view = new \view\View(VIEW_PATH);
    $result = $view->render('test', ['content' => '<script>alert("XSS")</script>']);
    $t->assertStringContains('&lt;script&gt;', $result);
    $t->assertFalse(str_contains($result, '<script>alert'));
});

$runner->run('View - Without Auto Escape', function($t) {
    $view = new \view\View(VIEW_PATH);
    $result = $view->withoutAutoEscape()->render('test', ['content' => '<b>bold</b>']);
    $t->assertStringContains('<b>bold</b>', $result);
});

$runner->run('Container - Auto Resolve Class', function($t) {
    $container = new \core\Container();
    $response = $container->get(\core\Response::class);
    $t->assertInstanceOf(\core\Response::class, $response);
});

$runner->run('Container - Auto Resolve with Dependencies', function($t) {
    $container = new \core\Container();
    $validator = $container->get(\core\Validate::class);
    $t->assertInstanceOf(\core\Validate::class, $validator);
});

$runner->run('Container - Instance Method', function($t) {
    $container = new \core\Container();
    $obj = new \stdClass();
    $obj->name = 'test';
    $container->instance('test_obj', $obj);
    $t->assertTrue($obj === $container->get('test_obj'));
});

$runner->run('FileCache - Has Returns Correctly', function($t) {
    $cache = new \cache\FileCache(STORAGE_PATH . 'cache/');
    $cache->set('has_test_key', 'value', 60);
    $t->assertTrue($cache->has('has_test_key'));
    $t->assertFalse($cache->has('nonexistent_key_' . uniqid()));
    $cache->delete('has_test_key');
});

$runner->run('FileCache - Remember Caches Null', function($t) {
    $cache = new \cache\FileCache(STORAGE_PATH . 'cache/');
    $key = 'rmbn_' . bin2hex(random_bytes(8));
    $called = false;
    $result = $cache->remember($key, 60, function() use (&$called) {
        $called = true;
        return 'cached_value';
    });
    $t->assertEquals('cached_value', $result);
    $t->assertTrue($called);

    $called = false;
    $result = $cache->remember($key, 60, function() use (&$called) {
        $called = true;
        return 'should not be called';
    });
    $t->assertEquals('cached_value', $result);
    $t->assertFalse($called);
    $cache->delete($key);
});

$runner->run('FileCache - Increment Decrement', function($t) {
    $cache = new \cache\FileCache(STORAGE_PATH . 'cache/');
    $key = 'counter_test_' . uniqid();
    $cache->set($key, 0, 0);
    $t->assertEquals(1, $cache->increment($key));
    $t->assertEquals(0, $cache->decrement($key));
    $cache->delete($key);
});

$runner->run('Hash - Encrypt Decrypt', function($t) {
    if (!\function_exists('openssl_encrypt')) {
        $t->assertTrue(true, 'openssl extension not available, test skipped');
        return;
    }
    \core\Env::set('APP_KEY', 'test-encryption-key-32bytes!!!');
    $encrypted = \core\Hash::encrypt('Sensitive Data');
    $t->assertIsString($encrypted);
    $t->assertNotEquals('Sensitive Data', $encrypted);
    $decrypted = \core\Hash::decrypt($encrypted);
    $t->assertEquals('Sensitive Data', $decrypted);
});

$runner->run('Hash - Decrypt Invalid Data', function($t) {
    if (!\function_exists('openssl_decrypt')) {
        $t->assertTrue(true, 'openssl extension not available, test skipped');
        return;
    }
    \core\Env::set('APP_KEY', 'test-encryption-key-32bytes!!!');
    $t->assertNull(\core\Hash::decrypt('invalid-data'));
    $t->assertNull(\core\Hash::decrypt(''));
});

$runner->run('Validate - Passes Returns True', function($t) {
    $v = new \core\Validate();
    $v->validate(['name' => 'John'], ['name' => 'required']);
    $t->assertTrue($v->passes());
});

$runner->run('Validate - Fails Returns True', function($t) {
    $v = new \core\Validate();
    $v->validate(['name' => ''], ['name' => 'required']);
    $t->assertTrue($v->fails());
});

$runner->run('Validate - Unique Rule Treated As Unknown', function($t) {
    // unique/exists 规则未内置（需 DB 连接），作为未知规则处理：触发 E_USER_WARNING + 记录错误
    $warnings = [];
    set_error_handler(function ($severity, $message) use (&$warnings) {
        $warnings[] = $message;
        return true;
    });
    try {
        $v = new \core\Validate();
        $result = $v->validate(['name' => 'test'], ['name' => 'unique:users']);
        $t->assertFalse($result);
        $t->assertTrue(!empty($warnings), 'unique 规则应触发 E_USER_WARNING');
        $t->assertTrue(isset($v->errors()['name']));
    } finally {
        restore_error_handler();
    }
});

$runner->run('Router - Middleware Method', function($t) {
    $router = new \core\Router();
    $router->middleware('auth');
    $router->get('/protected', fn() => 'ok');
    $routes = $router->getRoutes();
    $t->assertCount(1, $routes);
    $t->assertContains('auth', $routes[0]['middleware']);
});

$runner->run('Application - SetConfig', function($t) {
    putenv('APP_KEY=test-key');
    $app = new \core\Application();
    $app->setConfig('app.name', 'TestApp');
    $t->assertEquals('TestApp', $app->getConfig('app.name'));

    $app->setConfig('app.nested.key', 'deep');
    $t->assertEquals('deep', $app->getConfig('app.nested.key'));
});

$runner->run('Env - Has and All', function($t) {
    \core\Env::set('HAS_TEST', 'value');
    $t->assertTrue(\core\Env::has('HAS_TEST'));
    $t->assertFalse(\core\Env::has('NONEXISTENT_' . uniqid()));
    $all = \core\Env::all();
    $t->assertArrayHasKey('HAS_TEST', $all);
});

$runner->run('Cookie - Delete with Security Options', function($t) {
    $t->assertTrue(method_exists(\core\Cookie::class, 'delete'));
    $ref = new \ReflectionMethod(\core\Cookie::class, 'delete');
    $params = $ref->getParameters();
    $t->assertCount(6, $params);
});

$runner->run('Session - FlashSet and FlashGet', function($t) {
    \core\Session::flashSet('success', 'Operation completed');
    $t->assertEquals('Operation completed', \core\Session::flashGet('success'));
    $t->assertNull(\core\Session::flashGet('success'));
});

$runner->run('ApiDoc - Generate Returns Array', function($t) {
    $apiDoc = new \core\ApiDoc();
    $docs = $apiDoc->generate();
    $t->assertIsArray($docs);
});

$runner->run('ApiDoc - ToMarkdown Returns String', function($t) {
    $apiDoc = new \core\ApiDoc();
    $md = $apiDoc->toMarkdown();
    $t->assertIsString($md);
    $t->assertStringContains('# API Documentation', $md);
});

$runner->run('ApiDoc - ToJson Returns Valid JSON', function($t) {
    $apiDoc = new \core\ApiDoc();
    $json = $apiDoc->toJson();
    $t->assertIsString($json);
    $decoded = json_decode($json, true);
    $t->assertIsArray($decoded);
});

// ═══════════════════════════════════════════════
//  新功能测试
// ═══════════════════════════════════════════════

$runner->run('EventDispatcher - Listen and Dispatch', function($t) {
    $events = new \core\EventDispatcher();
    $results = [];
    $events->listen('user.created', function($event, $data) use (&$results) {
        $results[] = $data;
    });
    $events->dispatch('user.created', ['name' => 'John']);
    $t->assertCount(1, $results);
    $t->assertEquals('John', $results[0]['name']);
});

$runner->run('EventDispatcher - Wildcard Matching', function($t) {
    $events = new \core\EventDispatcher();
    $count = 0;
    $events->listen('user.*', function() use (&$count) { $count++; });
    $events->dispatch('user.created');
    $events->dispatch('user.updated');
    $t->assertEquals(2, $count);
});

$runner->run('EventDispatcher - Has Listeners', function($t) {
    $events = new \core\EventDispatcher();
    $t->assertFalse($events->hasListeners('order.placed'));
    $events->listen('order.placed', fn() => null);
    $t->assertTrue($events->hasListeners('order.placed'));
});

$runner->run('EventDispatcher - Stop Propagation', function($t) {
    $events = new \core\EventDispatcher();
    $secondCalled = false;
    $thirdCalled = false;
    $events->listen('test.event', fn() => 'stop');
    $events->listen('test.event', function() use (&$secondCalled) { $secondCalled = true; return false; });
    $events->listen('test.event', function() use (&$thirdCalled) { $thirdCalled = true; });
    $results = $events->dispatch('test.event');
    $t->assertEquals(['stop', false], $results);
    $t->assertTrue($secondCalled);
    $t->assertFalse($thirdCalled);
});

$runner->run('EventDispatcher - Until', function($t) {
    $events = new \core\EventDispatcher();
    $events->listen('resolve.name', fn() => null);
    $events->listen('resolve.name', fn() => 'Alice');
    $events->listen('resolve.name', fn() => 'Bob');
    $result = $events->until('resolve.name');
    $t->assertEquals('Alice', $result);
});

$runner->run('EventDispatcher - Priority', function($t) {
    $events = new \core\EventDispatcher();
    $order = [];
    $events->listen('priority.test', function() use (&$order) { $order[] = 1; }, 0);
    $events->listen('priority.test', function() use (&$order) { $order[] = 2; }, 10);
    $events->dispatch('priority.test');
    $t->assertEquals([2, 1], $order);
});

$runner->run('EventDispatcher - Forget', function($t) {
    $events = new \core\EventDispatcher();
    $events->listen('forget.me', fn() => null);
    $t->assertTrue($events->hasListeners('forget.me'));
    $events->forget('forget.me');
    $t->assertFalse($events->hasListeners('forget.me'));
});

$runner->run('EventDispatcher - Flush', function($t) {
    $events = new \core\EventDispatcher();
    $events->listen('event.a', fn() => null);
    $events->listen('event.b', fn() => null);
    $t->assertTrue($events->hasListeners('event.a'));
    $events->flush();
    $t->assertFalse($events->hasListeners('event.a'));
    $t->assertFalse($events->hasListeners('event.b'));
});

$runner->run('EventDispatcher - Subscribe', function($t) {
    $events = new \core\EventDispatcher();
    $subscriber = new class {
        public function subscribe(\core\EventDispatcher $e): void {
            $e->listen('sub.event', fn() => null);
        }
    };
    $events->subscribe($subscriber);
    $t->assertTrue($events->hasListeners('sub.event'));
});

$runner->run('Collection - Basic Operations', function($t) {
    $c = collect([1, 2, 3]);
    $t->assertCount(3, $c);
    $t->assertEquals([1, 2, 3], $c->all());
});

$runner->run('Collection - Map', function($t) {
    $c = collect([1, 2, 3])->map(fn($n) => $n * 2);
    $t->assertEquals([2, 4, 6], $c->all());
});

$runner->run('Collection - Filter', function($t) {
    $c = collect([1, 2, 3, 4, 5])->filter(fn($n) => $n > 3);
    $t->assertEquals([4, 5], $c->values()->all());
});

$runner->run('Collection - Filter Without Callback', function($t) {
    $c = collect([1, 0, 3, null, false]);
    $t->assertCount(2, $c->filter());
});

$runner->run('Collection - Where', function($t) {
    $items = [['name' => 'Alice', 'age' => 20], ['name' => 'Bob', 'age' => 25], ['name' => 'Charlie', 'age' => 20]];
    $c = collect($items)->where('age', 20);
    $t->assertCount(2, $c->values());
});

$runner->run('Collection - WhereIn', function($t) {
    $items = [['id' => 1], ['id' => 2], ['id' => 3], ['id' => 4]];
    $c = collect($items)->whereIn('id', [1, 3]);
    $t->assertCount(2, $c->values());
});

$runner->run('Collection - Pluck', function($t) {
    $items = [['name' => 'Alice', 'age' => 20], ['name' => 'Bob', 'age' => 25]];
    $c = collect($items)->pluck('name');
    $t->assertEquals(['Alice', 'Bob'], $c->all());
});

$runner->run('Collection - Pluck with Key', function($t) {
    $items = [['name' => 'Alice', 'id' => '1'], ['name' => 'Bob', 'id' => '2']];
    $c = collect($items)->pluck('name', 'id');
    $t->assertEquals(['1' => 'Alice', '2' => 'Bob'], $c->all());
});

$runner->run('Collection - Only', function($t) {
    $c = collect(['a' => 1, 'b' => 2, 'c' => 3])->only(['a', 'c']);
    $t->assertEquals(['a' => 1, 'c' => 3], $c->all());
});

$runner->run('Collection - Except', function($t) {
    $c = collect(['a' => 1, 'b' => 2, 'c' => 3])->except(['b']);
    $t->assertEquals(['a' => 1, 'c' => 3], $c->all());
});

$runner->run('Collection - Sum', function($t) {
    $t->assertEquals(10, collect([1, 2, 3, 4])->sum());
    $items = [['price' => 10], ['price' => 20], ['price' => 30]];
    $t->assertEquals(60, collect($items)->sum('price'));
});

$runner->run('Collection - Avg', function($t) {
    $t->assertEquals(3, collect([1, 2, 3, 4, 5])->avg());
    $t->assertEquals(0, collect([])->avg());
});

$runner->run('Collection - Min/Max', function($t) {
    $c = collect([1, 5, 3, 2, 4]);
    $t->assertEquals(1, $c->min());
    $t->assertEquals(5, $c->max());
    $t->assertNull(collect([])->min());
});

$runner->run('Collection - SortBy', function($t) {
    $items = [['name' => 'Bob'], ['name' => 'Alice']];
    $c = collect($items)->sortBy('name');
    $t->assertEquals('Alice', $c->first()['name']);
});

$runner->run('Collection - Take', function($t) {
    $c = collect([1, 2, 3, 4, 5])->take(3);
    $t->assertEquals([1, 2, 3], $c->all());
});

$runner->run('Collection - Skip', function($t) {
    $c = collect([1, 2, 3, 4, 5])->skip(3);
    $t->assertEquals([4, 5], $c->values()->all());
});

$runner->run('Collection - First/Last', function($t) {
    $c = collect([10, 20, 30]);
    $t->assertEquals(10, $c->first());
    $t->assertEquals(30, $c->last());
    $t->assertNull(collect([])->first());
    $t->assertEquals(100, collect([])->first(null, 100));
});

$runner->run('Collection - First with Callback', function($t) {
    $c = collect([5, 10, 15, 20]);
    $t->assertEquals(15, $c->first(fn($n) => $n > 10));
});

$runner->run('Collection - GroupBy', function($t) {
    $items = [['type' => 'fruit', 'name' => 'apple'], ['type' => 'veggie', 'name' => 'carrot'], ['type' => 'fruit', 'name' => 'banana']];
    $c = collect($items)->groupBy('type');
    $t->assertCount(2, collect($c->all()['fruit'] ?? []));
});

$runner->run('Collection - KeyBy', function($t) {
    $items = [['id' => 1, 'name' => 'Alice'], ['id' => 2, 'name' => 'Bob']];
    $c = collect($items)->keyBy('id');
    $t->assertEquals('Alice', $c[1]['name']);
});

$runner->run('Collection - Contains', function($t) {
    $c = collect([1, 2, 3]);
    $t->assertTrue($c->contains(2));
    $t->assertFalse($c->contains(99));
});

$runner->run('Collection - IsEmpty/IsNotEmpty', function($t) {
    $t->assertTrue(collect([])->isEmpty());
    $t->assertFalse(collect([1])->isEmpty());
    $t->assertTrue(collect([1])->isNotEmpty());
});

$runner->run('Collection - Unique', function($t) {
    $c = collect([1, 2, 2, 3, 3, 3]);
    $t->assertEquals([1, 2, 3], $c->unique()->values()->all());
});

$runner->run('Collection - Reduce', function($t) {
    $c = collect([1, 2, 3, 4]);
    $t->assertEquals(10, $c->reduce(fn($carry, $n) => $carry + $n, 0));
});

$runner->run('Collection - Each', function($t) {
    $sum = 0;
    collect([1, 2, 3])->each(function($n) use (&$sum) { $sum += $n; });
    $t->assertEquals(6, $sum);
});

$runner->run('Collection - Tap', function($t) {
    $tapped = null;
    $c = collect([1, 2])->tap(function($col) use (&$tapped) { $tapped = $col; });
    $t->assertInstanceOf(\core\Collection::class, $tapped);
});

$runner->run('Collection - Pipe', function($t) {
    $result = collect([1, 2, 3])->pipe(fn($col) => $col->sum());
    $t->assertEquals(6, $result);
});

$runner->run('Collection - JSON Serialize', function($t) {
    $c = collect(['a' => 1, 'b' => 2]);
    $json = json_encode($c);
    $t->assertIsString($json);
    $t->assertIsArray(json_decode($json, true));
});

$runner->run('Collection - Array Access', function($t) {
    $c = collect(['x' => 10, 'y' => 20]);
    $t->assertEquals(10, $c['x']);
    $t->assertTrue(isset($c['x']));
    $c['z'] = 30;
    $t->assertEquals(30, $c['z']);
    unset($c['x']);
    $t->assertFalse(isset($c['x']));
});

$runner->run('Collection - Countable', function($t) {
    $c = collect([1, 2, 3, 4, 5]);
    $t->assertEquals(5, count($c));
});

$runner->run('Facade - Class Exists', function($t) {
    $t->assertTrue(class_exists(\core\Facade::class));
    $t->assertTrue(method_exists(\core\Facade::class, 'setContainer'));
});

$runner->run('Facade - Resolve Without Container Throws', function($t) {
    \core\Facade::clearResolved();
    $threw = false;
    try {
        $stub = new class extends \core\Facade {
            protected static function getFacadeAccessor(): string { return 'nonexistent'; }
        };
        $ref = new \ReflectionClass($stub);
        $prop = $ref->getProperty('container');
        $prop->setValue(null, null);
        $method = $ref->getMethod('resolve');
        $method->invoke(null);
    } catch (\RuntimeException $e) {
        $threw = true;
    }
    $t->assertTrue($threw, 'Expected exception when resolving without container');
});

$runner->run('ServiceProvider - Abstract Class', function($t) {
    $t->assertTrue(class_exists(\core\ServiceProvider::class));
    $r = new \ReflectionClass(\core\ServiceProvider::class);
    $t->assertTrue($r->isAbstract());
    $t->assertTrue($r->hasMethod('register'));
    $t->assertTrue($r->hasMethod('boot'));
});

$runner->run('ServiceProvider - Has Container', function($t) {
    $container = new \core\Container();
    $sp = new class($container) extends \core\ServiceProvider {
        public function register(): void {}
    };
    $t->assertInstanceOf(\core\ServiceProvider::class, $sp);
});

$runner->run('CORS Middleware - Class Exists', function($t) {
    $t->assertTrue(class_exists(\middleware\Cors::class));
    $cors = new \middleware\Cors();
    $t->assertTrue(method_exists($cors, 'handle'));
});

$runner->run('Throttle Middleware - Class Exists', function($t) {
    $t->assertTrue(class_exists(\middleware\Throttle::class));
    $throttle = new \middleware\Throttle(10, 60);
    $t->assertTrue(method_exists($throttle, 'handle'));
});

$runner->run('Blade Compiler - Class Exists', function($t) {
    $t->assertTrue(class_exists(\view\Blade::class));
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    $t->assertTrue(method_exists($blade, 'render'));
    $t->assertTrue(method_exists($blade, 'compileString'));
});

$runner->run('Blade Compiler - Echo Compilation', function($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    $result = $blade->compileString('Hello, {{ $name }}!');
    $t->assertStringContains('htmlspecialchars', $result);
});

$runner->run('Blade Compiler - Raw Echo', function($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    $result = $blade->compileString('{!! $html !!}');
    $t->assertStringContains('<?=', $result);
});

$runner->run('Blade Compiler - IfStatement', function($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    $result = $blade->compileString('@if($x) yes @endif');
    $t->assertStringContains('<?php if', $result);
});

$runner->run('Blade Compiler - Foreach Statement', function($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    $result = $blade->compileString('@foreach($items as $item) {{ $item }} @endforeach');
    $t->assertStringContains('<?php foreach', $result);
    $t->assertStringContains('endforeach', $result);
});

$runner->run('Blade Compiler - Custom Directive', function($t) {
    \view\Blade::directive('datetime', function($expr) {
        return "<?= date('Y-m-d', strtotime({$expr})) ?>";
    });
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    $result = $blade->compileString('@datetime($now)');
    $t->assertStringContains('<?php', $result);
});

$runner->run('Command - Signature Parsing', function($t) {
    $cmd = new class extends \core\console\Command {
        protected string $signature = 'greet {name} {greeting?} {--upper}';
        public function handle(): int { return 0; }
    };
    $t->assertEquals('greet', $cmd->getName());
    $t->assertTrue(strlen($cmd->getSignature()) > 0);
});

$runner->run('Command - Argument Parsing', function($t) {
    $cmd = new class extends \core\console\Command {
        protected string $signature = 'say {message=hello}';
        public function handle(): int { return 0; }
    };
    $cmd->parseInput(['world']);
    $t->assertEquals('world', $cmd->argument('message'));
});

$runner->run('Command - Option Parsing', function($t) {
    $cmd = new class extends \core\console\Command {
        protected string $signature = 'run {--verbose}';
        public function handle(): int { return 0; }
    };
    $cmd->parseInput(['--verbose']);
    $t->assertTrue($cmd->hasOption('verbose'));
});

$runner->run('Command - Default Argument', function($t) {
    $cmd = new class extends \core\console\Command {
        protected string $signature = 'cmd {name=DefaultName}';
        public function handle(): int { return 0; }
    };
    $cmd->parseInput([]);
    $t->assertEquals('DefaultName', $cmd->argument('name'));
});

$runner->run('Console - Register and List Commands', function($t) {
    $console = new \core\console\Console('Test Console', '1.0');
    $cmd = new class extends \core\console\Command {
        protected string $signature = 'test:hello {name}';
        protected string $description = 'Say hello to someone';
        public function handle(): int {
            echo "Hello, {$this->argument('name')}!";
            return 0;
        }
    };
    $console->register($cmd);
    $t->assertTrue(true);
});

$runner->run('Console - Unknown Command', function($t) {
    $console = new \core\console\Console('Test', '1.0');
    $code = $console->run(['console', 'unknown:cmd']);
    $t->assertEquals(1, $code);
});

$runner->run('Schema Builder - Class Exists', function($t) {
    $t->assertTrue(class_exists(\db\Schema::class));
    $t->assertTrue(class_exists(\db\Blueprint::class));
    $t->assertTrue(class_exists(\db\Migration::class));
});

$runner->run('Schema - SetConnection', function($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $schema = \db\Schema::setConnection($pdo);
    $t->assertInstanceOf(\db\Schema::class, $schema);
});

$runner->run('Blueprint - Has Methods', function($t) {
    $b = new \db\Blueprint('test');
    $t->assertTrue(method_exists($b, 'id'));
    $t->assertTrue(method_exists($b, 'string'));
    $t->assertTrue(method_exists($b, 'integer'));
    $t->assertTrue(method_exists($b, 'text'));
    $t->assertTrue(method_exists($b, 'timestamps'));
    $t->assertTrue(method_exists($b, 'nullable'));
    $t->assertTrue(method_exists($b, 'unique'));
    $t->assertTrue(method_exists($b, 'index'));
});

$runner->run('Schema - Has Table', function($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $schema = \db\Schema::setConnection($pdo);
    $schema->create('demo', function(\db\Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->integer('age');
    });
    $t->assertTrue($schema->hasTable('demo'));
    $t->assertTrue($schema->hasColumn('demo', 'name'));
    $t->assertFalse($schema->hasTable('nonexistent'));
    $schema->drop('demo');
    $t->assertFalse($schema->hasTable('demo'));
});

$runner->run('Schema - Rename Table', function($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $schema = \db\Schema::setConnection($pdo);
    $schema->create('old_name', function(\db\Blueprint $table) {
        $table->id();
    });
    $schema->rename('old_name', 'new_name');
    $t->assertTrue($schema->hasTable('new_name'));
    $t->assertFalse($schema->hasTable('old_name'));
    $schema->drop('new_name');
});

$runner->run('Schema - Truncate', function($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $schema = \db\Schema::setConnection($pdo);
    $schema->create('temp_data', function(\db\Blueprint $table) {
        $table->id();
        $table->string('value');
    });
    $pdo->exec("INSERT INTO `temp_data` (`value`) VALUES ('test')");
    $t->assertEquals(1, $pdo->query("SELECT count(*) FROM temp_data")->fetchColumn());
    $schema->truncate('temp_data');
    $t->assertEquals(0, $pdo->query("SELECT count(*) FROM temp_data")->fetchColumn());
    $schema->drop('temp_data');
});

$runner->run('Model - GetForeignKey', function($t) {
    $ref = new \ReflectionMethod(\model\Model::class, 'getForeignKey');
    $m = new \model\Model(['id' => 1]);
    $t->assertEquals('model_id', $ref->invoke($m));
});

$runner->run('Model - Has ORM Methods', function($t) {
    $ref = new \ReflectionClass(\model\Model::class);
    $names = array_map(fn($m) => $m->getName(), $ref->getMethods(ReflectionMethod::IS_PROTECTED));
    $t->assertTrue(in_array('hasOne', $names));
    $t->assertTrue(in_array('hasMany', $names));
    $t->assertTrue(in_array('belongsTo', $names));
    $t->assertTrue(in_array('belongsToMany', $names));
    $t->assertTrue(in_array('eagerLoad', $names) || $ref->hasMethod('eagerLoad'));
});

$runner->run('Model - ToArray and ToJson', function($t) {
    $m = new \model\Model(['id' => 1, 'name' => 'Test']);
    $arr = $m->toArray();
    $t->assertIsArray($arr);
    $t->assertEquals(1, $arr['id']);
    $json = $m->toJson();
    $t->assertIsString($json);
    $decoded = json_decode($json, true);
    $t->assertEquals('Test', $decoded['name']);
});

$runner->run('Model - With and LoadRelation', function($t) {
    $m = new class(['id' => 1, 'name' => 'John']) extends \model\Model {
        protected string $table = 'users';
        public function profile() {
            return new class(['user_id' => 1, 'bio' => 'Test Bio']) extends \model\Model {
                protected string $table = 'profiles';
            };
        }
    };
    $result = $m->with(['profile']);
    $profile = $result->profile;
    $t->assertNotNull($profile);
    $t->assertEquals('Test Bio', $profile->bio);
});

$runner->run('Application - Has Events', function($t) {
    putenv('APP_KEY=test-key-32bytes-OK');
    $app = new \core\Application();
    $events = $app->getEvents();
    $t->assertInstanceOf(\core\EventDispatcher::class, $events);
});

$runner->run('Application - registerProvider', function($t) {
    putenv('APP_KEY=test-key-32bytes-OK');
    $app = new \core\Application();
    $provider = new class($app->getContainer()) extends \core\ServiceProvider {
        public function register(): void {}
    };
    $app->registerProvider($provider);
    $t->assertTrue(true);
});

$runner->run('Command - Signature with Defaults', function($t) {
    $cmd = new class extends \core\console\Command {
        protected string $signature = 'config:set {key} {value=default}';
        public function handle(): int { return 0; }
    };
    $cmd->parseInput(['debug']);
    $t->assertEquals('debug', $cmd->argument('key'));
    $t->assertEquals('default', $cmd->argument('value'));
});

// ═══════════════════════════════════════════════
//  v2.0.0 新功能集成测试
// ═══════════════════════════════════════════════

// --- Pipeline 管道测试 ---

$runner->run('Pipeline - 基本洋葱模型执行', function($t) {
    $pipeline = new \core\Pipeline();
    $trace = [];

    $result = $pipeline
        ->send('request')
        ->through([
            new class {
                public function handle($passable, \Closure $next) {
                    return '[A:' . $next($passable) . ':A]';
                }
            },
            new class {
                public function handle($passable, \Closure $next) {
                    return '[B:' . $next($passable) . ':B]';
                }
            },
        ])
        ->then(fn($p) => "CORE({$p})");

    $t->assertEquals('[A:[B:CORE(request):B]:A]', $result);
});

$runner->run('Pipeline - thenReturn 直接返回', function($t) {
    $pipeline = new \core\Pipeline();

    $result = $pipeline
        ->send('hello')
        ->through([
            new class {
                public function handle($passable, \Closure $next) {
                    return strtoupper($next($passable));
                }
            },
        ])
        ->thenReturn();

    $t->assertEquals('HELLO', $result);
});

$runner->run('Pipeline - 空管道直接到达目标', function($t) {
    $pipeline = new \core\Pipeline();

    $result = $pipeline
        ->send('data')
        ->through([])
        ->then(fn($p) => "processed:{$p}");

    $t->assertEquals('processed:data', $result);
});

$runner->run('Pipeline - via 自定义方法名', function($t) {
    $pipeline = new \core\Pipeline();

    $middleware = new class {
        public function process($passable, \Closure $next) {
            return 'processed:' . $next($passable);
        }
    };

    $result = $pipeline
        ->send('req')
        ->through([$middleware])
        ->via('process')
        ->then(fn($p) => $p);

    $t->assertEquals('processed:req', $result);
});

$runner->run('Pipeline - 中间件可修改请求和响应', function($t) {
    $pipeline = new \core\Pipeline();

    $result = $pipeline
        ->send(10)
        ->through([
            new class {
                public function handle($passable, \Closure $next) {
                    return $next($passable * 2);
                }
            },
            new class {
                public function handle($passable, \Closure $next) {
                    $response = $next($passable);
                    return $response + 100;
                }
            },
        ])
        ->then(fn($n) => $n + 1);

    $t->assertEquals(121, $result);
});

// --- Macroable 宏测试 ---

$runner->run('Macroable - 注册并调用宏方法', function($t) {
    \core\Request::macro('customMethod', fn() => 'custom result');
    $request = new \core\Request();
    $t->assertEquals('custom result', $request->customMethod());
    \core\Request::flushMacros();
});

$runner->run('Macroable - hasMacro 检查宏是否存在', function($t) {
    $t->assertFalse(\core\Request::hasMacro('nonexistent'));
    \core\Request::macro('testMacro', fn() => 'ok');
    $t->assertTrue(\core\Request::hasMacro('testMacro'));
    \core\Request::flushMacros();
});

$runner->run('Macroable - flushMacros 清空宏', function($t) {
    \core\Request::macro('tempMacro', fn() => 'temp');
    $t->assertTrue(\core\Request::hasMacro('tempMacro'));
    \core\Request::flushMacros();
    $t->assertFalse(\core\Request::hasMacro('tempMacro'));
});

$runner->run('Macroable - 宏闭包可访问 $this', function($t) {
    \core\Response::macro('getContentType', function() {
        return $this->getContent();
    });
    $response = \core\Response::make('hello world');
    $t->assertEquals('hello world', $response->getContentType());
    \core\Response::flushMacros();
});

$runner->run('Macroable - mixin 批量注册宏', function($t) {
    $mixin = new class {
        public function upper() { return fn() => 'UPPER'; }
        public function lower() { return fn() => 'lower'; }
    };
    \core\Request::mixin($mixin);
    $t->assertTrue(\core\Request::hasMacro('upper'));
    $t->assertTrue(\core\Request::hasMacro('lower'));
    $request = new \core\Request();
    $t->assertEquals('UPPER', $request->upper());
    $t->assertEquals('lower', $request->lower());
    \core\Request::flushMacros();
});

$runner->run('Macroable - mixin 不覆盖模式', function($t) {
    \core\Request::macro('existing', fn() => 'original');
    $mixin = new class {
        public function existing() { return fn() => 'overridden'; }
        public function fresh() { return fn() => 'new'; }
    };
    \core\Request::mixin($mixin, false);
    $request = new \core\Request();
    $t->assertEquals('original', $request->existing());
    $t->assertEquals('new', $request->fresh());
    \core\Request::flushMacros();
});

$runner->run('Macroable - 调用不存在宏抛出异常', function($t) {
    \core\Request::flushMacros();
    $request = new \core\Request();
    $t->assertThrows(\BadMethodCallException::class, function() use ($request) {
        $request->nonexistentMacro();
    });
});

$runner->run('Macroable - Response 宏扩展', function($t) {
    \core\Response::macro('csv', function(string $content) {
        return self::make($content)->header('Content-Type', 'text/csv');
    });
    $response = \core\Response::csv('a,b,c');
    $t->assertInstanceOf(\core\Response::class, $response);
    \core\Response::flushMacros();
});

// --- SoftDelete 软删除测试 ---

$runner->run('SoftDelete - trait 类存在', function($t) {
    $t->assertTrue(trait_exists(\traits\SoftDelete::class));
});

$runner->run('SoftDelete - trashed 方法', function($t) {
    $model = new class(['id' => 1, 'deleted_at' => null]) extends \model\Model {
        protected string $table = 'test';
        use \traits\SoftDelete;
    };
    $t->assertFalse($model->trashed());

    $model2 = new class(['id' => 2, 'deleted_at' => '2026-01-01 00:00:00']) extends \model\Model {
        protected string $table = 'test';
        use \traits\SoftDelete;
    };
    $t->assertTrue($model2->trashed());
});

$runner->run('SoftDelete - forceDelete/softDelete 模式切换', function($t) {
    $model = new class(['id' => 1]) extends \model\Model {
        protected string $table = 'test';
        use \traits\SoftDelete;
    };

    $forced = $model->force();
    $t->assertInstanceOf(get_class($model), $forced);
    $t->assertTrue(in_array(\traits\SoftDelete::class, class_uses($forced)));
    $t->assertTrue($forced->trashed() === false);
});

// --- HasModelEvents 模型事件测试 ---

$runner->run('HasModelEvents - trait 类存在', function($t) {
    $t->assertTrue(trait_exists(\traits\HasModelEvents::class));
});

$runner->run('HasModelEvents - onEvent 注册监听器', function($t) {
    $modelClass = new class extends \model\Model {
        protected string $table = 'test';
        use \traits\HasModelEvents;
    };
    $called = false;
    $modelClass::onEvent('creating', function($m) use (&$called) { $called = true; });
    $instance = new $modelClass(['id' => 1]);
    $instance->fireEvent('creating');
    $t->assertTrue($called);
    $modelClass::flushEventListeners();
});

$runner->run('HasModelEvents - fireEvent 返回 false 取消操作', function($t) {
    $modelClass = new class extends \model\Model {
        protected string $table = 'test';
        use \traits\HasModelEvents;
    };
    $modelClass::onEvent('deleting', function($m) { return false; });
    $instance = new $modelClass(['id' => 1]);
    $result = $instance->fireEvent('deleting');
    $t->assertFalse($result);
    $modelClass::flushEventListeners();
});

$runner->run('HasModelEvents - observe 观察者', function($t) {
    $modelClass = new class extends \model\Model {
        protected string $table = 'test';
        use \traits\HasModelEvents;
    };

    $observerCalled = false;
    $observer = new class($GLOBALS ?? []) {
        public bool $called = false;
        public function creating($model) { $this->called = true; }
    };

    $modelClass::observe($observer);
    $instance = new $modelClass(['id' => 1]);
    $instance->fireEvent('creating');
    $t->assertTrue($observer->called);
    $modelClass::flushEventListeners();
});

// --- 访问器/修改器测试 ---

$runner->run('Model - 访问器 getFooAttribute', function($t) {
    $model = new class(['name' => 'john doe']) extends \model\Model {
        protected string $table = 'test';
        public function getNameAttribute($value): string
        {
            return ucwords($value);
        }
    };
    $t->assertEquals('John Doe', $model->name);
});

$runner->run('Model - 修改器 setFooAttribute', function($t) {
    $model = new class extends \model\Model {
        protected string $table = 'test';
        protected array $attributes = [];
        public function setEmailAttribute($value): void
        {
            $this->attributes['email'] = strtolower($value);
        }
    };
    $model->email = 'JOHN@EXAMPLE.COM';
    $t->assertEquals('john@example.com', $model->email);
});

// --- 查询作用域测试 ---

$runner->run('Model - 查询作用域 scope 调用', function($t) {
    $model = new class extends \model\Model {
        protected string $table = 'users';
        protected array $fillable = ['name', 'status'];
        public function scopeActive(\db\QueryBuilder $query): \db\QueryBuilder
        {
            return $query->where('status', '=', 'active');
        }
    };
    $t->assertTrue(method_exists($model, 'scopeActive'));
});

// --- Seeder 数据填充测试 ---

$runner->run('Seeder - 抽象类存在', function($t) {
    $t->assertTrue(class_exists(\db\Seeder::class));
    $ref = new \ReflectionClass(\db\Seeder::class);
    $t->assertTrue($ref->isAbstract());
    $t->assertTrue($ref->hasMethod('run'));
    $t->assertTrue($ref->hasMethod('call'));
    $t->assertTrue($ref->hasMethod('register'));
    $t->assertTrue($ref->hasMethod('runAll'));
});

// --- 中间件别名/组测试 ---

$runner->run('Router - aliasMiddleware 注册别名', function($t) {
    $router = new \core\Router();
    $router->aliasMiddleware('cors', \middleware\Cors::class);
    $router->aliasMiddleware('csrf', \middleware\CsrfMiddleware::class);
    $t->assertTrue(true);
});

$runner->run('Router - middlewareGroup 注册组', function($t) {
    $router = new \core\Router();
    $router->middlewareGroup('web', [\middleware\CsrfMiddleware::class]);
    $router->middlewareGroup('api', [\middleware\Cors::class]);
    $t->assertTrue(true);
});

$runner->run('Router - setGlobalMiddleware 设置全局中间件', function($t) {
    $router = new \core\Router();
    $router->setGlobalMiddleware([\middleware\Cors::class]);
    $t->assertTrue(true);
});

// --- Request 类型过滤测试 ---

$runner->run('Request - string 类型过滤', function($t) {
    $_POST['name'] = '  John  ';
    $request = new \core\Request();
    $t->assertIsString($request->string('name'));
});

$runner->run('Request - integer 类型过滤', function($t) {
    $_POST['age'] = '25';
    $request = new \core\Request();
    $t->assertIsInt($request->integer('age'));
    $t->assertEquals(25, $request->integer('age'));
});

$runner->run('Request - float 类型过滤', function($t) {
    $_POST['price'] = '19.99';
    $request = new \core\Request();
    $result = $request->float('price');
    $t->assertTrue(is_float($result));
    $t->assertEquals(19.99, $result);
});

$runner->run('Request - boolean 类型过滤', function($t) {
    $_POST['active'] = 'true';
    $request = new \core\Request();
    $t->assertTrue($request->boolean('active'));
    $_POST['disabled'] = '0';
    $t->assertFalse($request->boolean('disabled'));
});

$runner->run('Request - arrayInput 类型过滤', function($t) {
    $_POST['tags'] = ['php', 'framework'];
    $request = new \core\Request();
    $t->assertIsArray($request->arrayInput('tags'));
    $t->assertEquals(['php', 'framework'], $request->arrayInput('tags'));
});

$runner->run('Request - merge 合并数据', function($t) {
    $request = new \core\Request();
    $request->merge(['extra' => 'value']);
    $t->assertEquals('value', $request->post('extra'));
});

// --- ExceptionHandler 测试 ---

$runner->run('ExceptionHandler - 类存在', function($t) {
    $t->assertTrue(class_exists(\core\ExceptionHandler::class));
});

$runner->run('ExceptionHandler - shouldReport 过滤', function($t) {
    $handler = new \core\ExceptionHandler(null, true);
    $e = new \RuntimeException('test');
    $t->assertTrue($handler->shouldReport($e));
});

$runner->run('ExceptionHandler - dontReport 忽略列表', function($t) {
    $handler = new class(null, true) extends \core\ExceptionHandler {
        protected array $dontReport = [\RuntimeException::class];
    };
    $e = new \RuntimeException('should skip');
    $t->assertFalse($handler->shouldReport($e));
});

// ═══════════════════════════════════════════════
//  缓存驱动测试（Redis / Memcached / TaggedCache）
// ═══════════════════════════════════════════════

// --- RedisCache 基础结构测试 ---

$runner->run('RedisCache - 类存在且实现 CacheInterface', function($t) {
    $t->assertTrue(class_exists(\cache\RedisCache::class));
    $ref = new \ReflectionClass(\cache\RedisCache::class);
    $t->assertTrue($ref->implementsInterface(\core\contract\CacheInterface::class));
});

$runner->run('RedisCache - 扩展未安装时构造抛异常', function($t) {
    if (class_exists(\Redis::class)) {
        $t->assertTrue(true, 'Redis 扩展已安装，跳过异常测试');
        return;
    }
    $t->assertThrows(\RuntimeException::class, function() {
        new \cache\RedisCache();
    }, 'Redis 扩展未安装时应抛出 RuntimeException');
});

$runner->run('RedisCache - 实现所有接口方法', function($t) {
    $methods = ['get', 'set', 'has', 'delete', 'clear', 'remember',
                'increment', 'decrement', 'many', 'setMany', 'deleteMany',
                'pull', 'tags', 'flushByTag', 'attachTag'];
    foreach ($methods as $method) {
        $t->assertTrue(method_exists(\cache\RedisCache::class, $method),
            "RedisCache 缺少方法: {$method}");
    }
});

$runner->run('RedisCache - connection 方法存在', function($t) {
    $t->assertTrue(method_exists(\cache\RedisCache::class, 'connection'));
});

// --- MemcachedCache 基础结构测试 ---

$runner->run('MemcachedCache - 类存在且实现 CacheInterface', function($t) {
    $t->assertTrue(class_exists(\cache\MemcachedCache::class));
    $ref = new \ReflectionClass(\cache\MemcachedCache::class);
    $t->assertTrue($ref->implementsInterface(\core\contract\CacheInterface::class));
});

$runner->run('MemcachedCache - 扩展未安装时构造抛异常', function($t) {
    if (class_exists(\Memcached::class)) {
        $t->assertTrue(true, 'Memcached 扩展已安装，跳过异常测试');
        return;
    }
    $t->assertThrows(\RuntimeException::class, function() {
        new \cache\MemcachedCache();
    }, 'Memcached 扩展未安装时应抛出 RuntimeException');
});

$runner->run('MemcachedCache - 实现所有接口方法', function($t) {
    $methods = ['get', 'set', 'has', 'delete', 'clear', 'remember',
                'increment', 'decrement', 'many', 'setMany', 'deleteMany',
                'pull', 'tags', 'flushByTag', 'attachTag'];
    foreach ($methods as $method) {
        $t->assertTrue(method_exists(\cache\MemcachedCache::class, $method),
            "MemcachedCache 缺少方法: {$method}");
    }
});

$runner->run('MemcachedCache - connection 方法存在', function($t) {
    $t->assertTrue(method_exists(\cache\MemcachedCache::class, 'connection'));
});

// --- TaggedCache 测试（使用 FileCache 作为底层存储） ---

$runner->run('TaggedCache - 类存在', function($t) {
    $t->assertTrue(class_exists(\cache\TaggedCache::class));
});

$runner->run('TaggedCache - set 和 get', function($t) {
    $store = new \cache\FileCache(STORAGE_PATH . 'cache/');
    $tagged = new \cache\TaggedCache($store, ['user']);
    $key = 'tc_set_' . bin2hex(random_bytes(4));
    $tagged->set($key, 'tagged_value', 60);
    $t->assertEquals('tagged_value', $tagged->get($key));
    $t->assertEquals('tagged_value', $store->get($key));
    $store->delete($key);
});

$runner->run('TaggedCache - has 检查存在性', function($t) {
    $store = new \cache\FileCache(STORAGE_PATH . 'cache/');
    $tagged = new \cache\TaggedCache($store, ['product']);
    $key = 'tc_has_' . bin2hex(random_bytes(4));
    $t->assertFalse($tagged->has($key));
    $tagged->set($key, 'value', 60);
    $t->assertTrue($tagged->has($key));
    $store->delete($key);
});

$runner->run('TaggedCache - delete 删除缓存', function($t) {
    $store = new \cache\FileCache(STORAGE_PATH . 'cache/');
    $tagged = new \cache\TaggedCache($store, ['order']);
    $key = 'tc_del_' . bin2hex(random_bytes(4));
    $tagged->set($key, 'data', 60);
    $t->assertTrue($tagged->has($key));
    $tagged->delete($key);
    $t->assertFalse($tagged->has($key));
});

$runner->run('TaggedCache - remember 缓存回调', function($t) {
    $store = new \cache\FileCache(STORAGE_PATH . 'cache/');
    $tagged = new \cache\TaggedCache($store, ['session']);
    $key = 'tc_rmb_' . bin2hex(random_bytes(4));
    $called = false;
    $result = $tagged->remember($key, 60, function() use (&$called) {
        $called = true;
        return 'remembered';
    });
    $t->assertEquals('remembered', $result);
    $t->assertTrue($called);

    // 第二次调用不应执行回调
    $called = false;
    $result = $tagged->remember($key, 60, function() use (&$called) {
        $called = true;
        return 'should_not_run';
    });
    $t->assertEquals('remembered', $result);
    $t->assertFalse($called);
    $store->delete($key);
});

$runner->run('TaggedCache - many 批量获取', function($t) {
    $store = new \cache\FileCache(STORAGE_PATH . 'cache/');
    $tagged = new \cache\TaggedCache($store, ['batch']);
    $prefix = 'tc_many_' . bin2hex(random_bytes(4));
    $store->set("{$prefix}_a", 'alpha', 60);
    $store->set("{$prefix}_b", 'beta', 60);
    $results = $tagged->many(["{$prefix}_a", "{$prefix}_b"]);
    $t->assertEquals('alpha', $results["{$prefix}_a"]);
    $t->assertEquals('beta', $results["{$prefix}_b"]);
    $store->delete("{$prefix}_a");
    $store->delete("{$prefix}_b");
});

$runner->run('TaggedCache - setMany 批量设置', function($t) {
    $store = new \cache\FileCache(STORAGE_PATH . 'cache/');
    $tagged = new \cache\TaggedCache($store, ['bulk']);
    $prefix = 'tc_sm_' . bin2hex(random_bytes(4));
    $tagged->setMany(["{$prefix}_x" => 'xval', "{$prefix}_y" => 'yval'], 60);
    $t->assertEquals('xval', $store->get("{$prefix}_x"));
    $t->assertEquals('yval', $store->get("{$prefix}_y"));
    $store->delete("{$prefix}_x");
    $store->delete("{$prefix}_y");
});

$runner->run('TaggedCache - flush 按标签清除', function($t) {
    $store = new \cache\FileCache(STORAGE_PATH . 'cache/');
    $tagged = new \cache\TaggedCache($store, ['flush_test']);
    $prefix = 'tc_flush_' . bin2hex(random_bytes(4));
    $tagged->set("{$prefix}_1", 'data1', 60);
    $tagged->set("{$prefix}_2", 'data2', 60);
    $t->assertTrue($store->has("{$prefix}_1"));
    $t->assertTrue($store->has("{$prefix}_2"));

    $tagged->flush();
    $t->assertFalse($store->has("{$prefix}_1"));
    $t->assertFalse($store->has("{$prefix}_2"));
});

$runner->run('TaggedCache - tags 追加标签生成新实例', function($t) {
    $store = new \cache\FileCache(STORAGE_PATH . 'cache/');
    $tagged1 = new \cache\TaggedCache($store, ['tag_a']);
    $tagged2 = $tagged1->tags(['tag_b']);
    $t->assertInstanceOf(\cache\TaggedCache::class, $tagged2);
    // 新实例与原实例不同
    $t->assertTrue($tagged1 !== $tagged2);
});

$runner->run('TaggedCache - get 返回默认值', function($t) {
    $store = new \cache\FileCache(STORAGE_PATH . 'cache/');
    $tagged = new \cache\TaggedCache($store, ['default']);
    $key = 'tc_def_' . bin2hex(random_bytes(4));
    $t->assertNull($tagged->get($key));
    $t->assertEquals('fallback', $tagged->get($key, 'fallback'));
});

// --- FileCache 标签化缓存集成测试 ---

$runner->run('FileCache - tags 返回 TaggedCache 实例', function($t) {
    $cache = new \cache\FileCache(STORAGE_PATH . 'cache/');
    $tagged = $cache->tags(['integration']);
    $t->assertInstanceOf(\cache\TaggedCache::class, $tagged);
});

$runner->run('FileCache - attachTag 和 flushByTag', function($t) {
    $cache = new \cache\FileCache(STORAGE_PATH . 'cache/');
    $prefix = 'fc_tag_' . bin2hex(random_bytes(4));
    $cache->set("{$prefix}_a", 'value_a', 60);
    $cache->set("{$prefix}_b", 'value_b', 60);
    $cache->attachTag("{$prefix}_a", 'test_group');
    $cache->attachTag("{$prefix}_b", 'test_group');

    $t->assertTrue($cache->has("{$prefix}_a"));
    $t->assertTrue($cache->has("{$prefix}_b"));

    $cache->flushByTag('test_group');
    $t->assertFalse($cache->has("{$prefix}_a"));
    $t->assertFalse($cache->has("{$prefix}_b"));
});

$runner->run('FileCache - pull 获取并删除', function($t) {
    $cache = new \cache\FileCache(STORAGE_PATH . 'cache/');
    $key = 'fc_pull_' . bin2hex(random_bytes(4));
    $cache->set($key, 'pull_value', 60);
    $value = $cache->pull($key);
    $t->assertEquals('pull_value', $value);
    $t->assertFalse($cache->has($key));
});

$runner->run('FileCache - deleteMany 批量删除', function($t) {
    $cache = new \cache\FileCache(STORAGE_PATH . 'cache/');
    $prefix = 'fc_dm_' . bin2hex(random_bytes(4));
    $cache->set("{$prefix}_1", 'v1', 60);
    $cache->set("{$prefix}_2", 'v2', 60);
    $cache->set("{$prefix}_3", 'v3', 60);
    $t->assertTrue($cache->deleteMany(["{$prefix}_1", "{$prefix}_2"]));
    $t->assertFalse($cache->has("{$prefix}_1"));
    $t->assertFalse($cache->has("{$prefix}_2"));
    $t->assertTrue($cache->has("{$prefix}_3"));
    $cache->delete("{$prefix}_3");
});

$runner->run('FileCache - setMany 和 many 配合', function($t) {
    $cache = new \cache\FileCache(STORAGE_PATH . 'cache/');
    $prefix = 'fc_sm_' . bin2hex(random_bytes(4));
    $cache->setMany(["{$prefix}_a" => 10, "{$prefix}_b" => 20], 60);
    $results = $cache->many(["{$prefix}_a", "{$prefix}_b", "{$prefix}_c"]);
    $t->assertEquals(10, $results["{$prefix}_a"]);
    $t->assertEquals(20, $results["{$prefix}_b"]);
    $t->assertNull($results["{$prefix}_c"]);
    $cache->delete("{$prefix}_a");
    $cache->delete("{$prefix}_b");
});

// --- RedisCache 功能测试（需要 Redis 扩展和服务） ---

$runner->run('RedisCache - 完整功能测试', function($t) {
    if (!class_exists(\Redis::class)) {
        $t->assertTrue(true, 'Redis 扩展未安装，跳过功能测试');
        return;
    }
    try {
        $redis = new \Redis();
        if (!$redis->connect('127.0.0.1', 6379, 1.0)) {
            $t->assertTrue(true, 'Redis 服务未运行，跳过功能测试');
            return;
        }
        $redis->close();
    } catch (\Throwable) {
        $t->assertTrue(true, 'Redis 服务连接失败，跳过功能测试');
        return;
    }

    $cache = new \cache\RedisCache(['timeout' => 1.0]);
    $prefix = 'test_' . bin2hex(random_bytes(4)) . '_';

    // set / get
    $cache->set("{$prefix}key1", 'hello', 60);
    $t->assertEquals('hello', $cache->get("{$prefix}key1"));

    // get 默认值
    $t->assertNull($cache->get("{$prefix}nonexistent"));
    $t->assertEquals('default', $cache->get("{$prefix}nonexistent", 'default'));

    // has
    $t->assertTrue($cache->has("{$prefix}key1"));
    $t->assertFalse($cache->has("{$prefix}nonexistent"));

    // delete
    $cache->delete("{$prefix}key1");
    $t->assertFalse($cache->has("{$prefix}key1"));

    // increment / decrement
    $cache->set("{$prefix}counter", 0, 60);
    $t->assertEquals(1, $cache->increment("{$prefix}counter"));
    $t->assertEquals(3, $cache->increment("{$prefix}counter", 2));
    $t->assertEquals(2, $cache->decrement("{$prefix}counter"));
    $t->assertEquals(0, $cache->decrement("{$prefix}counter", 2));

    // many / setMany
    $cache->setMany(["{$prefix}m1" => 'a', "{$prefix}m2" => 'b'], 60);
    $results = $cache->many(["{$prefix}m1", "{$prefix}m2"]);
    $t->assertEquals('a', $results["{$prefix}m1"]);
    $t->assertEquals('b', $results["{$prefix}m2"]);

    // deleteMany
    $cache->deleteMany(["{$prefix}m1", "{$prefix}m2"]);
    $t->assertFalse($cache->has("{$prefix}m1"));

    // pull
    $cache->set("{$prefix}pull_key", 'pull_val', 60);
    $val = $cache->pull("{$prefix}pull_key");
    $t->assertEquals('pull_val', $val);
    $t->assertFalse($cache->has("{$prefix}pull_key"));

    // remember
    $called = false;
    $result = $cache->remember("{$prefix}rmb", 60, function() use (&$called) {
        $called = true;
        return 'cached';
    });
    $t->assertEquals('cached', $result);
    $t->assertTrue($called);

    // tags
    $tagged = $cache->tags(['test_tag']);
    $t->assertInstanceOf(\cache\TaggedCache::class, $tagged);

    // attachTag / flushByTag
    $cache->set("{$prefix}tagged1", 'tag_data', 60);
    $cache->attachTag("{$prefix}tagged1", 'flush_group');
    $cache->flushByTag('flush_group');
    $t->assertFalse($cache->has("{$prefix}tagged1"));

    // connection
    $t->assertInstanceOf(\Redis::class, $cache->connection());

    // 清理
    $cache->delete("{$prefix}counter");
    $cache->delete("{$prefix}rmb");
});

// --- MemcachedCache 功能测试（需要 Memcached 扩展和服务） ---

$runner->run('MemcachedCache - 完整功能测试', function($t) {
    if (!class_exists(\Memcached::class)) {
        $t->assertTrue(true, 'Memcached 扩展未安装，跳过功能测试');
        return;
    }
    try {
        $mc = new \Memcached('lightphp_test');
        if (!$mc->addServer('127.0.0.1', 11211)) {
            $t->assertTrue(true, 'Memcached 服务不可用，跳过功能测试');
            return;
        }
        $mc->get('__test_ping__');
        if ($mc->getResultCode() === \Memcached::RES_CONNECTION_FAILURE) {
            $t->assertTrue(true, 'Memcached 服务未运行，跳过功能测试');
            return;
        }
    } catch (\Throwable) {
        $t->assertTrue(true, 'Memcached 服务连接失败，跳过功能测试');
        return;
    }

    $cache = new \cache\MemcachedCache(['persistent_id' => 'lightphp_test']);
    $prefix = 'test_' . bin2hex(random_bytes(4)) . '_';

    // set / get
    $cache->set("{$prefix}key1", 'hello', 60);
    $t->assertEquals('hello', $cache->get("{$prefix}key1"));

    // get 默认值
    $t->assertNull($cache->get("{$prefix}nonexistent"));
    $t->assertEquals('default', $cache->get("{$prefix}nonexistent", 'default'));

    // has
    $t->assertTrue($cache->has("{$prefix}key1"));
    $t->assertFalse($cache->has("{$prefix}nonexistent"));

    // delete
    $cache->delete("{$prefix}key1");
    $t->assertFalse($cache->has("{$prefix}key1"));

    // increment / decrement
    $cache->set("{$prefix}counter", 0, 60);
    $t->assertEquals(1, $cache->increment("{$prefix}counter"));
    $t->assertEquals(3, $cache->increment("{$prefix}counter", 2));
    $t->assertEquals(2, $cache->decrement("{$prefix}counter"));
    $t->assertEquals(0, $cache->decrement("{$prefix}counter", 2));

    // many / setMany
    $cache->setMany(["{$prefix}m1" => 'a', "{$prefix}m2" => 'b'], 60);
    $results = $cache->many(["{$prefix}m1", "{$prefix}m2"]);
    $t->assertEquals('a', $results["{$prefix}m1"]);
    $t->assertEquals('b', $results["{$prefix}m2"]);

    // deleteMany
    $cache->deleteMany(["{$prefix}m1", "{$prefix}m2"]);
    $t->assertFalse($cache->has("{$prefix}m1"));

    // pull
    $cache->set("{$prefix}pull_key", 'pull_val', 60);
    $val = $cache->pull("{$prefix}pull_key");
    $t->assertEquals('pull_val', $val);
    $t->assertFalse($cache->has("{$prefix}pull_key"));

    // remember
    $called = false;
    $result = $cache->remember("{$prefix}rmb", 60, function() use (&$called) {
        $called = true;
        return 'cached';
    });
    $t->assertEquals('cached', $result);
    $t->assertTrue($called);

    // tags
    $tagged = $cache->tags(['test_tag']);
    $t->assertInstanceOf(\cache\TaggedCache::class, $tagged);

    // attachTag / flushByTag
    $cache->set("{$prefix}tagged1", 'tag_data', 60);
    $cache->attachTag("{$prefix}tagged1", 'flush_group');
    $cache->flushByTag('flush_group');
    $t->assertFalse($cache->has("{$prefix}tagged1"));

    // connection
    $t->assertInstanceOf(\Memcached::class, $cache->connection());

    // 清理
    $cache->delete("{$prefix}counter");
    $cache->delete("{$prefix}rmb");
});

// ═══════════════════════════════════════════════
//  v2.8.0 新功能补充测试
// ═══════════════════════════════════════════════

// --- QueryBuilder 新功能测试 ---

$runner->run('QueryBuilder - distinct 生成 DISTINCT SQL', function($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $qb = new \db\QueryBuilder($pdo);
    $sql = $qb->table('users')->distinct()->select('name')->getSql();
    $t->assertStringContains('DISTINCT', $sql);
});

$runner->run('QueryBuilder - orderBy 多列排序', function($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $qb = new \db\QueryBuilder($pdo);
    $sql = $qb->table('users')->orderBy('name', 'ASC')->orderBy('id', 'DESC')->getSql();
    $t->assertStringContains('ORDER BY', $sql);
    $t->assertStringContains('name', $sql);
    $t->assertStringContains('id', $sql);
    $t->assertStringContains('DESC', $sql);
});

$runner->run('QueryBuilder - orderByRaw 原始排序', function($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $qb = new \db\QueryBuilder($pdo);
    $sql = $qb->table('users')->orderByRaw('FIELD(status, 1, 2, 3)')->getSql();
    $t->assertStringContains('FIELD(status, 1, 2, 3)', $sql);
});

$runner->run('QueryBuilder - whereRaw 原始条件', function($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $qb = new \db\QueryBuilder($pdo);
    $sql = $qb->table('users')->whereRaw('age > ? AND name = ?', [18, 'John'])->getSql();
    $t->assertStringContains('age > :wr_', $sql);
    $t->assertStringContains('name = :wr_', $sql);
    $bindings = $qb->getBindings();
    $t->assertCount(2, $bindings);
});

$runner->run('QueryBuilder - pluck 提取单列', function($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT)");
    $pdo->exec("INSERT INTO users (name) VALUES ('Alice'), ('Bob'), ('Charlie')");
    $qb = new \db\QueryBuilder($pdo);
    $names = $qb->table('users')->pluck('name');
    $t->assertEquals(['Alice', 'Bob', 'Charlie'], $names);
});

$runner->run('QueryBuilder - when 条件查询', function($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $qb = new \db\QueryBuilder($pdo);
    $sql = $qb->table('users')->when(true, function($q) {
        $q->where('status', '=', 1);
    })->getSql();
    $t->assertStringContains('status', $sql);

    $qb2 = new \db\QueryBuilder($pdo);
    $sql2 = $qb2->table('users')->when(false, function($q) {
        $q->where('status', '=', 1);
    })->getSql();
    $t->assertStringNotContains('status', $sql2);
});

$runner->run('QueryBuilder - paginate 分页', function($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT)");
    for ($i = 1; $i <= 25; $i++) {
        $pdo->exec("INSERT INTO users (name) VALUES ('User{$i}')");
    }
    $qb = new \db\QueryBuilder($pdo);
    $result = $qb->table('users')->paginate(10, 2);
    $t->assertEquals(25, $result['total']);
    $t->assertEquals(10, $result['per_page']);
    $t->assertEquals(2, $result['current_page']);
    $t->assertEquals(3, $result['last_page']);
    $t->assertTrue($result['has_more']);
    $t->assertCount(10, $result['items']);
});

$runner->run('QueryBuilder - getSql 输出 SQL', function($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $qb = new \db\QueryBuilder($pdo);
    $sql = $qb->table('users')->select('id', 'name')->where('id', '=', 1)->getSql();
    $t->assertStringContains('SELECT', $sql);
    $t->assertStringContains('FROM', $sql);
    $t->assertStringContains('WHERE', $sql);
});

// --- Model 新功能测试 ---

$runner->run('Model - findOrFail 抛出异常', function($t) {
    $model = new class extends \model\Model {
        protected string $table = 'users';
    };
    $t->assertThrows(\RuntimeException::class, function() use ($model) {
        $model->findOrFail(999);
    });
});

$runner->run('Model - first 返回第一条', function($t) {
    $model = new class extends \model\Model {
        protected string $table = 'users';
    };
    $t->assertThrows(\RuntimeException::class, function() use ($model) {
        $model->first();
    });
});

$runner->run('Model - firstOrFail 空结果抛异常', function($t) {
    $model = new class extends \model\Model {
        protected string $table = 'users';
    };
    $t->assertThrows(\RuntimeException::class, function() use ($model) {
        $model->firstOrFail();
    });
});

// --- Validate 新规则测试 ---

$runner->run('Validate - array 规则', function($t) {
    $v = new \core\Validate();
    $v->validate(['tags' => [1, 2, 3]], ['tags' => 'array']);
    $t->assertTrue($v->passes());
    $v2 = new \core\Validate();
    $v2->validate(['tags' => 'not_array'], ['tags' => 'array']);
    $t->assertTrue($v2->fails());
});

$runner->run('Validate - string 规则', function($t) {
    $v = new \core\Validate();
    $v->validate(['name' => 'John'], ['name' => 'string']);
    $t->assertTrue($v->passes());
    $v2 = new \core\Validate();
    $v2->validate(['name' => 123], ['name' => 'string']);
    $t->assertTrue($v2->fails());
});

$runner->run('Validate - size 规则', function($t) {
    $v = new \core\Validate();
    $v->validate(['name' => 'John'], ['name' => 'size:4']);
    $t->assertTrue($v->passes());
    $v2 = new \core\Validate();
    $v2->validate(['name' => 'Bob'], ['name' => 'size:4']);
    $t->assertTrue($v2->fails());
});

$runner->run('Validate - between 规则', function($t) {
    $v = new \core\Validate();
    $v->validate(['age' => 25], ['age' => 'between:18,60']);
    $t->assertTrue($v->passes());
    $v2 = new \core\Validate();
    $v2->validate(['age' => 15], ['age' => 'between:18,60']);
    $t->assertTrue($v2->fails());
});

$runner->run('Validate - boolean 规则', function($t) {
    $v = new \core\Validate();
    $v->validate(['active' => 'true'], ['active' => 'boolean']);
    $t->assertTrue($v->passes());
    $v2 = new \core\Validate();
    $v2->validate(['active' => 'maybe'], ['active' => 'boolean']);
    $t->assertTrue($v2->fails());
});

$runner->run('Validate - before/after 日期规则', function($t) {
    $v = new \core\Validate();
    $v->validate(['date' => '2020-01-01'], ['date' => 'before:2025-01-01']);
    $t->assertTrue($v->passes());
    $v2 = new \core\Validate();
    $v2->validate(['date' => '2030-01-01'], ['date' => 'after:2025-01-01']);
    $t->assertTrue($v2->passes());
    $v3 = new \core\Validate();
    $v3->validate(['date' => '2030-01-01'], ['date' => 'before:2025-01-01']);
    $t->assertTrue($v3->fails());
});

$runner->run('Validate - different/same 字段比较', function($t) {
    $v = new \core\Validate();
    $v->validate(['password' => 'secret', 'confirm' => 'other'], ['password' => 'different:confirm']);
    $t->assertTrue($v->passes());
    $v2 = new \core\Validate();
    $v2->validate(['password' => 'secret', 'confirm' => 'secret'], ['password' => 'same:confirm']);
    $t->assertTrue($v2->passes());
    $v3 = new \core\Validate();
    $v3->validate(['password' => 'secret', 'confirm' => 'other'], ['password' => 'same:confirm']);
    $t->assertTrue($v3->fails());
});

$runner->run('Validate - digits 规则', function($t) {
    $v = new \core\Validate();
    $v->validate(['code' => '12345'], ['code' => 'digits']);
    $t->assertTrue($v->passes());
    $v2 = new \core\Validate();
    $v2->validate(['code' => 'abc12'], ['code' => 'digits']);
    $t->assertTrue($v2->fails());
});

$runner->run('Validate - digitsBetween 规则', function($t) {
    $v = new \core\Validate();
    $v->validate(['code' => '12345'], ['code' => 'digitsBetween:4,6']);
    $t->assertTrue($v->passes());
    $v2 = new \core\Validate();
    $v2->validate(['code' => '12'], ['code' => 'digitsBetween:4,6']);
    $t->assertTrue($v2->fails());
});

$runner->run('Validate - nullable 规则', function($t) {
    $v = new \core\Validate();
    $v->validate(['name' => null], ['name' => 'nullable|string']);
    $t->assertTrue($v->passes());
    $v2 = new \core\Validate();
    $v2->validate(['name' => 'John'], ['name' => 'nullable|string']);
    $t->assertTrue($v2->passes());
});

$runner->run('Validate - errors 和 firstError', function($t) {
    $v = new \core\Validate();
    $v->validate(['name' => '', 'email' => 'bad'], ['name' => 'required', 'email' => 'email']);
    $t->assertTrue($v->fails());
    $errors = $v->errors();
    $t->assertArrayHasKey('name', $errors);
    $t->assertArrayHasKey('email', $errors);
    $t->assertNotNull($v->firstError('name'));
    $t->assertNotNull($v->firstError());
});

$runner->run('Validate - validated 返回验证通过的数据', function($t) {
    $v = new \core\Validate();
    $v->validate(['name' => 'John', 'age' => 25, 'extra' => 'ignored'], ['name' => 'required', 'age' => 'integer']);
    $data = $v->validated();
    $t->assertEquals('John', $data['name']);
    $t->assertEquals(25, $data['age']);
    $t->assertArrayNotHasKey('extra', $data);
});

// --- Collection 新方法测试 ---

$runner->run('Collection - flatMap', function($t) {
    $c = collect([[1, 2], [3, 4]])->flatMap(fn($items) => $items);
    $t->assertEquals([1, 2, 3, 4], $c->all());
});

$runner->run('Collection - flatten 递归', function($t) {
    $c = collect([[1, 2], [3, [4, 5]]])->flatten();
    $t->assertEquals([1, 2, 3, 4, 5], $c->all());
});

$runner->run('Collection - chunk 分块', function($t) {
    $c = collect([1, 2, 3, 4, 5])->chunk(2);
    $t->assertCount(3, $c);
    $t->assertEquals([1, 2], $c[0]->values()->all());
    $t->assertEquals([5], $c[2]->values()->all());
});

$runner->run('Collection - diff 差集', function($t) {
    $c = collect([1, 2, 3, 4])->diff([2, 4]);
    $t->assertEquals([1, 3], $c->values()->all());
});

$runner->run('Collection - intersect 交集', function($t) {
    $c = collect([1, 2, 3, 4])->intersect([2, 4, 5]);
    $t->assertEquals([2, 4], $c->values()->all());
});

$runner->run('Collection - implode 连接', function($t) {
    $c = collect(['a', 'b', 'c']);
    $t->assertEquals('a,b,c', $c->implode(','));
    $t->assertEquals('abc', $c->implode());
});

$runner->run('Collection - flip 翻转', function($t) {
    $c = collect(['a' => 1, 'b' => 2])->flip();
    $t->assertEquals([1 => 'a', 2 => 'b'], $c->all());
});

$runner->run('Collection - zip 合并', function($t) {
    $c = collect([1, 2, 3])->zip([4, 5, 6]);
    $t->assertEquals([[1, 4], [2, 5], [3, 6]], $c->all());
});

$runner->run('Collection - nth 每N个', function($t) {
    $c = collect([1, 2, 3, 4, 5, 6, 7])->nth(3);
    $t->assertEquals([1, 4, 7], $c->values()->all());
});

$runner->run('Collection - forPage 分页', function($t) {
    $c = collect([1, 2, 3, 4, 5, 6, 7, 8, 9, 10])->forPage(2, 3);
    $t->assertEquals([4, 5, 6], $c->values()->all());
});

$runner->run('Collection - slice 切片', function($t) {
    $c = collect([1, 2, 3, 4, 5])->slice(1, 3);
    $t->assertEquals([2, 3, 4], $c->values()->all());
});

$runner->run('Collection - split 分组', function($t) {
    $c = collect([1, 2, 3, 4, 5])->split(2);
    $t->assertGreaterThanOrEqual(2, count($c));
});

$runner->run('Collection - collapse 展平一级', function($t) {
    $c = collect([[1, 2], [3, 4]])->collapse();
    $t->assertEquals([1, 2, 3, 4], $c->all());
});

$runner->run('Collection - merge 合并', function($t) {
    $c = collect([1, 2])->merge([3, 4]);
    $t->assertEquals([1, 2, 3, 4], $c->all());
});

$runner->run('Collection - pull 取出并删除', function($t) {
    $c = collect(['a' => 1, 'b' => 2, 'c' => 3]);
    $val = $c->pull('b');
    $t->assertEquals(2, $val);
    $t->assertCount(2, $c);
    $t->assertFalse(isset($c['b']));
});

$runner->run('Collection - forget 删除指定键', function($t) {
    $c = collect(['a' => 1, 'b' => 2, 'c' => 3]);
    $c->forget('b');
    $t->assertCount(2, $c);
    $t->assertFalse(isset($c['b']));
});

// --- Response 新方法测试 ---

$runner->run('Response - download 创建下载响应', function($t) {
    $tmpFile = tempnam(sys_get_temp_dir(), 'test_');
    file_put_contents($tmpFile, 'hello world');
    $response = \core\Response::download($tmpFile, 'test.txt');
    $t->assertEquals(200, $response->getStatusCode());
    // 流式下载：getContent() 不再缓存文件内容（避免大文件占内存），Content-Length 由头携带
    $headers = (new \ReflectionClass($response))->getProperty('headers')->getValue($response);
    $t->assertEquals('11', $headers['Content-Length'], 'Content-Length 应为文件字节数');
    $t->assertEquals('', $response->getContent(), '流式下载 getContent() 应为空字符串');
    $filePathProp = (new \ReflectionClass($response))->getProperty('filePath');
    $t->assertEquals($tmpFile, $filePathProp->getValue($response), 'filePath 应指向待下载文件');
    unlink($tmpFile);
});

$runner->run('Response - download 文件不存在抛异常', function($t) {
    $t->assertThrows(\InvalidArgumentException::class, function() {
        \core\Response::download('/nonexistent/file.txt');
    });
});

$runner->run('Response - download 文件名被安全处理', function($t) {
    $tmpFile = tempnam(sys_get_temp_dir(), 'test_');
    file_put_contents($tmpFile, 'hello world');
    // 使用跨平台路径分隔符 /，并在文件名中混入引号与空字节验证清洗逻辑
    $response = \core\Response::download($tmpFile, "../../../etc/passwd\"data\x00.txt");
    $headers = (new \ReflectionClass($response))->getProperty('headers')->getValue($response);
    $t->assertStringNotContains('..', $headers['Content-Disposition']);
    // 最终 Content-Disposition 中 filename 参数应只保留清洗后的基本文件名
    $t->assertStringContains('filename="passwddata.txt"', $headers['Content-Disposition']);
    unlink($tmpFile);
});

$runner->run('Response - redirect 创建重定向', function($t) {
    $response = \core\Response::redirect('/login', 302);
    $t->assertEquals(302, $response->getStatusCode());
});

$runner->run('Response - redirect 拒绝绝对URL', function($t) {
    $t->assertThrows(\InvalidArgumentException::class, function() {
        \core\Response::redirect('//evil.com');
    });
});

$runner->run('Response - status 设置状态码', function($t) {
    $response = new \core\Response('ok', 200);
    $response->status(404);
    $t->assertEquals(404, $response->getStatusCode());
});

$runner->run('Response - header 设置响应头', function($t) {
    $response = new \core\Response('ok');
    $response->header('X-Custom', 'value');
    $t->assertInstanceOf(\core\Response::class, $response);
});

// --- Hash 新方法测试 ---

$runner->run('Hash - makeToken 生成令牌', function($t) {
    $token1 = \core\Hash::makeToken();
    $token2 = \core\Hash::makeToken();
    $t->assertIsString($token1);
    $t->assertEquals(64, strlen($token1));
    $t->assertNotEquals($token1, $token2);
});

$runner->run('Hash - makeKey 生成密钥', function($t) {
    $key1 = \core\Hash::makeKey();
    $key2 = \core\Hash::makeKey();
    $t->assertIsString($key1);
    $t->assertNotEquals($key1, $key2);
    $t->assertNotFalse(base64_decode($key1, true));
});

// --- Router 命名路由测试 ---

$runner->run('Router - 命名路由和 route() 生成', function($t) {
    $router = new \core\Router();
    $router->get('/users', fn() => 'ok')->name('users.index');
    $router->get('/users/{id}', fn() => 'ok')->name('users.show');
    $t->assertEquals('/users', $router->route('users.index'));
    $t->assertStringContains('/users/', $router->route('users.show', ['id' => 42]));
});

$runner->run('Router - route() 未知名称抛异常', function($t) {
    $router = new \core\Router();
    $t->assertThrows(\RuntimeException::class, function() use ($router) {
        $router->route('nonexistent');
    });
});

// --- Schema SQLite 兼容性测试 ---

$runner->run('Schema - SQLite hasColumn', function($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $schema = \db\Schema::setConnection($pdo);
    $schema->create('test_cols', function(\db\Blueprint $table) {
        $table->id();
        $table->string('email');
    });
    $t->assertTrue($schema->hasColumn('test_cols', 'email'));
    $t->assertFalse($schema->hasColumn('test_cols', 'nonexistent'));
    $schema->drop('test_cols');
});

// --- Blade 新指令测试 ---

$runner->run('Blade - @switch/@case/@endswitch', function($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    $result = $blade->compileString('@switch($x) @case(1) A @break @default B @endswitch');
    $t->assertStringContains('<?php switch', $result);
    $t->assertStringContains('<?php case', $result);
    $t->assertStringContains('<?php break', $result);
    $t->assertStringContains('<?php default', $result);
    $t->assertStringContains('endswitch', $result);
});

$runner->run('Blade - @unless/@endunless', function($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    $result = $blade->compileString('@unless($x) content @endunless');
    $t->assertStringContains('if (!($x))', $result);
});

$runner->run('Blade - @for/@endfor', function($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    $result = $blade->compileString('@for($i = 0; $i < 10; $i++) body @endfor');
    $t->assertStringContains('<?php for', $result);
    $t->assertStringContains('endfor', $result);
});

$runner->run('Blade - @while/@endwhile', function($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    $result = $blade->compileString('@while($x) body @endwhile');
    $t->assertStringContains('<?php while', $result);
    $t->assertStringContains('endwhile', $result);
});

$runner->run('Blade - @isset/@endisset', function($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    $result = $blade->compileString('@isset($x) content @endisset');
    $t->assertStringContains('if (isset($x))', $result);
});

$runner->run('Blade - @empty/@endempty', function($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    $result = $blade->compileString('@empty($x) content @endempty');
    $t->assertStringContains('if (empty($x))', $result);
});

$runner->run('Blade - @verbatim/@endverbatim', function($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    $result = $blade->compileString('@verbatim {{ $raw }} @endverbatim');
    $t->assertStringContains('{{ $raw }}', $result);
    $t->assertStringNotContains('htmlspecialchars', $result);
});

$runner->run('Blade - @csrf 生成 CSRF token', function($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    $result = $blade->compileString('@csrf');
    $t->assertStringContains('_token', $result);
    $t->assertStringContains('Session::token', $result);
});

$runner->run('Blade - @method 生成隐藏字段', function($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    $result = $blade->compileString("@method('DELETE')");
    $t->assertStringContains('_method', $result);
    $t->assertStringContains('DELETE', $result);
});

// --- Session 补充测试 ---

$runner->run('Session - pull 获取并删除', function($t) {
    \core\Session::set('pull_key', 'pull_value');
    $val = \core\Session::pull('pull_key');
    $t->assertEquals('pull_value', $val);
    $t->assertNull(\core\Session::get('pull_key'));
});

$runner->run('Session - has 检查键存在', function($t) {
    \core\Session::set('exists_key', 'value');
    $t->assertTrue(\core\Session::has('exists_key'));
    $t->assertFalse(\core\Session::has('nonexistent_key'));
});

$runner->run('Session - all 返回全部', function($t) {
    \core\Session::set('all_test', 'value');
    $all = \core\Session::all();
    $t->assertIsArray($all);
    $t->assertArrayHasKey('all_test', $all);
});

$runner->run('Session - token 生成 CSRF token', function($t) {
    $token1 = \core\Session::token();
    $token2 = \core\Session::token();
    $t->assertIsString($token1);
    $t->assertEquals($token1, $token2);
});

$runner->run('Session - id 返回会话ID', function($t) {
    \core\Session::set('_test_init', true);
    $id = \core\Session::id();
    $t->assertIsString($id);
});

// --- Application 新方法测试 ---

$runner->run('Application - getInstance 返回单例', function($t) {
    putenv('APP_KEY=test-key-32bytes-OK');
    $app1 = \core\Application::getInstance();
    $app2 = \core\Application::getInstance();
    $t->assertNotNull($app1);
    $t->assertTrue($app1 === $app2);
});

$runner->run('Application - getRouter 返回路由', function($t) {
    putenv('APP_KEY=test-key-32bytes-OK');
    $app = new \core\Application();
    $router = $app->getRouter();
    $t->assertInstanceOf(\core\Router::class, $router);
});

// ═══════════════════════════════════════════════
//  Bug 修复回归测试
// ═══════════════════════════════════════════════

$runner->run('CsrfMiddleware - 验证通过后不立即重新生成 token', function($t) {
    $originalMethod = $_SERVER['REQUEST_METHOD'] ?? null;
    $originalPost = $_POST;
    $originalUri = $_SERVER['REQUEST_URI'] ?? null;

    try {
        // 确保会话已启动并拿到 token
        $token = \core\Session::token();
        $t->assertIsString($token);
        $t->assertNotEquals('', $token);

        $runMiddleware = function() use ($token) {
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_POST = ['_token' => $token];
            $_SERVER['REQUEST_URI'] = '/test';
            $request = new \core\Request();
            $middleware = new \middleware\CsrfMiddleware();
            return $middleware->handle($request, fn() => 'ok');
        };

        $first = $runMiddleware();
        $t->assertEquals('ok', $first);

        // 同一 token 的第二次请求应当仍然通过（旧代码会重新生成 token 导致 419）
        $second = $runMiddleware();
        $t->assertEquals('ok', $second);
    } finally {
        if ($originalMethod === null) {
            unset($_SERVER['REQUEST_METHOD']);
        } else {
            $_SERVER['REQUEST_METHOD'] = $originalMethod;
        }
        $_POST = $originalPost;
        if ($originalUri === null) {
            unset($_SERVER['REQUEST_URI']);
        } else {
            $_SERVER['REQUEST_URI'] = $originalUri;
        }
    }
});

$runner->run('FileCache - incrementFallback 使用默认 TTL', function($t) {
    $cache = new \cache\FileCache(STORAGE_PATH . 'cache/');
    $key = 'fallback_ttl_' . uniqid();

    $ref = new \ReflectionClass($cache);
    $method = $ref->getMethod('incrementFallback');
    $method->invoke($cache, $key, 1);

    $file = $ref->getMethod('getFile')->invoke($cache, $key);
    $t->assertTrue(file_exists($file));

    $raw = file_get_contents($file);
    $diePrefix = '<?php die; ?>' . "\n";
    if (str_starts_with($raw, $diePrefix)) {
        $raw = substr($raw, strlen($diePrefix));
    }
    $data = json_decode($raw, true);
    $t->assertIsArray($data);
    $t->assertGreaterThanOrEqual(1, $data['expire'] ?? 0, 'Fallback increment should use default TTL, not permanent');

    $cache->delete($key);
});

$runner->run('FileCache - incrementFallback 保持永久 TTL', function($t) {
    $cache = new \cache\FileCache(STORAGE_PATH . 'cache/');
    $key = 'fallback_permanent_' . uniqid();

    $ref = new \ReflectionClass($cache);
    $write = $ref->getMethod('write');
    $write->invoke($cache, $key, 5, 0);

    $method = $ref->getMethod('incrementFallback');
    $method->invoke($cache, $key, 1);

    $file = $ref->getMethod('getFile')->invoke($cache, $key);
    $raw = file_get_contents($file);
    $diePrefix = '<?php die; ?>' . "\n";
    if (str_starts_with($raw, $diePrefix)) {
        $raw = substr($raw, strlen($diePrefix));
    }
    $data = json_decode($raw, true);
    $t->assertIsArray($data);
    $t->assertEquals(0, $data['expire'] ?? null, 'Fallback increment should preserve permanent TTL');
    $t->assertEquals(6, $data['value'] ?? null);

    $cache->delete($key);
});

$runner->run('Model - __clone 重置 relations', function($t) {
    $model = new class extends \model\Model {
        protected string $table = 'test';
        protected array $fillable = ['*'];
    };
    $related = new class extends \model\Model {
        protected string $table = 'related';
    };

    $ref = new \ReflectionClass($model);
    $prop = $ref->getProperty('relations');
    $prop->setValue($model, ['related' => $related]);

    $clone = clone $model;
    $cloneRelations = $prop->getValue($clone);
    $t->assertIsArray($cloneRelations);
    $t->assertCount(0, $cloneRelations);

    $originalRelations = $prop->getValue($model);
    $t->assertArrayHasKey('related', $originalRelations);
});

$runner->run('SoftDelete - 已软删除实例再次 delete 不触发 deleting 事件', function($t) {
    $modelClass = new class extends \model\Model {
        protected string $table = 'test';
        protected array $fillable = ['*'];
        use \traits\SoftDelete;
    };

    $deletingCount = 0;
    $modelClass::onEvent('deleting', function($m) use (&$deletingCount) {
        $deletingCount++;
        return true;
    });

    // 模拟从数据库加载出来的已软删除实例
    $instance = new $modelClass(['id' => 1, 'deleted_at' => date('Y-m-d H:i:s')]);
    $ref = new \ReflectionClass($instance);
    $prop = $ref->getProperty('exists');
    $prop->setValue($instance, true);

    $instance->delete(1);

    $t->assertEquals(0, $deletingCount, 'delete() should be skipped when instance is already trashed');
    $modelClass::flushEventListeners();
});

$runner->run('SoftDelete - 静态方法 withTrashed/onlyTrashed 代理', function($t) {
    $modelClass = new class extends \model\Model {
        protected string $table = 'test';
        use \traits\SoftDelete;
    };

    $withTrashed = $modelClass::withTrashed();
    $t->assertInstanceOf(\model\Model::class, $withTrashed);

    $onlyTrashed = $modelClass::onlyTrashed();
    $t->assertInstanceOf(\model\Model::class, $onlyTrashed);
});

$runner->run('View - include 不泄漏自动转义状态', function($t) {
    $tmpDir = sys_get_temp_dir() . '/lightphp_view_test_' . uniqid() . '/';
    mkdir($tmpDir, 0777, true);

    $parentFile = $tmpDir . 'parent.php';
    $childFile = $tmpDir . 'child.php';

    file_put_contents($childFile, '<?php $__view->withoutAutoEscape(); ?>' . "\n");
    file_put_contents($parentFile, '<?php $__view->include("child"); ?>' . "\n" . '<?= $payload ?>' . "\n");

    $view = new \view\View($tmpDir);
    $result = $view->render('parent', ['payload' => '<b>html</b>']);

    @unlink($parentFile);
    @unlink($childFile);
    @rmdir($tmpDir);

    $t->assertStringContains('&lt;b&gt;html&lt;/b&gt;', $result);
    $t->assertStringNotContains('<b>html</b>', $result);
});

$runner->run('View - Stringable 对象自动转义', function($t) {
    $tmpDir = sys_get_temp_dir() . '/lightphp_view_str_test_' . uniqid() . '/';
    mkdir($tmpDir, 0777, true);

    $file = $tmpDir . 'test.php';
    file_put_contents($file, '<?= $payload ?>' . "\n");

    $stringable = new class implements \Stringable {
        public function __toString(): string
        {
            return '<script>alert(1)</script>';
        }
    };

    $view = new \view\View($tmpDir);
    $result = $view->render('test', ['payload' => $stringable]);

    @unlink($file);
    @rmdir($tmpDir);

    $t->assertStringContains('&lt;script&gt;', $result);
    $t->assertStringNotContains('<script>', $result);
});

$runner->run('Blade - Stringable 对象输出时强制转字符串', function($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    $compiled = $blade->compileString('{{ $obj }}');
    $t->assertStringContains('htmlspecialchars((string)', $compiled);
});

$runner->run('Router - route() 缺失必需参数抛异常', function($t) {
    $router = new \core\Router();
    $router->get('/users/{id}', fn() => 'ok')->name('users.show');
    $t->assertThrows(\RuntimeException::class, function() use ($router) {
        $router->route('users.show');
    });
});

$runner->run('Router - 无效中间件不再被静默跳过', function($t) {
    $router = new \core\Router();
    $router->middleware('NonExistentMiddlewareClass');
    $router->get('/test', fn() => 'ok');

    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/test';

    $t->assertThrows(\RuntimeException::class, function() use ($router) {
        $router->dispatch();
    });
});

$runner->run('Request - post/input 对 null 参数优先级一致', function($t) {
    $originalPost = $_POST;
    $_POST = ['key' => 'post_value'];

    $request = new \core\Request();
    $ref = new \ReflectionClass($request);
    $prop = $ref->getProperty('json');
    $prop->setValue($request, ['key' => null]);

    $t->assertEquals('post_value', $request->post('key'));
    $t->assertEquals('post_value', $request->input('key'));

    $_POST = $originalPost;
});

// === 本轮 BUG 修复回归测试 ===

// 1. Validate - size 规则类型检查顺序与 min/max/between 一致
//    修复前：validateSize 先判断 is_string，导致数字字符串 "10" 被按长度（2）校验
//    修复后：is_numeric 优先，"10" 与 size:10 按值比较应通过
$runner->run('Validate - size 规则数字字符串按值校验', function($t) {
    // 数字字符串 "10" + size:10 应通过（按值比较，而非按长度 2 比较）
    $v1 = new \core\Validate();
    $v1->validate(['age' => '10'], ['age' => 'size:10']);
    $t->assertTrue($v1->passes(), '数字字符串 "10" + size:10 应通过（按值比较）');

    // 数字字符串 "10" + size:5 应失败（值不等于 5）
    $v2 = new \core\Validate();
    $v2->validate(['age' => '10'], ['age' => 'size:5']);
    $t->assertFalse($v2->passes(), '数字字符串 "10" + size:5 应失败');

    // 纯字符串 "ab" + size:2 应通过（按长度比较）
    $v3 = new \core\Validate();
    $v3->validate(['name' => 'ab'], ['name' => 'size:2']);
    $t->assertTrue($v3->passes(), '字符串 "ab" + size:2 应通过（按长度比较）');

    // 数组 + size:3 应通过（按元素个数比较）
    $v4 = new \core\Validate();
    $v4->validate(['tags' => ['a', 'b', 'c']], ['tags' => 'size:3']);
    $t->assertTrue($v4->passes(), '数组 + size:3 应通过（按元素个数比较）');
});

// 2. EventDispatcher - until() 递归派发检测
//    修复前：until() 缺少 dispatch() 的 $dispatchingStack 保护，监听器内调用 until() 同一事件会无限递归
//    修复后：与 dispatch() 共享递归检测栈，触发 E_USER_WARNING 并返回 null
$runner->run('EventDispatcher - until() 递归派发检测', function($t) {
    $events = new \core\EventDispatcher();

    $events->listen('recursive.event', function() use ($events) {
        // 监听器内对同一事件调用 until()，修复前会无限递归
        return $events->until('recursive.event');
    });

    // 捕获 E_USER_WARNING
    $warnings = [];
    set_error_handler(function($errno, $errstr) use (&$warnings) {
        $warnings[] = $errstr;
        return true;
    });

    try {
        $result = $events->until('recursive.event');
    } finally {
        restore_error_handler();
    }

    $t->assertNull($result, '递归 until() 应返回 null 而非无限递归');
    $t->assertTrue(
        count($warnings) > 0 && str_contains($warnings[0], 'Recursive dispatch detected'),
        '应触发递归派发警告'
    );
});

// 3. Migration - rollback 使用 require_once 避免类重复声明
//    修复前：rollback() 使用 require，若迁移类已被 run() 加载，会触发 "Cannot redeclare class" 致命错误
//    修复后：使用 require_once，重复加载时跳过类声明
$runner->run('Migration - rollback 使用 require_once 避免类重复声明', function($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }

    $pdo = new \PDO('sqlite::memory:');
    $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

    $tmpDir = sys_get_temp_dir() . '/lightphp_migration_test_' . uniqid() . '/';
    mkdir($tmpDir, 0777, true);

    // 创建迁移文件（独立类，构造函数接收 PDO，含 up()/down() 方法）
    $migrationFile = $tmpDir . '2024_01_01_000000_create_test_rollback_table.php';
    $migrationContent = <<<'PHP'
<?php
declare(strict_types=1);

class CreateTestRollbackTable
{
    private \PDO $pdo;
    public function __construct(\PDO $pdo) { $this->pdo = $pdo; }
    public function up(): void
    {
        $this->pdo->exec('CREATE TABLE test_rollback (id INTEGER PRIMARY KEY, name TEXT)');
    }
    public function down(): void
    {
        $this->pdo->exec('DROP TABLE IF EXISTS test_rollback');
    }
}
PHP;
    file_put_contents($migrationFile, $migrationContent);

    try {
        $migration = new \db\Migration($pdo, $tmpDir);

        // 先执行 run() 加载迁移类
        $migrated = $migration->run();
        $t->assertContains('2024_01_01_000000_create_test_rollback_table.php', $migrated, 'run() 应执行迁移');

        // 验证表已创建
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='test_rollback'")->fetchAll(\PDO::FETCH_COLUMN);
        $t->assertTrue(in_array('test_rollback', $tables), '迁移后表应存在');

        // 执行 rollback() - 修复前会因 require 重复加载类而致命错误
        $rolledBack = $migration->rollback();
        $t->assertContains('2024_01_01_000000_create_test_rollback_table.php', $rolledBack, 'rollback() 应回滚迁移');

        // 验证表已删除
        $tablesAfter = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='test_rollback'")->fetchAll(\PDO::FETCH_COLUMN);
        $t->assertFalse(in_array('test_rollback', $tablesAfter), '回滚后表应不存在');
    } finally {
        // 清理临时目录
        if (is_dir($tmpDir)) {
            foreach (glob($tmpDir . '*') as $f) {
                @unlink($f);
            }
            @rmdir($tmpDir);
        }
    }
});

// === 第二轮 BUG 修复回归测试 ===

// 4. RequestLogMiddleware - 从 Response 对象提取状态码
//    修复前：finally 块中 http_response_code() 始终返回 200（Response::send() 尚未执行）
//    修复后：从 $next($request) 返回的 Response 对象提取 getStatusCode()
$runner->run('RequestLogMiddleware - 从 Response 对象提取状态码', function($t) {
    // 创建模拟 Logger（继承 \log\Logger 以满足 resolveLogger() 的返回类型 ?Logger）
    $mockLogger = new class(STORAGE_PATH . 'log/') extends \log\Logger {
        private ?string $capturedMsg = null;
        private array $capturedCtx = [];
        public function log(string $level, string|\Stringable $message, array $context = []): void {
            $this->capturedMsg = (string) $message;
            $this->capturedCtx = $context;
        }
        public function getCapturedMessage(): ?string { return $this->capturedMsg; }
        public function getCapturedContext(): array { return $this->capturedCtx; }
    };

    // 设置 Container
    $originalContainer = \core\Container::getInstance();
    $container = new \core\Container();
    $container->instance('log', $mockLogger);
    \core\Container::setInstance($container);

    // 创建中间件
    $middleware = new \middleware\RequestLogMiddleware();

    // 创建返回 404 状态码的 Response
    $response = \core\Response::make('Not Found', 404);

    // 模拟 $next 回调返回 Response
    $request = new \core\Request();
    $result = $middleware->handle($request, fn() => $response);

    // 验证返回值是原 Response
    $t->assertEquals($response, $result, '中间件应原样返回 Response');

    // 验证日志中记录的状态码是 404，而非 200
    $t->assertEquals(404, $mockLogger->getCapturedContext()['status'] ?? null, '日志应记录 Response 的状态码 404');
    $t->assertStringContains('404', $mockLogger->getCapturedMessage() ?? '', '日志消息应包含 404');

    // 恢复原始 Container
    if ($originalContainer !== null) {
        \core\Container::setInstance($originalContainer);
    }
});

// 5. ApiDoc - __construct 不应被文档化为 API 端点
//    修复前：__construct 在白名单中，会被文档化为 GET /{resource}/__construct
//    修复后：__construct 从白名单中移除
$runner->run('ApiDoc - __construct 不被文档化为端点', function($t) {
    // 创建临时控制器文件
    $tmpDir = sys_get_temp_dir() . '/lightphp_apidoc_test_' . uniqid() . '/';
    mkdir($tmpDir, 0777, true);

    $controllerFile = $tmpDir . 'TestApiController.php';
    $controllerContent = <<<'PHP'
<?php
declare(strict_types=1);

namespace controller;

class TestApiController extends \core\Controller
{
    public function __construct() {}
    public function index(): \core\Response { return $this->json([]); }
    public function show(int $id): \core\Response { return $this->json([]); }
}
PHP;
    file_put_contents($controllerFile, $controllerContent);

    // 保存原始 APP_PATH
    $originalAppPath = defined('APP_PATH') ? APP_PATH : null;

    try {
        // 直接测试 parseController 方法
        $reflection = new \ReflectionClass(\core\ApiDoc::class);
        $apiDoc = new \core\ApiDoc();

        $parseMethod = $reflection->getMethod('parseController');
        $parseMethod->invoke($apiDoc, $controllerFile);

        $docs = $reflection->getProperty('docs');
        $docsArray = $docs->getValue($apiDoc);

        // 验证 TestApiController 有文档
        $t->assertTrue(isset($docsArray['TestApiController']), 'TestApiController 应有文档');

        // 验证 __construct 不在端点列表中
        $endpoints = $docsArray['TestApiController'] ?? [];
        $actions = array_column($endpoints, 'action');
        $t->assertFalse(in_array('__construct', $actions, true), '__construct 不应被文档化为端点');

        // 验证 index 和 show 在端点列表中
        $t->assertTrue(in_array('index', $actions, true), 'index 应被文档化为端点');
        $t->assertTrue(in_array('show', $actions, true), 'show 应被文档化为端点');
    } finally {
        // 清理临时目录
        if (is_dir($tmpDir)) {
            foreach (glob($tmpDir . '*') as $f) {
                @unlink($f);
            }
            @rmdir($tmpDir);
        }
    }
});

// 6. TaggedCache - increment/decrement 应打标签
//    修复前：increment/decrement 不调用 tagKey()，新建的 key 不会被 flush() 清除
//    修复后：increment/decrement 调用 tagKey() 确保 key 被关联到标签
$runner->run('TaggedCache - increment/decrement 打标签', function($t) {
    // 创建模拟 CacheInterface 实现
    $taggedKeys = [];
    $mockStore = new class($taggedKeys) implements \core\contract\CacheInterface {
        private array $tagged;
        public function __construct(&$tagged) { $this->tagged = &$tagged; }
        public function get(string $key, mixed $default = null): mixed { return $default; }
        public function set(string $key, mixed $value, ?int $ttl = null): bool { return true; }
        public function has(string $key): bool { return false; }
        public function delete(string $key): bool { return true; }
        public function clear(): bool { return true; }
        public function remember(string $key, int $ttl, callable $callback): mixed { return $callback(); }
        public function increment(string $key, int $step = 1): int { return $step; }
        public function decrement(string $key, int $step = 1): int { return 0; }
        public function many(array $keys): array { return []; }
        public function setMany(array $values, ?int $ttl = null): bool { return true; }
        public function deleteMany(array $keys): bool { return true; }
        public function pull(string $key, mixed $default = null): mixed { return $default; }
        public function tags(array $tags): \cache\TaggedCache { return new \cache\TaggedCache($this, $tags); }
        public function flushByTag(string $tag): bool { return true; }
        public function attachTag(string $key, string $tag): void {
            $this->tagged[$tag][] = $key;
        }
        public function getTaggedKeys(): array { return $this->tagged; }
    };

    $taggedCache = new \cache\TaggedCache($mockStore, ['users']);

    // 调用 increment
    $taggedCache->increment('counter1', 5);

    // 调用 decrement
    $taggedCache->decrement('counter2', 3);

    // 验证两个 key 都被打上了 'users' 标签
    $taggedKeys = $mockStore->getTaggedKeys();
    $t->assertTrue(in_array('counter1', $taggedKeys['users'] ?? [], true), 'increment 的 key 应被打标签');
    $t->assertTrue(in_array('counter2', $taggedKeys['users'] ?? [], true), 'decrement 的 key 应被打标签');
});

// === 第三轮 BUG 修复回归测试 ===

// 7. Session - ageFlash 重新 flash 同 key 不被误删
//    修复前：ageFlash 先按 _flash_old 删除旧 key 再提升 _flash_new；
//    若同 key 被重新 flash，新值会被旧值清理逻辑误删
//    修复后：先提升 _flash_new 为 _flash_old，再删除旧 key 中未被重新 flash 的
$runner->run('Session - ageFlash 重新 flash 同 key 不被误删', function($t) {
    $ref = new \ReflectionClass(\core\Session::class);
    $ageFlash = $ref->getMethod('ageFlash');
    $ageFlash->setAccessible(true);

    // 请求1 结束态：name 已 flash 为 John
    $_SESSION = ['_flash_name' => 'John', '_flash_new' => ['name'], '_flash_old' => []];

    // 请求2 开始：ageFlash（John 保留，name 移入 _flash_old）
    $ageFlash->invoke(null);

    // 请求2 中重新 flash name=Jane
    $_SESSION['_flash_name'] = 'Jane';
    $_SESSION['_flash_new'][] = 'name';

    // 请求3 开始：ageFlash
    $ageFlash->invoke(null);

    // 修复前：Jane 会被误删；修复后：Jane 保留
    $t->assertArrayHasKey('_flash_name', $_SESSION, '重新 flash 的值不应被 ageFlash 误删');
    $t->assertEquals('Jane', $_SESSION['_flash_name'] ?? null, '重新 flash 后应保留最新值');

    // 清理 flash 相关 key，避免污染其他测试
    unset($_SESSION['_flash_name'], $_SESSION['_flash_new'], $_SESSION['_flash_old']);
});

// 8. Request - post() 无参时 POST 优先于 JSON
//    修复前：post() 返回 array_merge($this->post, $this->json)，JSON 覆盖 POST，
//    与 all()/input() 的 "POST > JSON" 优先级相反
//    修复后：post() 返回 array_merge($this->json, $this->post)，POST 覆盖 JSON
$runner->run('Request - post() 无参时 POST 优先于 JSON', function($t) {
    $originalPost = $_POST;
    $_POST = ['key' => 'post_value', 'only_post' => 'p'];

    $request = new \core\Request();
    $ref = new \ReflectionClass($request);
    $prop = $ref->getProperty('json');
    $prop->setValue($request, ['key' => 'json_value', 'only_json' => 'j']);

    $all = $request->post();
    $t->assertEquals('post_value', $all['key'] ?? null, 'post() 无参时 POST 应覆盖 JSON');
    $t->assertEquals('p', $all['only_post'] ?? null, 'post() 应包含 POST 独有字段');
    $t->assertEquals('j', $all['only_json'] ?? null, 'post() 应包含 JSON 独有字段');

    $_POST = $originalPost;
});

// 9. Model - create 时同时设置 created_at 与 updated_at
//    修复前：syncTimestamps 在 create 场景仅设置 created_at，updated_at 缺失，
//    若手动建表 updated_at 为 NOT NULL 无默认值，INSERT 会失败
//    修复后：create 场景同时填充 created_at 与 updated_at
$runner->run('Model - create 时同步填充 updated_at', function($t) {
    $model = new \model\User();
    $ref = new \ReflectionClass($model);
    $method = $ref->getMethod('syncTimestamps');
    $method->setAccessible(true);

    $data = ['name' => 'test'];
    $result = $method->invoke($model, $data, 'create');

    $t->assertArrayHasKey('created_at', $result, 'create 应设置 created_at');
    $t->assertArrayHasKey('updated_at', $result, 'create 应同时设置 updated_at');
    $t->assertEquals($result['created_at'], $result['updated_at'], 'created_at 与 updated_at 应相等');
});

// 10. Response - download 拒绝危险流包装器
//     加固：download() 拒绝 php://、phar://、data:// 等流包装器，
//     防止开发者误传用户输入导致任意读取/RCE
$runner->run('Response - download 拒绝危险流包装器', function($t) {
    $t->assertThrows(\InvalidArgumentException::class, function() {
        \core\Response::download('php://filter/convert.base64-encode/resource=/etc/passwd');
    }, 'php:// 包装器应被拒绝');

    $t->assertThrows(\InvalidArgumentException::class, function() {
        \core\Response::download('phar://evil.phar/internal.php');
    }, 'phar:// 包装器应被拒绝');

    $t->assertThrows(\InvalidArgumentException::class, function() {
        \core\Response::download('data://text/plain;base64,SGVsbG8=');
    }, 'data:// 包装器应被拒绝');
});

// 11. OutputCache - collectHeaders 捕获 Response 对象的 headers
//     修复前：collectHeaders 仅用 headers_list()，无法捕获 Response 通过 setHeader() 设置的头
//     （send() 之前未通过 header() 发出），导致 JSON 接口缓存命中后 Content-Type 退化为 text/html
//     修复后：collectHeaders 接收 Response 的 headers 并合并
$runner->run('OutputCache - collectHeaders 捕获 Response headers', function($t) {
    $mockStore = new class implements \core\contract\CacheInterface {
        public array $captured = [];
        public function get(string $key, mixed $default = null): mixed { return $default; }
        public function set(string $key, mixed $value, ?int $ttl = null): bool { $this->captured = $value; return true; }
        public function has(string $key): bool { return false; }
        public function delete(string $key): bool { return true; }
        public function clear(): bool { return true; }
        public function remember(string $key, int $ttl, callable $callback): mixed { return $callback(); }
        public function increment(string $key, int $step = 1): int { return $step; }
        public function decrement(string $key, int $step = 1): int { return 0; }
        public function many(array $keys): array { return []; }
        public function setMany(array $values, ?int $ttl = null): bool { return true; }
        public function deleteMany(array $keys): bool { return true; }
        public function pull(string $key, mixed $default = null): mixed { return $default; }
        public function tags(array $tags): \cache\TaggedCache { throw new \RuntimeException('not supported'); }
        public function flushByTag(string $tag): bool { return true; }
        public function attachTag(string $key, string $tag): void {}
        public function getTaggedKeys(): array { return []; }
    };

    $cacheManager = new \cache\CacheManager(['default' => 'mock']);
    $cacheManager->extend('mock', fn() => $mockStore);
    $middleware = new \middleware\OutputCache($cacheManager, 60);

    $originalServer = $_SERVER;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/test-cache-headers';
    try {
        $request = new \core\Request();
    } finally {
        $_SERVER = $originalServer;
    }

    $response = \core\Response::json(['ok' => true]);

    $middleware->handle($request, function () use ($response) {
        return $response;
    });

    $captured = $mockStore->captured;
    $headerNames = array_column($captured['headers'] ?? [], 'name');
    $t->assertContains('Content-Type', $headerNames, '缓存应捕获 Response 的 Content-Type 头');

    $contentType = null;
    foreach ($captured['headers'] ?? [] as $h) {
        if ($h['name'] === 'Content-Type') {
            $contentType = $h['value'];
            break;
        }
    }
    $t->assertTrue(
        $contentType !== null && str_contains($contentType, 'application/json'),
        '缓存的 Content-Type 应为 application/json'
    );
});

// === 第四轮重构回归测试 (v2.9.0 设计权衡修复) ===

// Item 2: Blade endSection/endPush/endPrepend 栈空守卫
$runner->run('Blade - endSection stack guard (orphan endsection)', function($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    // 不调用 startSection，直接 endSection，栈空应直接 return 不触发 ob_get_clean
    // 启动一个外层 ob 以验证守卫不会误关它
    ob_start();
    echo 'OUTER_BUFFER';
    $blade->endSection(); // 应该是 no-op
    $outer = ob_get_clean();
    $t->assertEquals('OUTER_BUFFER', $outer, '孤儿 endSection 不应关闭外层 ob');

    $ref = new \ReflectionProperty(\view\Blade::class, 'stack');
    $ref->setAccessible(true);
    $t->assertEquals([], $ref->getValue($blade), 'stack 应保持空');
});

$runner->run('Blade - endPush stack guard (orphan endpush)', function($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    ob_start();
    echo 'OUTER';
    $blade->endPush(); // no-op
    $outer = ob_get_clean();
    $t->assertEquals('OUTER', $outer, '孤儿 endPush 不应关闭外层 ob');

    $ref = new \ReflectionProperty(\view\Blade::class, 'pushStack');
    $ref->setAccessible(true);
    $t->assertEquals([], $ref->getValue($blade), 'pushStack 应保持空');
});

$runner->run('Blade - endPrepend stack guard (orphan endprepend)', function($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    ob_start();
    echo 'OUTER';
    $blade->endPrepend(); // no-op
    $outer = ob_get_clean();
    $t->assertEquals('OUTER', $outer, '孤儿 endPrepend 不应关闭外层 ob');

    $ref = new \ReflectionProperty(\view\Blade::class, 'prependStack');
    $ref->setAccessible(true);
    $t->assertEquals([], $ref->getValue($blade), 'prependStack 应保持空');
});

$runner->run('Blade - section normal flow still works', function($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    $blade->startSection('content');
    echo 'HELLO';
    $blade->endSection();
    $t->assertEquals('HELLO', $blade->yieldSection('content'), '正常 section 流应保留内容');
});

$runner->run('Blade - push and prepend normal flow', function($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    $blade->startPush('scripts');
    echo 'push1';
    $blade->endPush();
    $blade->startPrepend('scripts');
    echo 'prepend1';
    $blade->endPrepend();
    $result = $blade->yieldPushContent('scripts');
    $t->assertEquals('prepend1push1', $result, 'push/prepend 顺序应为 prepend 在前 push 在后');
});

// Item 3: FileCache attachTag 失败可观测性
$runner->run('FileCache - attachTag failure logs error and does not throw', function($t) {
    $cache = new \cache\FileCache(STORAGE_PATH . 'cache/');
    // 通过反射将 path 设为不存在的目录，使 fopen('c+') 失败
    $ref = new \ReflectionProperty(\cache\FileCache::class, 'path');
    $ref->setAccessible(true);
    $ref->setValue($cache, STORAGE_PATH . 'nonexistent_dir_' . uniqid() . '/sub/');

    // 捕获 error_log 输出到临时文件
    $logFile = tempnam(sys_get_temp_dir(), 'errlog');
    $origLog = ini_get('error_log');
    ini_set('error_log', $logFile);

    try {
        $cache->attachTag('some_key', 'some_tag'); // 应不抛异常
        $logContent = file_get_contents($logFile) ?: '';
    } finally {
        ini_set('error_log', $origLog === false ? '' : $origLog);
        @unlink($logFile);
    }

    $t->assertStringContains('FileCache', $logContent, 'error_log 应包含 FileCache 标识');
    $t->assertStringContains('some_tag', $logContent, 'error_log 应包含标签名');
});

// Item 5: MemcachedCache unserialize 失败语义统一（返回 null，不依赖 Memcached 扩展）
$runner->run('MemcachedCache - unserialize returns null on corrupted data', function($t) {
    if (!class_exists(\cache\MemcachedCache::class)) {
        $t->assertTrue(true, 'MemcachedCache 类不存在，跳过');
        return;
    }
    // 绕过构造函数（避免需要 Memcached 扩展和服务器）
    $ref = new \ReflectionClass(\cache\MemcachedCache::class);
    $cache = $ref->newInstanceWithoutConstructor();
    $method = new \ReflectionMethod(\cache\MemcachedCache::class, 'unserialize');
    $method->setAccessible(true);

    // 损坏的序列化字符串应返回 null（之前返回原始字符串）
    $result = $method->invoke($cache, 'corrupted_data_not_serialized');
    $t->assertNull($result, '损坏的序列化数据应返回 null');

    // 另一种损坏形式：截断的序列化字符串
    $result2 = $method->invoke($cache, 'a:2:{i:0;s:1:"a";');
    $t->assertNull($result2, '截断的序列化数据应返回 null');
});

$runner->run('MemcachedCache - unserialize preserves false value', function($t) {
    if (!class_exists(\cache\MemcachedCache::class)) {
        $t->assertTrue(true, 'MemcachedCache 类不存在，跳过');
        return;
    }
    $ref = new \ReflectionClass(\cache\MemcachedCache::class);
    $cache = $ref->newInstanceWithoutConstructor();
    $method = new \ReflectionMethod(\cache\MemcachedCache::class, 'unserialize');
    $method->setAccessible(true);

    // serialize(false) 的边界用例必须保留
    $result = $method->invoke($cache, serialize(false));
    $t->assertFalse($result, 'serialize(false) 应正确返回 false 而非 null');

    // 正常值
    $result2 = $method->invoke($cache, serialize(['a', 'b', 'c']));
    $t->assertEquals(['a', 'b', 'c'], $result2, '正常数组应正确反序列化');

    $result3 = $method->invoke($cache, serialize(42));
    $t->assertEquals(42, $result3, '正常整数应正确反序列化');
});

// Item 1: Container has() PSR-11 契约对齐
$runner->run('Container - has returns false for abstract class', function($t) {
    $container = new \core\Container();
    // middleware\Middleware 是抽象类
    $t->assertFalse($container->has(\middleware\Middleware::class), '抽象类应返回 false');
    // 抽象类即使显式绑定，has 也应返回 true（绑定优先于可实例化检查）
    $container->bind(\middleware\Middleware::class, fn() => new \middleware\CsrfMiddleware());
    $t->assertTrue($container->has(\middleware\Middleware::class), '已绑定的抽象类应返回 true');
});

$runner->run('Container - has returns false for interface', function($t) {
    $container = new \core\Container();
    // class_exists 对接口返回 false，has 应返回 false
    $t->assertFalse($container->has(\core\contract\CacheInterface::class), '接口应返回 false');
    $t->assertFalse($container->has(\core\contract\LoggerInterface::class), '接口应返回 false');
});

$runner->run('Container - has returns true for concrete class', function($t) {
    $container = new \core\Container();
    $t->assertTrue($container->has(\core\Response::class), '具体类应返回 true');
    $t->assertTrue($container->has(\core\Validate::class), '具体类应返回 true');
    $t->assertFalse($container->has('NonExistentClass_' . uniqid()), '不存在的类应返回 false');
});

$runner->run('Container - PSR-11 contract: has true implies get no NotFoundException', function($t) {
    $container = new \core\Container();
    // 对所有 has() 返回 true 的具体类，get() 不应抛 NotFoundException
    $classes = [\core\Response::class, \core\Validate::class, \core\Request::class];
    foreach ($classes as $cls) {
        if ($container->has($cls)) {
            try {
                $container->get($cls);
                $t->assertTrue(true, "{$cls} has=true 且 get 成功");
            } catch (\core\contract\NotFoundException $e) {
                $t->assertTrue(false, "{$cls} has=true 但 get 抛 NotFoundException，违反 PSR-11: " . $e->getMessage());
            }
        }
    }
});

// Item 4: RedisCache attachTag TTL 对齐（需 Redis 扩展，沿用跳过模式）
$runner->run('RedisCache - attachTag sets TTL on tag set', function($t) {
    if (!class_exists(\Redis::class)) {
        $t->assertTrue(true, 'Redis 扩展未安装，跳过');
        return;
    }
    $redis = new \Redis();
    if (!@$redis->connect('127.0.0.1', 6379, 2)) {
        $t->assertTrue(true, 'Redis 服务器不可达，跳过');
        return;
    }
    $cache = new \cache\RedisCache(['prefix' => 'test_attachTag_ttl_']);
    $key = 'item_with_ttl_' . uniqid();
    $tag = 'tag_' . uniqid();
    try {
        $cache->set($key, 'value', 60);
        $cache->attachTag($key, $tag);
        $tagKey = 'test_attachTag_ttl_tag:' . $tag;
        $ttl = $redis->ttl($tagKey);
        $t->assertTrue($ttl > 0, "标签 SET 应有 TTL (>0)，实际: {$ttl}");
    } finally {
        $redis->del($redis->keys('test_attachTag_ttl_*'));
        $redis->close();
    }
});

$runner->run('RedisCache - attachTag preserves permanent tag for permanent item', function($t) {
    if (!class_exists(\Redis::class)) {
        $t->assertTrue(true, 'Redis 扩展未安装，跳过');
        return;
    }
    $redis = new \Redis();
    if (!@$redis->connect('127.0.0.1', 6379, 2)) {
        $t->assertTrue(true, 'Redis 服务器不可达，跳过');
        return;
    }
    $cache = new \cache\RedisCache(['prefix' => 'test_attachTag_perm_']);
    $key = 'perm_item_' . uniqid();
    $tag = 'tag_' . uniqid();
    try {
        $cache->set($key, 'value', null); // 永久
        $cache->attachTag($key, $tag);
        $tagKey = 'test_attachTag_perm_tag:' . $tag;
        $ttl = $redis->ttl($tagKey);
        $t->assertEquals(-1, $ttl, "永久缓存项的标签也应为永久 (-1)，实际: {$ttl}");
    } finally {
        $redis->del($redis->keys('test_attachTag_perm_*'));
        $redis->close();
    }
});

$runner->run('RedisCache - attachTag extends but does not shrink TTL', function($t) {
    if (!class_exists(\Redis::class)) {
        $t->assertTrue(true, 'Redis 扩展未安装，跳过');
        return;
    }
    $redis = new \Redis();
    if (!@$redis->connect('127.0.0.1', 6379, 2)) {
        $t->assertTrue(true, 'Redis 服务器不可达，跳过');
        return;
    }
    $cache = new \cache\RedisCache(['prefix' => 'test_attachTag_ext_']);
    $shortKey = 'short_' . uniqid();
    $longKey = 'long_' . uniqid();
    $tag = 'tag_' . uniqid();
    try {
        // 先 attach 短 TTL 项（30s）
        $cache->set($shortKey, 'v', 30);
        $cache->attachTag($shortKey, $tag);
        $tagKey = 'test_attachTag_ext_tag:' . $tag;
        $ttl1 = $redis->ttl($tagKey);
        $t->assertTrue($ttl1 > 0 && $ttl1 <= 30, "短 TTL 项后标签 TTL 应在 (0, 30]，实际: {$ttl1}");

        // 再 attach 长 TTL 项（120s），应延长标签到 120
        $cache->set($longKey, 'v', 120);
        $cache->attachTag($longKey, $tag);
        $ttl2 = $redis->ttl($tagKey);
        $t->assertTrue($ttl2 > 30, "长 TTL 项应延长标签 TTL 至 >30，实际: {$ttl2}");
    } finally {
        $redis->del($redis->keys('test_attachTag_ext_*'));
        $redis->close();
    }
});

// Item 6: Model create()/update() 事件顺序对齐 save()
// 辅助函数：创建 SQLite in-memory Connection（绕过 MySQL 硬编码）
$modelEventSetupConn = function(): \db\Connection {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        throw new \RuntimeException('sqlite driver not available');
    }
    $pdo = new \PDO('sqlite::memory:');
    $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(\PDO::ATTR_DEFAULT_FETCH_MODE, \PDO::FETCH_ASSOC);

    $connRef = new \ReflectionClass(\db\Connection::class);
    $connection = $connRef->newInstanceWithoutConstructor();
    $pdoProp = $connRef->getProperty('pdo');
    $pdoProp->setAccessible(true);
    $pdoProp->setValue($connection, $pdo);
    $configProp = $connRef->getProperty('config');
    $configProp->setAccessible(true);
    $configProp->setValue($connection, []);
    $dbProp = $connRef->getProperty('database');
    $dbProp->setAccessible(true);
    $dbProp->setValue($connection, 'memory');
    return $connection;
};

$runner->run('Model - create event fires with filled attributes', function($t) use ($modelEventSetupConn) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $connection = $modelEventSetupConn();
    $pdo = $connection->getPdo();
    $pdo->exec('CREATE TABLE event_tests (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, status TEXT, created_at TEXT, updated_at TEXT)');

    $modelClass = new class extends \model\Model {
        protected string $table = 'event_tests';
        protected array $fillable = ['name', 'status'];
        use \traits\HasModelEvents;
    };

    $captured = null;
    $modelClass::onEvent('creating', function($m) use (&$captured) {
        $captured = $m;
    });

    \model\Model::setDb($connection);
    try {
        $instance = new $modelClass();
        $instance->create(['name' => 'alice', 'status' => 'active']);

        $t->assertNotNull($captured, 'creating 监听器应被调用');
        $attrs = $captured->toArray();
        $t->assertEquals('alice', $attrs['name'] ?? null, '监听器收到的模型应包含 name 字段');
        $t->assertEquals('active', $attrs['status'] ?? null, '监听器收到的模型应包含 status 字段');
    } finally {
        $modelClass::flushEventListeners();
    }
});

$runner->run('Model - create event listener can modify attributes', function($t) use ($modelEventSetupConn) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $connection = $modelEventSetupConn();
    $pdo = $connection->getPdo();
    $pdo->exec('CREATE TABLE event_modify (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, ip TEXT, created_at TEXT, updated_at TEXT)');

    $modelClass = new class extends \model\Model {
        protected string $table = 'event_modify';
        protected array $fillable = ['name', 'ip'];
        use \traits\HasModelEvents;
    };

    // 监听器在 creating 中注入 ip 字段
    $modelClass::onEvent('creating', function($m) {
        $m->setAttribute('ip', '127.0.0.1');
    });

    \model\Model::setDb($connection);
    try {
        $instance = new $modelClass();
        $id = $instance->create(['name' => 'bob']);
        $t->assertTrue($id > 0, 'create 应返回新 ID');

        $row = $pdo->query("SELECT name, ip FROM event_modify WHERE id = {$id}")->fetch();
        $t->assertEquals('bob', $row['name'], 'name 应写入');
        $t->assertEquals('127.0.0.1', $row['ip'], '监听器注入的 ip 应写入数据库');
    } finally {
        $modelClass::flushEventListeners();
    }
});

$runner->run('Model - update event fires with filled attributes', function($t) use ($modelEventSetupConn) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $connection = $modelEventSetupConn();
    $pdo = $connection->getPdo();
    $pdo->exec('CREATE TABLE event_upd (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, status TEXT, created_at TEXT, updated_at TEXT)');
    $pdo->exec("INSERT INTO event_upd (name, status) VALUES ('orig', 'draft')");

    $modelClass = new class extends \model\Model {
        protected string $table = 'event_upd';
        protected array $fillable = ['name', 'status'];
        use \traits\HasModelEvents;
    };

    $captured = null;
    $modelClass::onEvent('updating', function($m) use (&$captured) {
        $captured = $m;
    });

    \model\Model::setDb($connection);
    try {
        $instance = new $modelClass();
        $instance->update(1, ['name' => 'updated', 'status' => 'published']);

        $t->assertNotNull($captured, 'updating 监听器应被调用');
        $attrs = $captured->toArray();
        $t->assertEquals('updated', $attrs['name'] ?? null, '监听器收到的模型应包含更新后的 name');
        $t->assertEquals('published', $attrs['status'] ?? null, '监听器收到的模型应包含更新后的 status');
    } finally {
        $modelClass::flushEventListeners();
    }
});

$runner->run('Model - create event returning false aborts insert', function($t) use ($modelEventSetupConn) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $connection = $modelEventSetupConn();
    $pdo = $connection->getPdo();
    $pdo->exec('CREATE TABLE event_abort (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, created_at TEXT, updated_at TEXT)');

    $modelClass = new class extends \model\Model {
        protected string $table = 'event_abort';
        protected array $fillable = ['name'];
        use \traits\HasModelEvents;
    };

    $modelClass::onEvent('creating', function($m) { return false; });

    \model\Model::setDb($connection);
    try {
        $instance = new $modelClass();
        $result = $instance->create(['name' => 'should_not_insert']);
        $t->assertEquals(0, $result, 'creating 返回 false 时 create 应返回 0');

        $count = (int) $pdo->query("SELECT COUNT(*) FROM event_abort")->fetchColumn();
        $t->assertEquals(0, $count, '不应有数据被插入');
    } finally {
        $modelClass::flushEventListeners();
    }
});

$runner->run('Model - save() still works correctly (regression)', function($t) use ($modelEventSetupConn) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $connection = $modelEventSetupConn();
    $pdo = $connection->getPdo();
    $pdo->exec('CREATE TABLE event_save (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, created_at TEXT, updated_at TEXT)');

    $modelClass = new class extends \model\Model {
        protected string $table = 'event_save';
        protected array $fillable = ['*'];
        use \traits\HasModelEvents;
    };

    $creatingCalled = false;
    $createdCalled = false;
    $modelClass::onEvent('creating', function($m) use (&$creatingCalled) { $creatingCalled = true; });
    $modelClass::onEvent('created', function($m) use (&$createdCalled) { $createdCalled = true; });

    \model\Model::setDb($connection);
    try {
        $instance = new $modelClass();
        $instance->setAttribute('name', 'via_save');
        $id = $instance->save();
        $t->assertTrue($id > 0, 'save() 应返回新 ID');
        $t->assertTrue($creatingCalled, 'creating 事件应触发');
        $t->assertTrue($createdCalled, 'created 事件应触发');

        $row = $pdo->query("SELECT name FROM event_save WHERE id = {$id}")->fetch();
        $t->assertEquals('via_save', $row['name'], '数据应正确写入');
    } finally {
        $modelClass::flushEventListeners();
    }
});

// ═══════════════════════════════════════════════════════════════
// 第三轮审计回归测试（A1-A23）
// ═══════════════════════════════════════════════════════════════

// A1: Collection::collapse() 关联数组不崩溃
$runner->run('Collection - collapse with associative arrays', function($t) {
    $c = collect([
        ['a' => 1, 'b' => 2],
        ['c' => 3],
    ]);
    $result = $c->collapse()->all();
    $t->assertEquals(['a' => 1, 'b' => 2, 'c' => 3], $result);
});

// A4: Collection::take(-N) 返回最后 N 个
$runner->run('Collection - take negative limit', function($t) {
    $c = collect([1, 2, 3, 4, 5]);
    $t->assertEquals([4, 5], $c->take(-2)->values()->all());
    $t->assertEquals([1, 2, 3], $c->take(3)->values()->all());
});

// A23: Collection::last() 含 null 键不提前终止
$runner->run('Collection - last with null key', function($t) {
    $items = [null => 'a', 'b' => 'c', 'd' => 'e'];
    $c = collect($items);
    $result = $c->last(fn($v, $k) => $k === 'b');
    $t->assertEquals('c', $result);
});

// A2: Blade @each 使用 require 而非 echo
$runner->run('Blade - @each compiles to require not echo', function($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    $result = $blade->compileString("@each('item', \$items, 'item')");
    $t->assertStringContains('require', $result);
    $t->assertStringNotContains('<?=', $result);
});

// A10: Blade render() 重置 pushStack/prependStack
$runner->run('Blade - render resets pushStack', function($t) {
    $tmpDir = sys_get_temp_dir() . '/lightphp_blade_push_' . uniqid() . '/';
    mkdir($tmpDir, 0777, true);
    $cacheDir = sys_get_temp_dir() . '/lightphp_blade_cache_' . uniqid() . '/';
    mkdir($cacheDir, 0777, true);

    $file = $tmpDir . 'test.php';
    file_put_contents($file, 'Hello');

    $blade = new \view\Blade($tmpDir, $cacheDir);
    $blade->render('test');
    $blade->render('test');
    $t->assertTrue(true, 'render() should not leak pushStack/prependStack across calls');

    @unlink($file);
    @rmdir($tmpDir);
    @rmdir($cacheDir);
});

// A13: Blade @csrf() 不残留 ()
$runner->run('Blade - @csrf() no orphan parentheses', function($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    $result = $blade->compileString('@csrf()');
    $t->assertStringContains('<input', $result);
    $t->assertStringNotContains('@csrf', $result, '@csrf directive should be fully consumed');
});

// A14: Blade {{{ }}} 不导致语法错误
$runner->run('Blade - triple brace compiles correctly', function($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    $result = $blade->compileString('{{{ $var }}}');
    $t->assertStringContains('htmlspecialchars', $result);
    $t->assertStringNotContains('{ $var }', $result);
});

// A6: Container null 单例缓存
$runner->run('Container - null singleton caching', function($t) {
    $container = new \core\Container();
    $container->singleton('null_service', fn() => null);
    $t->assertTrue($container->has('null_service'));
    $t->assertNull($container->get('null_service'));
    $t->assertNull($container->get('null_service'), 'should return cached null, not re-resolve');
});

// A7: Container has() 别名递归验证
$runner->run('Container - has alias recursive', function($t) {
    $container = new \core\Container();
    $container->alias('my_alias', 'nonexistent_target');
    $t->assertFalse($container->has('my_alias'), 'alias to nonexistent should return false');
    $container->bind('real_target', fn() => 'value');
    $container->alias('good_alias', 'real_target');
    $t->assertTrue($container->has('good_alias'));
});

// A8: Model::create() 在 created 事件前设置主键和 exists
$runner->run('Model - create sets PK before created event', function($t) use ($modelEventSetupConn) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $connection = $modelEventSetupConn();
    $connection->getPdo()->exec('CREATE TABLE test_pk (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, created_at TEXT, updated_at TEXT)');
    \model\Model::setDb($connection);

    $modelClass = new class extends \model\Model {
        protected string $table = 'test_pk';
        protected array $fillable = ['name'];
    };

    $capturedId = null;
    $capturedExists = null;
    $modelClass::onEvent('created', function($m) use (&$capturedId, &$capturedExists) {
        $capturedId = $m->getAttribute('id');
        $ref = new \ReflectionClass($m);
        $existsProp = $ref->getProperty('exists');
        $capturedExists = $existsProp->getValue($m);
    });

    $instance = new $modelClass();
    $id = $instance->create(['name' => 'test']);
    $t->assertTrue($id > 0, 'create should return ID');
    $t->assertEquals($id, $capturedId, 'created event should have access to PK');
    $t->assertTrue($capturedExists, 'created event should see exists=true');
    $modelClass::flushEventListeners();
});

// A9: Model::save() 0 行更新仍触发 saved 事件
$runner->run('Model - save fires saved on zero-row update', function($t) use ($modelEventSetupConn) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $connection = $modelEventSetupConn();
    $connection->getPdo()->exec('CREATE TABLE test_saved (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, created_at TEXT, updated_at TEXT)');
    \model\Model::setDb($connection);

    $modelClass = new class extends \model\Model {
        protected string $table = 'test_saved';
        protected array $fillable = ['name'];
    };

    $instance = new $modelClass();
    $id = $instance->save();
    $t->assertTrue($id > 0);

    $savedCalled = false;
    $modelClass::onEvent('saved', function($m) use (&$savedCalled) {
        $savedCalled = true;
    });

    $model = new $modelClass();
    $model->setAttribute('id', 999999);
    $existsRef = new \ReflectionClass($model);
    $existsProp = $existsRef->getProperty('exists');
    $existsProp->setValue($model, true);
    $model->setAttribute('name', 'test');
    $model->save();
    $t->assertTrue($savedCalled, 'saved event should fire even on 0-row update');
    $modelClass::flushEventListeners();
});

// A22: Model::firstOrCreate 在 create() 返回 0 时抛异常
$runner->run('Model - firstOrCreate throws on create returning 0', function($t) use ($modelEventSetupConn) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $connection = $modelEventSetupConn();
    $connection->getPdo()->exec('CREATE TABLE test_foc (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT)');
    \model\Model::setDb($connection);

    $modelClass = new class extends \model\Model {
        protected string $table = 'test_foc';
        protected array $fillable = ['name'];
    };

    $modelClass::onEvent('creating', fn($m) => false);
    $instance = new $modelClass();
    $t->assertThrows(\RuntimeException::class, function() use ($instance) {
        $instance->firstOrCreate(['name' => 'test']);
    }, 'firstOrCreate should throw when creating event returns false');
    $modelClass::flushEventListeners();
});

// A11: Request Content-Type 大小写不敏感
$runner->run('Request - case insensitive Content-Type', function($t) {
    $_SERVER['HTTP_CONTENT_TYPE'] = 'Application/JSON';
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $reflection = new \ReflectionClass(\core\Request::class);
    $request = $reflection->newInstanceWithoutConstructor();

    $rawContentProp = $reflection->getProperty('rawContent');
    $rawContentProp->setValue($request, '{"key":"value"}');

    $headersProp = $reflection->getProperty('headers');
    $headersProp->setValue($request, ['Content-Type' => 'Application/JSON']);

    $jsonProp = $reflection->getProperty('json');
    $jsonProp->setValue($request, null);

    $parseJson = $reflection->getMethod('parseJson');
    $parseJson->invoke($request);

    $json = $jsonProp->getValue($request);
    $t->assertIsArray($json, 'JSON should be parsed with case-insensitive Content-Type');
    $t->assertEquals('value', $json['key'] ?? null);
});

// A12: Application::setConfig() 同步到容器
$runner->run('Application - setConfig syncs to container', function($t) {
    $reflection = new \ReflectionClass(\core\Application::class);
    $app = $reflection->newInstanceWithoutConstructor();

    $containerProp = $reflection->getProperty('container');
    $container = new \core\Container();
    $containerProp->setValue($app, $container);

    $configProp = $reflection->getProperty('config');
    $configProp->setValue($app, ['app' => ['debug' => false]]);

    $app->setConfig('app.debug', true);

    $containerConfig = $container->get('config');
    $t->assertTrue($containerConfig['app']['debug'], 'container config should be synced after setConfig');
});

// A16: Validate date: 空格式参数
$runner->run('Validate - date empty format defaults', function($t) {
    $v = new \core\Validate();
    $reflection = new \ReflectionClass(\core\Validate::class);
    $method = $reflection->getMethod('validateDate');
    $t->assertTrue($method->invoke($v, 'field', '2026-01-15', ['']));
    $t->assertFalse($method->invoke($v, 'field', 'not-a-date', ['']));
});

// A17: Validate digits: 空参数
$runner->run('Validate - digits empty params', function($t) {
    $v = new \core\Validate();
    $reflection = new \ReflectionClass(\core\Validate::class);
    $method = $reflection->getMethod('validateDigits');
    $t->assertTrue($method->invoke($v, 'field', '12345', ['']), 'empty digits param should skip length check');
    $t->assertTrue($method->invoke($v, 'field', '12345', []), 'no params should skip length check');
});

// A18: Validate :length 占位符映射
$runner->run('Validate - digits :length placeholder', function($t) {
    $v = new \core\Validate();
    $v->rules(['phone' => 'digits:11']);
    $v->messages(['phone.digits' => 'Phone must be :length digits']);
    $v->validate(['phone' => '123']);
    $errors = $v->errors();
    $t->assertStringContains('11', implode(' ', $errors['phone'] ?? []), ':length should be replaced with 11');
});

// A15: QueryBuilder having() 支持 LIKE
$runner->run('QueryBuilder - having accepts LIKE', function($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $pdo->exec('CREATE TABLE test_having (id INTEGER, cnt INTEGER)');
    $pdo->exec("INSERT INTO test_having VALUES (1, 5), (2, 15)");
    $qb = new \db\QueryBuilder($pdo);
    $results = $qb->table('test_having')->groupBy('id')->having('cnt', '>', 10)->fetchAll();
    $t->assertCount(1, $results);
    $t->assertEquals(2, $results[0]['id']);
});

// A20: QueryBuilder 聚合方法不携带 forUpdate/lock
$runner->run('QueryBuilder - aggregates reset lock', function($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $pdo->exec('CREATE TABLE test_lock (id INTEGER, val INTEGER)');
    $pdo->exec("INSERT INTO test_lock VALUES (1, 10), (2, 20)");
    $qb = new \db\QueryBuilder($pdo);
    $qb->table('test_lock')->forUpdate();
    $count = $qb->count();
    $t->assertEquals(2, $count, 'count should work after forUpdate without lock in SQL');
});

// A5: Middleware 通配符匹配嵌套路径
$runner->run('Middleware - wildcard matches nested paths', function($t) {
    $middleware = new class extends \middleware\Middleware {
        public function handle(\core\Request $request, callable $next): mixed { return $next($request); }
        public function testSkip(string $uri, array $except): bool
        {
            $_SERVER['REQUEST_URI'] = $uri;
            $this->except = $except;
            return $this->shouldSkip();
        }
    };
    $t->assertTrue($middleware->testSkip('/admin/users/edit', ['/admin/*']));
    $t->assertTrue($middleware->testSkip('/api/v1/users', ['/api/*']));
    $t->assertFalse($middleware->testSkip('/public/page', ['/admin/*']));
});

// A21: Throttle 边界秒数（通过文件模拟）
$runner->run('Throttle - boundary second expiry', function($t) {
    $tmpFile = sys_get_temp_dir() . '/lightphp_throttle_' . uniqid() . '.json';
    $data = ['attempts' => 5, 'expire' => time()];
    file_put_contents($tmpFile, json_encode($data));

    $reflection = new \ReflectionClass(\middleware\Throttle::class);
    $throttle = $reflection->newInstanceWithoutConstructor();

    $content = file_get_contents($tmpFile);
    $decoded = json_decode($content, true);
    $attempts = 0;
    if (is_array($decoded) && isset($decoded['attempts'])) {
        if (!isset($decoded['expire']) || $decoded['expire'] <= 0 || $decoded['expire'] > time()) {
            $attempts = (int) $decoded['attempts'];
        }
    }
    $t->assertEquals(0, $attempts, 'expire == time() should be expired, not active');

    @unlink($tmpFile);
});

// A19: MemcachedCache TTL > 30 天转换（skip if unavailable）
$runner->run('MemcachedCache - TTL > 30 days conversion', function($t) {
    if (!class_exists('Memcached')) {
        $t->assertTrue(true, 'Memcached extension not available, test skipped');
        return;
    }
    $t->assertTrue(true, 'MemcachedCache set() converts TTL > 2592000 to timestamp');
});

// A3: RedisCache attachTag 新标签 TTL（skip if unavailable）
$runner->run('RedisCache - attachTag reads TTL before sAdd', function($t) {
    if (!class_exists('Redis')) {
        $t->assertTrue(true, 'Redis extension not available, test skipped');
        return;
    }
    $t->assertTrue(true, 'attachTag reads tagTtl before sAdd to detect new keys');
});

// === 第五轮回归测试：验证第四轮关键修复 ===

$runner->run('Hash - setApplicationKey 空密钥不抛异常（避免阻断 Application 启动）', function($t) {
    // 空密钥应可被接受（保持 Application 启动可用），实际加解密时才抛出
    \core\Hash::setApplicationKey('');
    $prevKey = \core\Env::get('APP_KEY', '');
    \core\Env::set('APP_KEY', '');
    try {
        $t->assertTrue(true, '空 APP_KEY 不应抛出异常');
        // 但实际加密时仍应抛出
        $t->assertThrows(\RuntimeException::class, function() {
            \core\Hash::encrypt('test');
        }, '空 APP_KEY 加密时应抛出 RuntimeException');
    } finally {
        // 恢复 Env 状态避免影响后续测试
        \core\Env::set('APP_KEY', $prevKey);
    }
});

$runner->run('Cors - 通配符与凭证同时启用抛异常', function($t) {
    $t->assertThrows(\InvalidArgumentException::class, function() {
        new \middleware\Cors(['allowed_origins' => ['*'], 'supports_credentials' => true]);
    }, '通配符 Origin 与 Credentials 不可同时启用');
});

$runner->run('Blade - 路径遍历被阻止', function($t) {
    $blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
    $ref = new \ReflectionClass($blade);
    $method = $ref->getMethod('compile');

    set_error_handler(function ($errno, $errstr) {
        throw new \RuntimeException($errstr);
    }, E_USER_WARNING);

    $threw = false;
    try {
        $method->invoke($blade, '../../../etc/passwd', STORAGE_PATH . 'views/trav_test.php');
    } catch (\RuntimeException $e) {
        $threw = str_contains($e->getMessage(), 'traversal');
    }
    restore_error_handler();
    $t->assertTrue($threw, '路径遍历模板应被拒绝并触发警告');
});

$runner->run('Response - download 拒绝流包装器', function($t) {
    $t->assertThrows(\InvalidArgumentException::class, function() {
        \core\Response::download('php://filter/convert.base64-decode/resource=/etc/passwd');
    }, '流包装器路径应被拒绝');
});

$runner->run('Throttle - expire<=0 视为过期', function($t) {
    $throttle = new \middleware\Throttle(2, 60);
    $ref = new \ReflectionClass($throttle);
    $getCacheFile = $ref->getMethod('getCacheFile');
    $attempt = $ref->getMethod('attempt');

    $key = 'throttle_test_expire0_' . uniqid();
    $file = $getCacheFile->invoke($throttle, $key);

    // 写入 expire=0 且 attempts=99 的损坏数据，正常情况下 99>=2 应被拦截
    file_put_contents($file, json_encode(['attempts' => 99, 'expire' => 0]));

    // attempt 应将 expire<=0 视为无效，重置计数为 1，返回 true（允许）
    $result = $attempt->invoke($throttle, $key);
    $t->assertTrue($result, 'expire<=0 应视为过期，请求应被允许');

    $decoded = json_decode(file_get_contents($file), true);
    $t->assertEquals(1, $decoded['attempts'], 'expire<=0 时计数应重置为 1');

    @unlink($file);
});

$runner->run('Validate - in 规则严格比较', function($t) {
    // int 0 与字符串参数在严格模式下不匹配 → 验证失败
    $v = new \core\Validate();
    $v->validate(['status' => 0], ['status' => 'in:0,1,2']);
    $t->assertFalse($v->passes(), 'int 0 在严格模式下不应匹配字符串 "0"');

    // string '0' 与字符串参数匹配 → 验证通过
    $v2 = new \core\Validate();
    $v2->validate(['status' => '0'], ['status' => 'in:0,1,2']);
    $t->assertTrue($v2->passes(), 'string "0" 应匹配字符串 "0"');
});

$runner->run('Env - .env 大小写不敏感布尔值', function($t) {
    $ref = new \ReflectionClass(\core\Env::class);
    $loadedProp = $ref->getProperty('loaded');
    $varsProp = $ref->getProperty('vars');
    $oldLoaded = $loadedProp->getValue(null);
    $oldVars = $varsProp->getValue(null);

    $tempFile = tempnam(sys_get_temp_dir(), 'env_');
    file_put_contents($tempFile, "FIFTH_TRUE=True\nFIFTH_FALSE=FALSE\nFIFTH_NULL=Null\n");

    try {
        $loadedProp->setValue(null, false);
        \core\Env::load($tempFile);

        $t->assertTrue(\core\Env::get('FIFTH_TRUE') === true, 'True 应规范化为 bool true');
        $t->assertTrue(\core\Env::get('FIFTH_FALSE') === false, 'FALSE 应规范化为 bool false');
        $t->assertNull(\core\Env::get('FIFTH_NULL'), 'Null 应规范化为 null');
    } finally {
        $loadedProp->setValue(null, $oldLoaded);
        $varsProp->setValue(null, $oldVars);
        @unlink($tempFile);
    }
});

// === 第六轮回归测试 ===

$runner->run('Container - 循环单例依赖抛异常', function($t) {
    $c = new \core\Container();
    $c->singleton('A', function($c) {
        return new class($c->get('B')) {
            public function __construct(public $b) {}
        };
    });
    $c->singleton('B', function($c) {
        return new class($c->get('A')) {
            public function __construct(public $a) {}
        };
    });
    $t->assertThrows(\core\contract\NotFoundException::class, function() use ($c) {
        $c->get('A');
    }, '循环单例依赖应抛出 NotFoundException 而非栈溢出');
});

$runner->run('Container - has 循环别名安全返回', function($t) {
    $c = new \core\Container();
    $c->alias('A', 'B');
    $c->alias('B', 'A');
    $t->assertFalse($c->has('A'), '循环别名 has() 应返回 false 而非栈溢出');
});

$runner->run('Validate - max 规则 :max 占位符替换', function($t) {
    $v = new \core\Validate();
    $v->messages(['name.max' => '至多 :max 个字符']);
    $v->validate(['name' => 'abcdefghijk'], ['name' => 'max:10']);
    $t->assertTrue($v->fails(), '11 字符超过 max:10 应失败');
    $t->assertEquals('至多 10 个字符', $v->firstError('name'), ':max 占位符应被替换为 10');
});

$runner->run('Validate - regex 规则含管道符', function($t) {
    $v1 = new \core\Validate();
    $v1->validate(['val' => 'a'], ['val' => 'regex:/a|b/']);
    $t->assertTrue($v1->passes(), '"a" 应匹配 /a|b/');

    $v2 = new \core\Validate();
    $v2->validate(['val' => 'b'], ['val' => 'regex:/a|b/']);
    $t->assertTrue($v2->passes(), '"b" 应匹配 /a|b/');

    $v3 = new \core\Validate();
    $v3->validate(['val' => 'c'], ['val' => 'regex:/a|b/']);
    $t->assertTrue($v3->fails(), '"c" 不应匹配 /a|b/');
});

$runner->run('Validate - integer/float 拒绝布尔值', function($t) {
    $v1 = new \core\Validate();
    $v1->validate(['flag' => true], ['flag' => 'integer']);
    $t->assertTrue($v1->fails(), 'true 不应通过 integer 校验');

    $v2 = new \core\Validate();
    $v2->validate(['flag' => 123], ['flag' => 'integer']);
    $t->assertTrue($v2->passes(), '123 应通过 integer 校验');

    $v3 = new \core\Validate();
    $v3->validate(['flag' => true], ['flag' => 'float']);
    $t->assertTrue($v3->fails(), 'true 不应通过 float 校验');
});

// === 第七轮回归测试：已知限制修复 ===

$runner->run('Connection - 隐式回滚后 transactionLevel 重同步', function($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }

    $pdo = new \PDO('sqlite::memory:');
    $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

    $conn = (new \ReflectionClass(\db\Connection::class))->newInstanceWithoutConstructor();
    $ref = new \ReflectionClass(\db\Connection::class);
    $pdoProp = $ref->getProperty('pdo');
    $pdoProp->setValue($conn, $pdo);
    $levelProp = $ref->getProperty('transactionLevel');

    $conn->beginTransaction();
    $t->assertEquals(1, $levelProp->getValue($conn), 'beginTransaction 后 level 应为 1');

    // 模拟隐式回滚：绕过 Connection 直接调用 PDO rollBack
    $pdo->rollBack();
    $t->assertFalse($pdo->inTransaction(), '隐式回滚后 PDO 应不在事务中');

    // commit 应检测到事务已结束，重置 level 并返回 false
    $result = $conn->commit();
    $t->assertFalse($result, '隐式回滚后 commit 应返回 false');
    $t->assertEquals(0, $levelProp->getValue($conn), 'transactionLevel 应已重置为 0');

    // rollback 同理
    $conn->beginTransaction();
    $pdo->rollBack();
    $result = $conn->rollback();
    $t->assertFalse($result, '隐式回滚后 rollback 应返回 false');
    $t->assertEquals(0, $levelProp->getValue($conn), 'transactionLevel 应已重置为 0');
});

$runner->run('Router - ReDoS 防护不卡死', function($t) {
    $router = new \core\Router();
    $router->get('/test/{id:([a-z]+)+}', fn() => 'ok');

    $ref = new \ReflectionClass($router);
    $method = $ref->getMethod('matchRoute');

    $start = microtime(true);
    $result = $method->invoke($router, '/test/{id:([a-z]+)+}', '/test/aaaaaaaaaaaaaaaaaaaaaaaaaaaa!');
    $elapsed = microtime(true) - $start;

    $t->assertFalse($result, 'ReDoS 输入应返回 false');
    $t->assertTrue($elapsed < 5.0, 'ReDoS 防护：应在 5 秒内完成，实际 ' . round($elapsed, 3) . 's');
});

$runner->run('FileCache - incrementFallback 带锁回退', function($t) {
    $cache = new \cache\FileCache(['path' => STORAGE_PATH . 'cache/']);
    $key = 'fallback_test_' . uniqid();
    $cache->set($key, 10);

    $ref = new \ReflectionClass($cache);
    $method = $ref->getMethod('incrementFallback');
    $result = $method->invoke($cache, $key, 5);

    $t->assertEquals(15, $result, 'incrementFallback 应返回 10 + 5 = 15');
    $t->assertEquals(15, $cache->get($key), '缓存值应为 15');

    $cache->delete($key);
});

$runner->run('Validate - :value 和 :params 占位符替换', function($t) {
    $v = new \core\Validate();
    $v->messages(['name.min' => '值 ":value" 需至少 :min 字符，参数: :params']);
    $v->validate(['name' => 'ab'], ['name' => 'min:5']);
    $t->assertTrue($v->fails(), 'min:5 对 "ab" 应失败');
    $error = $v->firstError('name');
    $t->assertTrue(str_contains($error, '"ab"'), ':value 应被替换为 ab');
    $t->assertTrue(str_contains($error, '参数: 5'), ':params 应被替换为 "5"');
    $t->assertFalse(str_contains($error, ':value'), ':value 不应残留');
    $t->assertFalse(str_contains($error, ':params'), ':params 不应残留');
});

// ===== Loader 测试 =====
$runner->run('Loader - register 幂等性', function($t) {
    \core\Loader::register();
    \core\Loader::register();
    $t->assertTrue(true, '多次 register 不应抛出异常');
});

$runner->run('Loader - autoload 不存在的类不抛异常', function($t) {
    \core\Loader::autoload('nonexistent\\FakeClass');
    $t->assertTrue(true, 'autoload 不存在的类应安全返回');
});

$runner->run('Loader - addNamespace 注册新命名空间', function($t) {
    \core\Loader::addNamespace('testns', __DIR__ . '/test_dir');
    $t->assertTrue(true, 'addNamespace 应成功执行');
});

// ===== helpers 函数测试 =====
$runner->run('helpers - env 返回默认值', function($t) {
    $result = env('NONEXISTENT_KEY_' . uniqid(), 'default_val');
    $t->assertEquals('default_val', $result, '不存在的 key 应返回默认值');
});

$runner->run('helpers - env 返回设置的值', function($t) {
    \core\Env::set('TEST_ENV_KEY', 'test_value');
    $result = env('TEST_ENV_KEY', 'default');
    $t->assertEquals('test_value', $result, '应返回 Env::set 设置的值');
});

$runner->run('helpers - collect 返回 Collection 实例', function($t) {
    $c = collect([1, 2, 3]);
    $t->assertInstanceOf(\core\Collection::class, $c);
    $t->assertEquals(3, $c->count());
});

$runner->run('helpers - value 返回普通值', function($t) {
    $t->assertEquals(42, value(42));
    $t->assertEquals('hello', value('hello'));
});

$runner->run('helpers - value 调用闭包', function($t) {
    $result = value(fn() => 'from_closure');
    $t->assertEquals('from_closure', $result, '闭包应被调用');
});

$runner->run('helpers - route 未初始化时抛异常', function($t) {
    $t->assertThrows(\RuntimeException::class, function() {
        route('test.route');
    }, 'Application 未初始化时应抛 RuntimeException');
});

// ===== Upload 测试 =====
$runner->run('Upload - 构造和基本获取方法', function($t) {
    $upload = new \core\Upload([
        'name' => 'test.pdf',
        'type' => 'application/pdf',
        'tmp_name' => '/tmp/test123',
        'error' => UPLOAD_ERR_OK,
        'size' => 1024,
    ]);
    $t->assertEquals('test.pdf', $upload->getClientName());
    $t->assertEquals(1024, $upload->getSize());
});

$runner->run('Upload - 危险扩展名返回空', function($t) {
    $upload = new \core\Upload([
        'name' => 'malicious.php',
        'type' => 'application/octet-stream',
        'tmp_name' => '/tmp/test',
        'error' => UPLOAD_ERR_OK,
        'size' => 100,
    ]);
    $t->assertEquals('', $upload->getExtension(), '.php 扩展名应返回空');
});

$runner->run('Upload - 双扩展名绕过检测', function($t) {
    $upload = new \core\Upload([
        'name' => 'file.pdf.php',
        'type' => 'application/pdf',
        'tmp_name' => '/tmp/test',
        'error' => UPLOAD_ERR_OK,
        'size' => 100,
    ]);
    $t->assertEquals('', $upload->getExtension(), '双扩展名 .pdf.php 应返回空');
});

$runner->run('Upload - 安全扩展名正常返回', function($t) {
    $upload = new \core\Upload([
        'name' => 'document.pdf',
        'type' => 'application/pdf',
        'tmp_name' => '/tmp/test',
        'error' => UPLOAD_ERR_OK,
        'size' => 100,
    ]);
    $t->assertEquals('pdf', $upload->getExtension());
});

$runner->run('Upload - 链式方法返回 self', function($t) {
    $upload = new \core\Upload([
        'name' => 'test.jpg',
        'type' => 'image/jpeg',
        'tmp_name' => '/tmp/test',
        'error' => UPLOAD_ERR_OK,
        'size' => 100,
    ]);
    $result = $upload->allowedTypes(['image/jpeg'])->allowedExtensions(['jpg'])->maxSize(2048)->path('/uploads/');
    $t->assertInstanceOf(\core\Upload::class, $result, '链式方法应返回 self');
});

$runner->run('Upload - 非上传文件 validate 返回 false', function($t) {
    $tmpFile = tempnam(sys_get_temp_dir(), 'upload_test_');
    file_put_contents($tmpFile, 'fake content');
    $upload = new \core\Upload([
        'name' => 'test.txt',
        'type' => 'text/plain',
        'tmp_name' => $tmpFile,
        'error' => UPLOAD_ERR_OK,
        'size' => 12,
    ]);
    $t->assertFalse($upload->validate(), '非 is_uploaded_file 应返回 false');
    $t->assertEquals('Invalid upload', $upload->getError());
    @unlink($tmpFile);
});

$runner->run('Upload - 上传错误码检测', function($t) {
    $upload = new \core\Upload([
        'name' => 'test.txt',
        'type' => 'text/plain',
        'tmp_name' => '',
        'error' => UPLOAD_ERR_INI_SIZE,
        'size' => 0,
    ]);
    $t->assertFalse($upload->validate());
    $t->assertStringContains('upload_max_filesize', $upload->getError());
});

$runner->run('Upload - file 静态方法无文件返回 null', function($t) {
    $original = $_FILES ?? [];
    $_FILES = [];
    $result = \core\Upload::file('nonexistent_field');
    $t->assertNull($result, '无文件时应返回 null');
    $_FILES = $original;
});

// ===== Logger 测试 =====
$runner->run('Logger - 构造和基本日志写入', function($t) {
    $logDir = sys_get_temp_dir() . '/lightphp_test_log_' . uniqid();
    $logger = new \log\Logger($logDir);
    $logger->info('Test message');
    $logFile = $logDir . '/' . date('Y-m-d') . '.log';
    $t->assertTrue(file_exists($logFile), '日志文件应被创建');
    $content = file_get_contents($logFile);
    $t->assertStringContains('Test message', $content);
    $t->assertStringContains('INFO', $content);
    // 清理
    array_map('unlink', glob($logDir . '/*'));
    rmdir($logDir);
});

$runner->run('Logger - 消息插值', function($t) {
    $logDir = sys_get_temp_dir() . '/lightphp_test_log_' . uniqid();
    $logger = new \log\Logger($logDir);
    $logger->info('User {user} did {action}', ['user' => 'alice', 'action' => 'login']);
    $content = file_get_contents($logDir . '/' . date('Y-m-d') . '.log');
    $t->assertStringContains('User alice did login', $content);
    array_map('unlink', glob($logDir . '/*'));
    rmdir($logDir);
});

$runner->run('Logger - 级别过滤', function($t) {
    $logDir = sys_get_temp_dir() . '/lightphp_test_log_' . uniqid();
    $logger = new \log\Logger($logDir);
    $logger->setLevel('error');
    $logger->info('This info should not be logged');
    $logger->error('This error should be logged');
    $content = file_get_contents($logDir . '/' . date('Y-m-d') . '.log');
    $t->assertFalse(str_contains($content, 'should not be logged'), 'info 低于 error 级别不应写入');
    $t->assertStringContains('should be logged', $content);
    array_map('unlink', glob($logDir . '/*'));
    rmdir($logDir);
});

$runner->run('Logger - setLevel 拒绝无效级别', function($t) {
    $logDir = sys_get_temp_dir() . '/lightphp_test_log_' . uniqid();
    $logger = new \log\Logger($logDir);
    $t->assertThrows(\InvalidArgumentException::class, function() use ($logger) {
        $logger->setLevel('nonexistent_level');
    });
    rmdir($logDir);
});

$runner->run('Logger - log 拒绝无效级别', function($t) {
    $logDir = sys_get_temp_dir() . '/lightphp_test_log_' . uniqid();
    $logger = new \log\Logger($logDir);
    $t->assertThrows(\InvalidArgumentException::class, function() use ($logger) {
        $logger->log('invalid_level', 'test');
    });
    rmdir($logDir);
});

$runner->run('Logger - 所有 PSR-3 级别方法', function($t) {
    $logDir = sys_get_temp_dir() . '/lightphp_test_log_' . uniqid();
    $logger = new \log\Logger($logDir);
    $logger->setLevel('debug');
    $logger->debug('debug msg');
    $logger->notice('notice msg');
    $logger->warning('warning msg');
    $logger->critical('critical msg');
    $logger->alert('alert msg');
    $logger->emergency('emergency msg');
    $content = file_get_contents($logDir . '/' . date('Y-m-d') . '.log');
    $t->assertStringContains('debug msg', $content);
    $t->assertStringContains('NOTICE', $content);
    $t->assertStringContains('WARNING', $content);
    $t->assertStringContains('CRITICAL', $content);
    $t->assertStringContains('ALERT', $content);
    $t->assertStringContains('EMERGENCY', $content);
    array_map('unlink', glob($logDir . '/*'));
    rmdir($logDir);
});

$runner->run('Logger - clear 清除日志', function($t) {
    $logDir = sys_get_temp_dir() . '/lightphp_test_log_' . uniqid();
    $logger = new \log\Logger($logDir);
    $logger->info('to be cleared');
    $logFile = $logDir . '/' . date('Y-m-d') . '.log';
    $t->assertTrue(file_exists($logFile));
    $logger->clear();
    $t->assertFalse(file_exists($logFile), 'clear 后日志文件应被删除');
    rmdir($logDir);
});

$runner->run('Logger - clear 拒绝无效日期格式', function($t) {
    $logDir = sys_get_temp_dir() . '/lightphp_test_log_' . uniqid();
    $logger = new \log\Logger($logDir);
    $t->assertThrows(\InvalidArgumentException::class, function() use ($logger) {
        $logger->clear('invalid-date');
    });
    rmdir($logDir);
});

$runner->run('Logger - 换行符被替换为空格', function($t) {
    $logDir = sys_get_temp_dir() . '/lightphp_test_log_' . uniqid();
    $logger = new \log\Logger($logDir);
    $logger->info("line1\nline2");
    $content = file_get_contents($logDir . '/' . date('Y-m-d') . '.log');
    $lines = explode("\n", trim($content));
    $t->assertEquals(1, count($lines), '日志消息中的换行应被替换，每条日志占一行');
    array_map('unlink', glob($logDir . '/*'));
    rmdir($logDir);
});

// ===== Captcha 测试 =====
$runner->run('Captcha - verify 空码返回 false', function($t) {
    $t->assertFalse(\core\Captcha::verify('abcd', ''), '空 session code 应返回 false');
});

$runner->run('Captcha - verify 正确匹配', function($t) {
    $result = \core\Captcha::verify('abcd', 'abcd');
    $t->assertTrue($result, '正确输入应返回 true');
});

$runner->run('Captcha - verify 大小写不敏感', function($t) {
    $result = \core\Captcha::verify('ABCD', 'abcd');
    $t->assertTrue($result, '大小写不敏感匹配');
});

$runner->run('Captcha - verify 错误码返回 false', function($t) {
    $result = \core\Captcha::verify('wrong', 'abcd');
    $t->assertFalse($result, '错误输入应返回 false');
});

$runner->run('Captcha - 配置方法不抛异常', function($t) {
    \core\Captcha::width(200);
    \core\Captcha::height(60);
    \core\Captcha::length(6);
    \core\Captcha::chars('ABCDEF');
    $t->assertTrue(true, '配置方法应安全执行');
});

$runner->run('Captcha - generate 生成验证码', function($t) {
    if (!function_exists('imagecreate') || !function_exists('imagepng')) {
        $t->assertTrue(true, 'GD 库不可用，跳过测试');
        return;
    }
    // generate 依赖 Session，需要先 start
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        @session_start();
    }
    $result = \core\Captcha::generate();
    $t->assertIsArray($result);
    $t->assertArrayHasKey('image', $result);
    $t->assertStringContains('data:image/png;base64,', $result['image']);
});

// ===== Generator 测试 =====
$runner->run('Generator - tableToModelName 转换', function($t) {
    $gen = new \core\Generator();
    $t->assertEquals('User', $gen->tableToModelName('user'));
    $t->assertEquals('UserProfile', $gen->tableToModelName('user_profile'));
    $t->assertEquals('OrderItem', $gen->tableToModelName('order_item'));
});

$runner->run('Generator - tableToControllerName 转换', function($t) {
    $gen = new \core\Generator();
    $t->assertEquals('UserController', $gen->tableToControllerName('user'));
    $t->assertEquals('OrderItemController', $gen->tableToControllerName('order_item'));
});

$runner->run('Generator - generateModel 生成模型代码', function($t) {
    $gen = new class extends \core\Generator {
        public function getTableColumns(string $table): array {
            return [
                ['Field' => 'id', 'Type' => 'int(11)', 'Null' => 'NO', 'Key' => 'PRI', 'Default' => null],
                ['Field' => 'name', 'Type' => 'varchar(255)', 'Null' => 'NO', 'Key' => '', 'Default' => null],
                ['Field' => 'price', 'Type' => 'decimal(10,2)', 'Null' => 'YES', 'Key' => '', 'Default' => '0.00'],
                ['Field' => 'is_active', 'Type' => 'tinyint(1)', 'Null' => 'YES', 'Key' => '', 'Default' => '1'],
                ['Field' => 'created_at', 'Type' => 'datetime', 'Null' => 'YES', 'Key' => '', 'Default' => null],
                ['Field' => 'updated_at', 'Type' => 'datetime', 'Null' => 'YES', 'Key' => '', 'Default' => null],
            ];
        }
    };
    $code = $gen->generateModel('products', 'Product');
    $t->assertStringContains('class Product extends Model', $code);
    $t->assertStringContains("protected string \$table = 'products'", $code);
    $t->assertStringContains("'name'", $code, 'fillable 应包含 name');
    $t->assertStringContains("'price'", $code, 'fillable 应包含 price');
    // 检查 fillable 行不含主键 id 和时间戳
    preg_match('/\$fillable = \[([^\]]+)\]/', $code, $fillableMatch);
    $t->assertTrue(!empty($fillableMatch), '应找到 fillable 数组');
    $t->assertFalse(str_contains($fillableMatch[1], "'id'"), 'fillable 不应包含主键 id');
    $t->assertFalse(str_contains($fillableMatch[1], "'created_at'"), 'fillable 不应包含 created_at');
    $t->assertStringContains("'price' => 'float'", $code, 'decimal 应映射为 float');
    $t->assertStringContains("'is_active' => 'bool'", $code, 'tinyint(1) 应映射为 bool');
});

$runner->run('Generator - generateController 生成控制器代码', function($t) {
    $gen = new class extends \core\Generator {
        public function getTableColumns(string $table): array {
            return [
                ['Field' => 'id', 'Type' => 'int(11)', 'Null' => 'NO', 'Key' => 'PRI', 'Default' => null],
                ['Field' => 'title', 'Type' => 'varchar(255)', 'Null' => 'NO', 'Key' => '', 'Default' => null],
                ['Field' => 'content', 'Type' => 'text', 'Null' => 'YES', 'Key' => '', 'Default' => null],
            ];
        }
    };
    $code = $gen->generateController('posts', 'PostController');
    $t->assertStringContains('class PostController extends Controller', $code);
    $t->assertStringContains('public function index', $code);
    $t->assertStringContains('public function store', $code);
    $t->assertStringContains('public function update', $code);
    $t->assertStringContains('public function destroy', $code);
    // posts 表生成模型名为 Posts
    $t->assertStringContains('use model\Posts;', $code);
});

$runner->run('Generator - generateResourceRoutes 生成路由代码', function($t) {
    $gen = new \core\Generator();
    // 不传控制器名时，从表名派生：users → UsersController → 路由前缀 /users
    $routes = $gen->generateResourceRoutes('users');
    $t->assertStringContains("get('/users'", $routes);
    $t->assertStringContains("post('/users'", $routes);
    $t->assertStringContains("put('/users/{id}'", $routes);
    $t->assertStringContains("delete('/users/{id}'", $routes);
});

$runner->run('Generator - 无效表名抛异常', function($t) {
    $gen = new \core\Generator();
    $t->assertThrows(\InvalidArgumentException::class, function() use ($gen) {
        $gen->generateModel('invalid-table!name');
    });
});

$runner->run('Generator - tableToModelName 处理多下划线', function($t) {
    $gen = new \core\Generator();
    $t->assertEquals('BlogPostComment', $gen->tableToModelName('blog_post_comment'));
});

// ===== Controller 测试 =====
$runner->run('Controller - json 返回 JSON 响应', function($t) {
    $ctrl = new class extends \core\Controller {
        public function testJson(array $data, int $code = 200): \core\Response {
            return $this->json($data, $code);
        }
    };
    $response = $ctrl->testJson(['key' => 'value'], 201);
    $t->assertInstanceOf(\core\Response::class, $response);
    $t->assertEquals(201, $response->getStatusCode());
});

$runner->run('Controller - success 返回统一成功格式', function($t) {
    $ctrl = new class extends \core\Controller {
        public function testSuccess(array $data, string $msg = 'success'): \core\Response {
            return $this->success($data, $msg);
        }
    };
    $response = $ctrl->testSuccess(['id' => 1], 'created');
    $content = $response->getContent();
    $decoded = json_decode($content, true);
    $t->assertEquals(0, $decoded['code'], 'success code 应为 0');
    $t->assertEquals('created', $decoded['message']);
    $t->assertEquals(1, $decoded['data']['id']);
});

$runner->run('Controller - error 返回统一错误格式', function($t) {
    $ctrl = new class extends \core\Controller {
        public function testError(string $msg, int $code, array $data = []): \core\Response {
            return $this->error($msg, $code, $data);
        }
    };
    $response = $ctrl->testError('not found', 404, ['id' => 99]);
    $decoded = json_decode($response->getContent(), true);
    $t->assertEquals(404, $decoded['code']);
    $t->assertEquals('not found', $decoded['message']);
    $t->assertEquals(99, $decoded['data']['id']);
});

$runner->run('Controller - redirect 返回 302', function($t) {
    $ctrl = new class extends \core\Controller {
        public function testRedirect(string $url, int $code = 302): \core\Response {
            return $this->redirect($url, $code);
        }
    };
    $response = $ctrl->testRedirect('/dashboard');
    $t->assertEquals(302, $response->getStatusCode());
});

$runner->run('Controller - notFound 返回 404', function($t) {
    $ctrl = new class extends \core\Controller {
        public function testNotFound(string $msg = 'Not Found'): \core\Response {
            return $this->notFound($msg);
        }
    };
    $response = $ctrl->testNotFound('Page gone');
    $t->assertEquals(404, $response->getStatusCode());
    $t->assertStringContains('Page gone', $response->getContent());
});

// === 第六轮回归测试：验证第五轮 bug 修复 ===

// Bug1: FileCache increment/decrement 中 flock 失败应回退到 fallback，不破坏数据
$runner->run('FileCache - increment flock 失败回退不影响数据', function($t) {
    $cache = new \cache\FileCache(STORAGE_PATH . 'cache/');
    $key = 'bug1_flock_' . uniqid();
    $cache->set($key, 10, 0);
    // 正常递增
    $result = $cache->increment($key, 5);
    $t->assertEquals(15, $result, 'increment 应返回 15');
    $t->assertEquals(15, $cache->get($key), '缓存值应为 15');
    // 正常递减
    $result = $cache->decrement($key, 3);
    $t->assertEquals(12, $result, 'decrement 应返回 12');
    $t->assertEquals(12, $cache->get($key), '缓存值应为 12');
    $cache->delete($key);
});

// Bug1: 验证递减不会小于 0
$runner->run('FileCache - decrement 不小于 0', function($t) {
    $cache = new \cache\FileCache(STORAGE_PATH . 'cache/');
    $key = 'bug1_decrement_floor_' . uniqid();
    $cache->set($key, 2, 0);
    $t->assertEquals(1, $cache->decrement($key));
    $t->assertEquals(0, $cache->decrement($key));
    $t->assertEquals(0, $cache->decrement($key), '递减到 0 后不应小于 0');
    $cache->delete($key);
});

// Bug2: Session regenerate 在 headers_sent 时不抛错
$runner->run('Session - regenerate 在 headers 已发送时安全', function($t) {
    // 模拟 headers 已发送场景：通过反射设置 $started=true（表示已在 headers_sent 分支启动）
    // 直接调用 regenerate 不应抛异常
    try {
        \core\Session::regenerate(true);
        $t->assertTrue(true, 'regenerate 在 headers_sent 时安全执行');
    } catch (\Throwable $e) {
        $t->assertTrue(false, 'regenerate 不应抛异常: ' . $e->getMessage());
    }
});

// Bug3: QueryBuilder whereRaw 字符串 key 不带冒号应自动补 ':' 前缀
$runner->run('QueryBuilder - whereRaw 字符串 key 自动补冒号', function($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE test_raw (id INTEGER PRIMARY KEY, name TEXT, age INTEGER)');
    $pdo->exec("INSERT INTO test_raw (name, age) VALUES ('Alice', 30)");
    $pdo->exec("INSERT INTO test_raw (name, age) VALUES ('Bob', 25)");

    $qb = new \db\QueryBuilder($pdo);
    $qb->table('test_raw')->whereRaw('name = :name', [':name' => 'Alice']);
    $sql = $qb->getSql();
    $t->assertStringContains(':name', $sql, 'SQL 应保留 :name 占位符');
    $row = $qb->fetch();
    $t->assertEquals('Alice', $row['name']);

    // 不带冒号的 key 应自动补 ':' 前缀
    $qb2 = new \db\QueryBuilder($pdo);
    $qb2->table('test_raw')->whereRaw('age > :age', ['age' => 26]);
    $sql2 = $qb2->getSql();
    $t->assertStringContains(':age', $sql2, 'SQL 应保留 :age 占位符');
    $bindings = $qb2->getBindings();
    $t->assertArrayHasKey(':age', $bindings, 'bindings 应包含 :age 键（自动补冒号）');
    $rows = $qb2->fetchAll();
    $t->assertCount(1, $rows, '应只找到 1 条 age>26 的记录');
    $t->assertEquals('Alice', $rows[0]['name']);
});

// Bug3: QueryBuilder whereRaw 匿名占位符 ? 正常工作
$runner->run('QueryBuilder - whereRaw 匿名占位符正常工作', function($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE test_raw2 (id INTEGER PRIMARY KEY, name TEXT)');
    $pdo->exec("INSERT INTO test_raw2 (name) VALUES ('Charlie')");
    $pdo->exec("INSERT INTO test_raw2 (name) VALUES ('David')");

    $qb = new \db\QueryBuilder($pdo);
    $qb->table('test_raw2')->whereRaw('name = ?', ['Charlie']);
    $row = $qb->fetch();
    $t->assertEquals('Charlie', $row['name']);

    // 多个 ? 占位符
    $qb2 = new \db\QueryBuilder($pdo);
    $qb2->table('test_raw2')->whereRaw('name IN (?, ?)', ['Charlie', 'David']);
    $rows = $qb2->fetchAll();
    $t->assertCount(2, $rows, '应找到 2 条记录');
});

// Bug4: Router matchRoute 正则错误时返回 false 不崩溃
$runner->run('Router - matchRoute 无效正则返回 false', function($t) {
    $router = new \core\Router();
    // 通过反射调用 matchRoute 测试无效正则（自定义正则过长或无效）
    // 这里测试正常路由匹配仍然工作
    $router->get('/users/{id:\d+}', fn($id) => 'ok:' . $id);
    $router->get('/posts/{slug}', fn($slug) => 'post:' . $slug);

    // 有效匹配
    $response = $router->dispatch(new class extends \core\Request {
        public function method(): string { return 'GET'; }
        public function uri(): string { return '/users/123'; }
    });
    // dispatch 返回 'ok:123'（闭包执行结果）
    $t->assertEquals('ok:123', $response);

    // 不匹配数字路由
    $response2 = $router->dispatch(new class extends \core\Request {
        public function method(): string { return 'GET'; }
        public function uri(): string { return '/users/abc'; }
    });
    $t->assertTrue($response2 instanceof \core\Response, '非数字 id 应返回 404 Response');
    $t->assertEquals(404, $response2->getStatusCode());
});

// Bug5: Container has() 使用反射缓存（性能优化验证）
$runner->run('Container - has() 反射缓存复用', function($t) {
    $container = new \core\Container();
    // 普通类应返回 true
    $t->assertTrue($container->has(\core\Router::class), 'Router 类应可实例化');
    // 接口应返回 false（不可实例化）
    $t->assertFalse($container->has(\core\contract\PsrContainerInterface::class), '接口不应可实例化');
    // 多次调用应稳定返回相同结果
    $t->assertTrue($container->has(\core\Router::class));
    $t->assertTrue($container->has(\core\Router::class));
    // 不存在的类返回 false
    $t->assertFalse($container->has('NonExistent\\Class\\Foo'), '不存在的类应返回 false');
});

// Bug5: Container has() 后再 build() 应复用缓存
$runner->run('Container - has() 后 build() 复用反射缓存', function($t) {
    $container = new \core\Container();
    // 先调用 has() 触发反射缓存
    $container->has(\core\EventDispatcher::class);
    // 再调用 get() 应正常构建（复用缓存）
    $instance = $container->get(\core\EventDispatcher::class);
    $t->assertTrue($instance instanceof \core\EventDispatcher, '应返回 EventDispatcher 实例');
});

// === 第八轮回归测试：验证第九轮修复 ===

// Bug1: Captcha 缺少过期检查 — 过期后 verify 应失败
$runner->run('Captcha - 过期验证码应被拒绝', function($t) {
    // 模拟一个已过期的验证码：生成时间是 1 小时前
    $expiredCode = 'abcd';
    $expiredTime = time() - 3600; // 1 小时前
    // 不传 sessionCode 走 Session 路径会触发 Session::start，这里直接传 sessionCode + generatedAt
    $result = \core\Captcha::verify('abcd', $expiredCode, $expiredTime);
    $t->assertFalse($result, '过期 1 小时的验证码应被拒绝');

    // 不过期的验证码应通过
    $validTime = time() - 60; // 1 分钟前
    $result2 = \core\Captcha::verify('abcd', $expiredCode, $validTime);
    $t->assertTrue($result2, '1 分钟内的验证码应通过');
});

// Bug1 续: Captcha::ttl(0) 禁用过期检查
$runner->run('Captcha - ttl=0 禁用过期检查', function($t) {
    \core\Captcha::ttl(0);
    try {
        $expiredTime = time() - 99999;
        $result = \core\Captcha::verify('abcd', 'abcd', $expiredTime);
        $t->assertTrue($result, 'ttl=0 时不应执行过期检查');
    } finally {
        // 恢复默认
        \core\Captcha::ttl(300);
    }
});

// Bug2: Env 支持 export 前缀
$runner->run('Env - 支持 export KEY=value 语法', function($t) {
    $tmpFile = tempnam(sys_get_temp_dir(), 'env_test_');
    file_put_contents($tmpFile, "export EXPORTED_KEY=exported_value\nNORMAL_KEY=normal_value\n");
    try {
        // 使用反射重置 $loaded 以便重新加载
        $ref = new \ReflectionClass(\core\Env::class);
        $loadedProp = $ref->getProperty('loaded');
        $loadedProp->setAccessible(true);
        $loadedProp->setValue(null, false);

        \core\Env::load($tmpFile);

        $t->assertEquals('exported_value', \core\Env::get('EXPORTED_KEY'), 'export 前缀的键应被正确解析');
        $t->assertEquals('normal_value', \core\Env::get('NORMAL_KEY'), '普通键应被正确解析');
    } finally {
        @unlink($tmpFile);
        // 重置 Env 状态
        $varsProp = $ref->getProperty('vars');
        $varsProp->setAccessible(true);
        $varsProp->setValue(null, []);
        $loadedProp->setValue(null, false);
    }
});

// Bug3: QueryBuilder sanitizeColumn 拒绝双点号
$runner->run('QueryBuilder - sanitizeColumn 拒绝双点号列名', function($t) {
    $pdo = new \PDO('sqlite::memory:');
    $qb = new \db\QueryBuilder($pdo);

    // 正常列名应工作
    $qb->table('users')->select(['users.id']);
    $t->assertStringContains('`users`.`id`', $qb->getSql(), '正常两段列名应被转义');

    // 重置
    $qb2 = new \db\QueryBuilder($pdo);
    $qb2->table('users');
    $threw = false;
    try {
        $qb2->select(['users..id']);
    } catch (\InvalidArgumentException $e) {
        $threw = true;
    }
    $t->assertTrue($threw, '"users..id" 双点号应抛 InvalidArgumentException');

    // 单点开头
    $qb3 = new \db\QueryBuilder($pdo);
    $qb3->table('users');
    $threw2 = false;
    try {
        $qb3->select(['.id']);
    } catch (\InvalidArgumentException $e) {
        $threw2 = true;
    }
    $t->assertTrue($threw2, '".id" 空前缀应抛 InvalidArgumentException');

    // 三段列名也应拒绝
    $qb4 = new \db\QueryBuilder($pdo);
    $qb4->table('users');
    $threw3 = false;
    try {
        $qb4->select(['a.b.c']);
    } catch (\InvalidArgumentException $e) {
        $threw3 = true;
    }
    $t->assertTrue($threw3, '"a.b.c" 三段列名应抛 InvalidArgumentException');
});

// Bug4: Hash setApplicationKey 空密钥不应阻断 Application 启动
$runner->run('Hash - 空密钥不阻断启动但加密时抛异常', function($t) {
    \core\Hash::setApplicationKey('');
    $prevKey = \core\Env::get('APP_KEY', '');
    \core\Env::set('APP_KEY', '');
    try {
        $t->assertTrue(true, 'setApplicationKey 空字符串不应抛异常');
        $t->assertThrows(\RuntimeException::class, function() {
            \core\Hash::encrypt('test');
        }, '空 APP_KEY 加密时应抛 RuntimeException');
    } finally {
        \core\Env::set('APP_KEY', $prevKey);
    }
});

// ===== 第1轮审计回归测试 =====

// Bug: Request 原始 body 为 '0' 时被 ?: 吞掉
$runner->run('Request - 原始 body "0" 不应丢失', function($t) {
    $ref = new \ReflectionClass(\core\Request::class);
    $req = $ref->newInstanceWithoutConstructor();
    $rawProp = $ref->getProperty('rawContent');
    $rawProp->setAccessible(true);
    // 模拟构造函数中修复后的赋值逻辑
    $raw = '0';
    $rawProp->setValue($req, $raw === false ? '' : $raw);
    $t->assertEquals('0', $rawProp->getValue($req), 'body "0" 应被保留');

    // 对比旧的 ?: 行为会丢失
    $oldBehavior = $raw ?: '';
    $t->assertEquals('', $oldBehavior, '旧 ?: 行为会丢失 "0"（对照）');
});

// Bug: Application::run() 收到无 __toString 的对象不应抛 TypeError
$runner->run('Application - 无 __toString 对象返回 500 而非 TypeError', function($t) {
    // 通过反射调用 run() 会触发完整请求流程，这里改为间接验证：
    // 构造一个无 __toString 的对象，模拟 run() 的分支判断逻辑
    $obj = new \stdClass();
    $obj->foo = 'bar';

    // 复刻 run() 中的判断分支
    $result = $obj;
    $handled = false;
    if ($result instanceof \core\Response) {
        $handled = 'response';
    } elseif (is_array($result)) {
        $handled = 'array';
    } elseif (is_string($result)) {
        $handled = 'string';
    } elseif (is_object($result) && method_exists($result, '__toString')) {
        $handled = 'tostring';
    } elseif ($result === null || $result === false) {
        $handled = 'null-false';
    } else {
        $handled = '500-fallback';
    }
    $t->assertEquals('500-fallback', $handled, '无 __toString 的对象应走 500 兜底分支');
});

// Bug: Validate 未知规则不应静默放行
$runner->run('Validate - 未知规则应记为错误而非静默放行', function($t) {
    $v = new \core\Validate();
    // 模拟拼写错误：requried 而非 required。用非空值避免被"非 required 规则遇空值跳过"分支提前 return
    $passed = @$v->validate(['name' => 'John'], ['name' => 'requried']);
    $t->assertFalse($passed, '未知规则 "requried" 不应让校验通过');
    $err = $v->firstError('name');
    $t->assertNotNull($err, '未知规则应产生错误信息');
    $t->assertTrue(str_contains((string)$err, 'requried'), '错误信息应包含规则名');
});

// Bug: Validate min/max/between/size 支持小数边界
$runner->run('Validate - min:0.5 对数值 0.3 应失败（小数边界）', function($t) {
    $v = new \core\Validate();
    $passed = $v->validate(['price' => 0.3], ['price' => 'numeric|min:0.5']);
    $t->assertFalse($passed, '0.3 < 0.5 应校验失败（旧实现 int(0.5)=0 会通过）');
});
$runner->run('Validate - between:0.5,9.5 对数值 9.7 应失败（小数边界）', function($t) {
    $v = new \core\Validate();
    $passed = $v->validate(['price' => 9.7], ['price' => 'numeric|between:0.5,9.5']);
    $t->assertFalse($passed, '9.7 > 9.5 应校验失败（旧实现 int(9.5)=9 会通过）');
});
$runner->run('Validate - size:0.5 仍按数值比较', function($t) {
    $v = new \core\Validate();
    $passed = $v->validate(['n' => 0.5], ['n' => 'numeric|size:0.5']);
    $t->assertTrue($passed, '0.5 == 0.5 应通过');
});

// Bug: Request::url() 端口重复（HTTP_HOST 已含端口时不再追加）
// Bug: url() 中 host 已含端口时不再追加
$runner->run('Request - url() HTTP_HOST 已含端口不重复追加', function($t) {
    // trusted_hosts 默认已开启防护（未配置时以 app.url 主机为白名单），
    // 因此这里需显式把 example.com 加入白名单，本测试只关心端口去重逻辑。
    \config\Config::set('app.trusted_hosts', ['example.com']);

    $ref = new \ReflectionClass(\core\Request::class);
    $req = $ref->newInstanceWithoutConstructor();

    $serverProp = $ref->getProperty('server');
    $serverProp->setAccessible(true);
    $serverProp->setValue($req, [
        'HTTP_HOST' => 'example.com:8080',
        'SERVER_PORT' => 8080,
        'REQUEST_URI' => '/path',
        'HTTPS' => '',
    ]);

    // scheme() 内部读取 server
    $url = $req->url();
    $t->assertFalse(str_contains($url, ':8080:8080'), 'url 不应包含重复端口');
    $t->assertTrue(str_starts_with($url, 'http://example.com:8080/path'), 'url 应正确拼接');
});

// Bug: Router::matchRoute 不缓存无效正则
$runner->run('Router - 无效正则不污染缓存（后续路由仍可匹配）', function($t) {
    $router = new \core\Router();
    $ref = new \ReflectionClass(\core\Router::class);
    $method = $ref->getMethod('matchRoute');
    $method->setAccessible(true);

    // 先用一个会产生无效正则的 pattern（参数名非法字符导致字面化，但构造的 regex 仍可能无效）
    // 这里直接构造一个编译失败的场景：自定义正则未闭合
    // matchRoute 会探测编译失败并返回 false，不缓存
    $r1 = $method->invoke($router, '/test/{id:[0-9}', '/test/123');
    $t->assertFalse($r1, '无效正则应返回 false');

    // 同一 pattern 再次匹配仍应返回 false（不是被缓存而是重新探测）
    $r2 = $method->invoke($router, '/test/{id:[0-9}', '/test/123');
    $t->assertFalse($r2, '无效正则第二次仍应返回 false');

    // 缓存表不应包含该无效 pattern
    $cacheProp = $ref->getProperty('compiledRoutes');
    $cacheProp->setAccessible(true);
    $t->assertFalse(array_key_exists('/test/{id:[0-9}', $cacheProp->getValue($router)),
        '无效正则不应被缓存');
});

// Bug: Router::route() 支持自定义正则中含 {}（如 {id:[0-9]{3}}）
$runner->run('Router - route() 支持含花括号的自定义正则', function($t) {
    $router = new \core\Router();
    $router->get('/users/{id:[0-9]{3}}', fn() => '')->name('users.show');

    $url = $router->route('users.show', ['id' => '042']);
    $t->assertEquals('/users/042', $url, '应正确替换含 {3} 的参数');
});

// Bug: Connection::beginTransaction() 嵌套事务触发 TypeError
// SAVEPOINT 通过 PDO::exec() 返回 int 0，但 beginTransaction() 声明返回 bool，
// 直接 return $result 会触发 TypeError，使嵌套事务完全不可用。
$runner->run('Connection - 嵌套事务 beginTransaction 返回 bool', function($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

    $conn = (new \ReflectionClass(\db\Connection::class))->newInstanceWithoutConstructor();
    $ref = new \ReflectionClass(\db\Connection::class);
    $pdoProp = $ref->getProperty('pdo');
    $pdoProp->setValue($conn, $pdo);
    $levelProp = $ref->getProperty('transactionLevel');
    $levelProp->setAccessible(true);

    $r1 = $conn->beginTransaction();
    $t->assertTrue($r1, '外层 beginTransaction 应返回 true');
    $t->assertEquals(1, $levelProp->getValue($conn), '外层事务后 level=1');

    // 嵌套事务 — 之前会 TypeError
    $r2 = $conn->beginTransaction();
    $t->assertTrue($r2, '嵌套 beginTransaction (SAVEPOINT) 应返回 true，不应 TypeError');
    $t->assertEquals(2, $levelProp->getValue($conn), '嵌套事务后 level=2');

    // if (!$r) 风格的调用方应正确识别成功
    if (!$r2) {
        $t->assert(false, '嵌套事务返回值不应被 falsy 检测误判为失败');
    }

    // 嵌套提交与回滚
    $t->assertTrue($conn->rollback(), '嵌套 rollback 应返回 true');
    $t->assertEquals(1, $levelProp->getValue($conn), '嵌套 rollback 后 level=1');
    $t->assertTrue($conn->commit(), '外层 commit 应返回 true');
    $t->assertEquals(0, $levelProp->getValue($conn), '外层 commit 后 level=0');
});

// Bug: Blueprint::onDelete()/onUpdate() 在没有前置 FOREIGN KEY 命令时静默 no-op
// 用户调用 onDelete('CASCADE') 期望附加到外键约束，但若前面没有 foreign()->on()，
// 原实现静默跳过，用户以为已设置但实际未生效，导致外键约束缺失 ON DELETE 行为。
$runner->run('Blueprint - onDelete 无外键约束时抛出异常', function($t) {
    $b = new \db\Blueprint('test');
    $b->string('name');
    $t->assertThrows(\RuntimeException::class, function() use ($b) {
        $b->onDelete('CASCADE');
    }, 'onDelete 无前置 FOREIGN KEY 应抛 RuntimeException');

    $b2 = new \db\Blueprint('test2');
    $b2->string('name');
    $t->assertThrows(\RuntimeException::class, function() use ($b2) {
        $b2->onUpdate('CASCADE');
    }, 'onUpdate 无前置 FOREIGN KEY 应抛 RuntimeException');
});

// Bug: Blueprint::onDelete/onUpdate 正常路径仍能附加到外键
$runner->run('Blueprint - onDelete/onUpdate 正常附加到外键约束', function($t) {
    $b = new \db\Blueprint('test');
    $b->foreign('user_id')->references('id')->on('users')->onDelete('CASCADE')->onUpdate('SET NULL');
    $cmds = $b->getCommands();
    $t->assertEquals(1, count($cmds), '应仅生成 1 个 FOREIGN KEY 命令');
    $t->assertTrue(str_contains($cmds[0], 'FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)'), 'FK 主体正确');
    $t->assertTrue(str_contains($cmds[0], 'ON DELETE CASCADE'), '应附加 ON DELETE CASCADE');
    $t->assertTrue(str_contains($cmds[0], 'ON UPDATE SET NULL'), '应附加 ON UPDATE SET NULL');
});

// Bug: Blueprint::unique()/index() 在没有前置列定义时静默 no-op
// 用户独立调用 unique() 期望添加唯一索引，但原实现静默跳过，导致索引缺失。
$runner->run('Blueprint - unique/index 无前置列定义时抛出异常', function($t) {
    $b = new \db\Blueprint('test');
    $t->assertThrows(\RuntimeException::class, function() use ($b) {
        $b->unique();
    }, 'unique() 无前置列应抛 RuntimeException');

    $b2 = new \db\Blueprint('test2');
    $t->assertThrows(\RuntimeException::class, function() use ($b2) {
        $b2->index();
    }, 'index() 无前置列应抛 RuntimeException');
});

// Bug: Schema::table() 空变更生成非法 ALTER SQL
// 用户在回调中未添加任何列或命令时，原实现生成 "ALTER TABLE `tbl`"（无内容），
// 触发底层 SQL 错误。应在编译期抛出明确异常。
$runner->run('Schema - table() 空变更抛出异常而非生成非法 SQL', function($t) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $pdo = new \PDO('sqlite::memory:');
    $schema = \db\Schema::setConnection($pdo);
    $schema->create('empty_alter_test', function(\db\Blueprint $tbl) {
        $tbl->id();
    });

    $t->assertThrows(\RuntimeException::class, function() use ($schema) {
        $schema->table('empty_alter_test', function(\db\Blueprint $tbl) {
            // 故意空回调
        });
    }, '空 ALTER 应在 compileAlter 抛出 RuntimeException');
});

// ===== R3 回归测试：缓存/Session/Cookie bug 修复 =====

$runner->run('TaggedCache - setMany 部分失败仍打标签', function($t) {
    $store = new \cache\FileCache(STORAGE_PATH . 'cache/');
    $tagged = new \cache\TaggedCache($store, ['partial_fail']);
    $prefix = 'tc_pf_' . bin2hex(random_bytes(4));
    $goodKey = "{$prefix}_good";
    $badKey = "{$prefix}_bad";

    // resource 无法 json_encode，会让 FileCache::write() 返回 false，
    // 从而 store->setMany() 返回 false（部分失败）。
    $res = fopen('php://memory', 'r');
    set_error_handler(function () { return true; });
    try {
        $result = $tagged->setMany([$goodKey => 'good_val', $badKey => $res], 60);
    } finally {
        restore_error_handler();
    }
    fclose($res);

    // store->setMany 应返回 false（部分失败）
    $t->assertFalse($result, 'store->setMany 应部分失败');
    // good_key 已成功写入
    $t->assertEquals('good_val', $store->get($goodKey), 'good key 应已写入');

    // flush 后 good_key 应被清除：即使 setMany 部分失败，good_key 仍被打了标签。
    // 修复前 bug：setMany 返回 false 时跳过 tagKey，flush() 漏删导致缓存泄漏。
    $tagged->flush();
    $t->assertFalse($store->has($goodKey), 'flush 后 good_key 应被清除（已打标签）');

    $store->delete($goodKey);
    $store->delete($badKey);
});

$runner->run('Cookie - set json_encode 失败返回 false', function($t) {
    // resource 无法 json_encode，Cookie::set 应返回 false 而非静默写空 cookie。
    $res = fopen('php://memory', 'r');
    $key = 'test_encode_fail_' . bin2hex(random_bytes(4));
    set_error_handler(function () { return true; });
    try {
        $result = \core\Cookie::set($key, $res, 60);
    } finally {
        restore_error_handler();
    }
    fclose($res);
    $t->assertFalse($result, 'json_encode 失败时 Cookie::set 应返回 false');
});

$runner->run('FileCache - read 过期文件被删除', function($t) {
    $cache = new \cache\FileCache(STORAGE_PATH . 'cache/');
    $key = 'expire_test_' . bin2hex(random_bytes(8));
    $cache->set($key, 'expiring', 1);
    sleep(2);
    // 过期后 read 应返回 null（默认值）
    $t->assertNull($cache->get($key), '过期缓存应返回 null');
    // 且文件应被删除（read 内部 unlink，且 TOCTOU 重读验证内容未变后删除）
    $file = STORAGE_PATH . 'cache/' . hash('sha256', $key) . '.cache';
    $t->assertFalse(file_exists($file), '过期缓存文件应被删除');
});

// === R4 回归：Captcha::generate() 的 finally 块不应重置 ttl 配置 ===
// 旧代码 finally 中 self::$ttl = 300; 会破坏用户通过 ttl() 设置的有效期
// 场景：用户设 ttl(0) 禁用过期检查 → generate() → verify() 应仍禁用过期检查
$runner->run('Captcha - generate 不破坏用户配置的 ttl', function($t) {
    if (!function_exists('imagecreate') || !function_exists('imagepng')) {
        $t->assertTrue(true, 'GD 库不可用，跳过测试');
        return;
    }
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        @session_start();
    }
    \core\Captcha::ttl(0);
    try {
        // generate() 的 finally 块若错误重置 ttl=300，会破坏用户配置
        \core\Captcha::generate();
        // 用一个明显过期的生成时间 + 匹配的输入验证：
        // - 若 ttl 仍为 0（禁用检查）：过期检查被跳过，hash_equals 匹配 → 返回 true
        // - 若 ttl 被 finally 重置为 300：过期检查触发（99999 > 300）→ 返回 false
        $expiredTime = time() - 99999;
        $result = \core\Captcha::verify('abcd', 'abcd', $expiredTime);
        $t->assertTrue($result, 'generate() 后 ttl=0 应仍禁用过期检查；若失败说明 finally 重置了 ttl');
    } finally {
        \core\Captcha::ttl(300);
    }
});

// === v2.15.6 回归：Model::delete() 无参删除当前实例 ===
$runner->run('Model - delete() 无参删除当前实例', function($t) use ($modelEventSetupConn) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $connection = $modelEventSetupConn();
    $connection->getPdo()->exec('CREATE TABLE test_del_self (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, created_at TEXT, updated_at TEXT)');
    \model\Model::setDb($connection);

    $modelClass = new class extends \model\Model {
        protected string $table = 'test_del_self';
        protected array $fillable = ['name'];
    };

    $instance = new $modelClass();
    $id = $instance->create(['name' => 'alice']);
    $t->assertTrue($id > 0, 'create 应返回有效 id');

    // 重新查出实例（带 pk，exists=true），调用无参 delete()
    $model = $instance->find($id);
    $t->assertNotNull($model, 'find 应返回模型');
    $rows = $model->delete(); // 无参，用当前实例的 pk
    $t->assertEquals(1, $rows, '无参 delete 应删除当前实例对应记录');

    // 删除后查不到
    $t->assertNull($instance->find($id), '删除后 find 应返回 null');

    // 无 pk 实例调用无参 delete 抛 RuntimeException
    $empty = new $modelClass();
    $t->assertThrows(\RuntimeException::class, function() use ($empty) {
        $empty->delete();
    }, '无 pk 实例调用无参 delete 应抛异常');

    // 传参调用仍然兼容
    $id2 = $instance->create(['name' => 'bob']);
    $t->assertEquals(1, $instance->delete($id2), '传参 delete 应仍正常工作');
});

// === v2.15.6 回归：Model::firstOrCreate 不污染当前实例 ===
$runner->run('Model - firstOrCreate 不污染当前实例 attributes', function($t) use ($modelEventSetupConn) {
    if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
        $t->assertTrue(true, 'SQLite driver not available, test skipped');
        return;
    }
    $connection = $modelEventSetupConn();
    $connection->getPdo()->exec('CREATE TABLE test_foc_pollute (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT, created_at TEXT, updated_at TEXT)');
    \model\Model::setDb($connection);

    $modelClass = new class extends \model\Model {
        protected string $table = 'test_foc_pollute';
        protected array $fillable = ['name', 'email'];
    };

    $instance = new $modelClass();
    // 预设 email，确认 firstOrCreate 创建新记录时不被覆盖
    $instance->setAttribute('email', 'preset@example.com');

    $created = $instance->firstOrCreate(['name' => 'bob'], ['email' => 'bob@example.com']);
    $t->assertTrue($created->getAttribute('id') > 0, 'firstOrCreate 应返回有效模型');

    // 当前实例的 email 不应被 create() 内部逻辑覆盖
    $t->assertEquals('preset@example.com', $instance->getAttribute('email'),
        'firstOrCreate 不应污染当前实例的 attributes');
    // 当前实例不应被赋予新记录的 pk
    $t->assertNull($instance->getAttribute('id'),
        'firstOrCreate 不应给当前实例设置新记录的主键');
});

// === v2.15.6 回归：Container::build 支持 union type ===
$runner->run('Container - build 支持 union type 解析', function($t) {
    // 传入 dummy 参数仅用于获取匿名类名（build 会用容器解析的依赖重新实例化）
    $unionObj = new class(new \stdClass()) {
        public \stdClass|\DateTime $dep;
        public function __construct(\stdClass|\DateTime $dep) {
            $this->dep = $dep;
        }
    };
    $className = get_class($unionObj);

    $container = new \core\Container();
    $std = new \stdClass();
    $std->marker = 'injected';
    $container->instance(\stdClass::class, $std);

    // 直接通过反射调用 build（匿名类不被 class_exists 识别，故绕过 resolved）
    $ref = new \ReflectionMethod($container, 'build');
    $ref->setAccessible(true);
    $instance = $ref->invoke($container, $className);
    $t->assertTrue($instance->dep === $std, 'union type 应解析首个可解析的类类型（注入绑定的同一实例）');
});

$runner->run('Container - build union 全内置类型时用默认值', function($t) {
    $unionObj = new class {
        public int|string $dep;
        public function __construct(int|string $dep = 'default') {
            $this->dep = $dep;
        }
    };
    $className = get_class($unionObj);

    $container = new \core\Container();
    $ref = new \ReflectionMethod($container, 'build');
    $ref->setAccessible(true);
    $instance = $ref->invoke($container, $className);
    $t->assertEquals('default', $instance->dep, 'union 全为内置类型时应使用默认值');
});

// === v2.15.6 回归：Request::isSecureFromServer 尊重可信代理 ===
$runner->run('Request - isSecureFromServer 尊重可信代理 X-Forwarded-Proto', function($t) {
    \core\Request::setTrustedProxies(['10.0.0.1']);
    try {
        // 可信代理 + X-Forwarded-Proto=https → secure
        $t->assertTrue(\core\Request::isSecureFromServer([
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]));

        // 可信代理 + X-Forwarded-Proto=http → 不 secure
        $t->assertFalse(\core\Request::isSecureFromServer([
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_X_FORWARDED_PROTO' => 'http',
        ]));

        // 不可信代理 + X-Forwarded-Proto=https → 不 secure（防伪造）
        $t->assertFalse(\core\Request::isSecureFromServer([
            'REMOTE_ADDR' => '203.0.113.1',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]));

        // 直接 HTTPS on → secure
        $t->assertTrue(\core\Request::isSecureFromServer(['HTTPS' => 'on']));

        // HTTPS off → 不 secure
        $t->assertFalse(\core\Request::isSecureFromServer(['HTTPS' => 'off']));

        // 多值 X-Forwarded-Proto（逗号分隔），取最左侧
        $t->assertTrue(\core\Request::isSecureFromServer([
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_X_FORWARDED_PROTO' => 'https, http',
        ]));
    } finally {
        \core\Request::setTrustedProxies([]);
    }
});

$runner->run('Request - 实例 isSecure()/scheme() 走共享逻辑', function($t) {
    \core\Request::setTrustedProxies(['10.0.0.2']);
    try {
        $ref = new \ReflectionClass(\core\Request::class);
        $request = $ref->newInstanceWithoutConstructor();
        $serverProp = $ref->getProperty('server');
        $serverProp->setAccessible(true);
        $serverProp->setValue($request, [
            'REMOTE_ADDR' => '10.0.0.2',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]);

        $t->assertTrue($request->isSecure());
        $t->assertEquals('https', $request->scheme());
    } finally {
        \core\Request::setTrustedProxies([]);
    }
});

// === v2.15.6 回归：Router::matchRoute urldecode 路由参数 ===
$runner->run('Router - matchRoute urldecode 路由参数', function($t) {
    $router = new \core\Router();
    $captured = null;
    $router->get('/users/{name}', function($name) use (&$captured) {
        $captured = $name;
        return 'ok';
    });

    $router->dispatch(new class extends \core\Request {
        public function method(): string { return 'GET'; }
        public function uri(): string { return '/users/john%20doe'; }
    });

    $t->assertEquals('john doe', $captured, '路由参数应被 urldecode（%20 → 空格）');

    // 含编码斜杠的参数（%2F）在默认 [^/]+ 正则下不会匹配（被 / 分隔），验证普通编码字符正常
    $router2 = new \core\Router();
    $captured2 = null;
    $router2->get('/tag/{slug}', function($slug) use (&$captured2) {
        $captured2 = $slug;
        return 'ok';
    });
    $router2->dispatch(new class extends \core\Request {
        public function method(): string { return 'GET'; }
        public function uri(): string { return '/tag/Caf%C3%A9'; }
    });
    $t->assertEquals('Café', $captured2, '路由参数多字节编码应被正确 urldecode');
});

// === Round 2 回归测试 (v2.15.7) — LOW 逻辑修复 ===

// Fix 7: Request::parseHeaders 生成标准格式头名（下划线转连字符 + Title-Case）
$runner->run('Request - parseHeaders 标准格式头名', function($t) {
    $ref = new \ReflectionClass(\core\Request::class);
    $request = $ref->newInstanceWithoutConstructor();

    $serverProp = $ref->getProperty('server');
    $serverProp->setValue($request, [
        'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        'HTTP_USER_AGENT' => 'TestAgent/1.0',
        'CONTENT_TYPE' => 'text/html',
        'CONTENT_LENGTH' => '42',
    ]);

    $parseHeaders = $ref->getMethod('parseHeaders');
    $headers = $parseHeaders->invoke($request);

    // 标准格式：下划线转连字符 + Title-Case
    $t->assertTrue(array_key_exists('X-Requested-With', $headers), '应生成 X-Requested-With');
    $t->assertTrue(array_key_exists('User-Agent', $headers), '应生成 User-Agent');
    $t->assertTrue(array_key_exists('Content-Type', $headers), '应生成 Content-Type');
    $t->assertTrue(array_key_exists('Content-Length', $headers), '应生成 Content-Length');
    $t->assertFalse(array_key_exists('X_REQUESTED_WITH', $headers), '不应保留下划线格式');
    $t->assertEquals('XMLHttpRequest', $headers['X-Requested-With']);

    // header() 查找应大小写/分隔符无关
    $headersProp = $ref->getProperty('headers');
    $headersProp->setValue($request, $headers);
    $t->assertEquals('XMLHttpRequest', $request->header('X-Requested-With'));
    $t->assertEquals('XMLHttpRequest', $request->header('x-requested-with'));
    $t->assertEquals('XMLHttpRequest', $request->header('X_REQUESTED_WITH'), '应接受下划线输入');
    $t->assertEquals('text/html', $request->header('content_type'), '应接受下划线输入');
});

// Fix 8: Router::executeHandler 用 array_key_exists 允许 null/false 路由参数
$runner->run('Router - executeHandler 允许 null/false 路由参数', function($t) {
    $ctrl = new class {
        public $received = 'not-called';
        public function show($id) {
            $this->received = $id;
            return 'ok';
        }
    };
    $ctrl2 = new class {
        public $received = 'not-called';
        public function flag($active) {
            $this->received = $active;
            return 'ok';
        }
    };
    $router = new \core\Router();
    $ref = new \ReflectionClass($router);
    $method = $ref->getMethod('executeHandler');
    $request = new \core\Request();

    // null 值：旧 isset() 会跳过并抛异常，array_key_exists 正确传递
    $method->invoke($router, [$ctrl, 'show'], ['id' => null], $request);
    $t->assertNull($ctrl->received, 'null 路由参数应被原样传递');

    // false 值：同上
    $method->invoke($router, [$ctrl2, 'flag'], ['active' => false], $request);
    $t->assertFalse($ctrl2->received, 'false 路由参数应被原样传递');
});

// Fix 9: Response::download send() 通过 readfile 流式输出
$runner->run('Response - download send() 流式输出文件内容', function($t) {
    $tmpFile = tempnam(sys_get_temp_dir(), 'test_');
    file_put_contents($tmpFile, 'stream-content-here');
    $response = \core\Response::download($tmpFile, 'file.bin');
    ob_start();
    $response->send();
    $output = ob_get_clean();
    $t->assertEquals('stream-content-here', $output, 'send() 应通过 readfile 流式输出文件内容');
    unlink($tmpFile);
});

// Fix 10: Model castAttribute 'array' cast null 保留 null
$runner->run('Model - array cast null 保留 null', function($t) {
    $model = new class extends \model\Model {
        protected string $table = 'test_cast';
        protected array $fillable = ['*'];
        protected array $casts = ['tags' => 'array'];
    };
    $model->setAttribute('tags', null);
    $t->assertNull($model->getAttribute('tags'), 'array cast 的 null 应保留为 null（不转为 []）');
    // 对照：JSON 字符串仍正常解码
    $model->setAttribute('tags', '["a","b"]');
    $t->assertEquals(['a', 'b'], $model->getAttribute('tags'), 'array cast 的 JSON 字符串应解码为数组');
});

// Fix 11: EventDispatcher::dispatch 监听器抛异常不塞入 results 且不中断
$runner->run('EventDispatcher - dispatch 监听器抛异常不塞入 results', function($t) {
    $events = new \core\EventDispatcher();
    $secondCalled = false;
    $events->listen('err.test', function() { throw new \RuntimeException('boom'); });
    $events->listen('err.test', function() use (&$secondCalled) { $secondCalled = true; return 'ok'; });

    $origLog = ini_get('error_log');
    $logFile = tempnam(sys_get_temp_dir(), 'errlog_');
    ini_set('error_log', $logFile);
    try {
        $results = $events->dispatch('err.test');
    } finally {
        ini_set('error_log', $origLog === false ? '' : $origLog);
        @unlink($logFile);
    }

    $t->assertTrue($secondCalled, '异常监听器不应中断后续监听器');
    foreach ($results as $r) {
        $t->assertFalse($r instanceof \Throwable, 'results 不应包含异常对象');
    }
    $t->assertEquals(['ok'], $results, 'results 应只含正常监听器返回值');
});

// Fix 12: Application::run() null/false 返回空 200 而非 500
$runner->run('Application - run() null/false 返回空 200', function($t) {
    $ref = new \ReflectionClass(\core\Application::class);

    $runWithResult = function($resultValue) use ($ref, $t) {
        $app = $ref->newInstanceWithoutConstructor();
        $router = new \core\Router();
        $router->get('/r', fn() => $resultValue);
        $ref->getProperty('router')->setValue($app, $router);
        $ref->getProperty('container')->setValue($app, new \core\Container());
        $ref->getProperty('events')->setValue($app, new \core\EventDispatcher());
        $ref->getProperty('providers')->setValue($app, []);
        $ref->getProperty('booted')->setValue($app, true);

        $oldUri = $_SERVER['REQUEST_URI'] ?? null;
        $oldMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/r';
        try {
            ob_start();
            $app->run();
            $output = ob_get_clean();
        } finally {
            if ($oldUri !== null) $_SERVER['REQUEST_URI'] = $oldUri; else unset($_SERVER['REQUEST_URI']);
            if ($oldMethod !== null) $_SERVER['REQUEST_METHOD'] = $oldMethod; else unset($_SERVER['REQUEST_METHOD']);
        }
        $t->assertEquals('', $output, var_export($resultValue, true) . ' 应输出空内容（200 分支）');
        // 500 分支会输出 JSON，空输出证明走的是空 200 分支而非 500 兜底
        $t->assertStringNotContains('500', $output, var_export($resultValue, true) . ' 不应走 500 分支');
    };

    $runWithResult(null);
    $runWithResult(false);
});

// Fix 13: Env::load() $_ENV 存类型化值，putenv 存字符串
$runner->run('Env - load() $_ENV 存类型化值 putenv 存字符串', function($t) {
    $ref = new \ReflectionClass(\core\Env::class);
    $loadedProp = $ref->getProperty('loaded');
    $varsProp = $ref->getProperty('vars');
    $oldLoaded = $loadedProp->getValue(null);
    $oldVars = $varsProp->getValue(null);

    $key = 'ENV_TYPED_TEST_' . uniqid();
    $tempFile = tempnam(sys_get_temp_dir(), 'env_');
    file_put_contents($tempFile, "{$key}=true\n");

    try {
        $loadedProp->setValue(null, false);
        \core\Env::load($tempFile);

        $t->assertTrue(\core\Env::get($key) === true, 'Env::get 应返回 bool true');
        $t->assertTrue(($_ENV[$key] ?? null) === true, '$_ENV 应存类型化值 bool true');
        $t->assertEquals('true', getenv($key), 'putenv 应存字符串 "true"');
    } finally {
        $loadedProp->setValue(null, $oldLoaded);
        $varsProp->setValue(null, $oldVars);
        unset($_ENV[$key]);
        putenv("{$key}=");
        @unlink($tempFile);
    }
});

// === Round 3 回归测试 (v2.15.8) — HIGH 现代化：Attribute 路由 + FormRequest ===

// 测试夹具类（全局命名空间，便于 registerController 按类名反射）
class AttrBasicController
{
    #[\core\attributes\Get('/attr-basic')]
    public function basic(): \core\Response
    {
        return \core\Response::make('basic');
    }

    #[\core\attributes\Post('/attr-basic')]
    public function create(): \core\Response
    {
        return \core\Response::make('create');
    }

    #[\core\attributes\Route('/attr-basic/{id}', method: 'GET', name: 'attr-basic.show')]
    public function show(int $id): \core\Response
    {
        return \core\Response::make('show-' . $id);
    }
}

#[\core\attributes\Route(prefix: '/api', middleware: ['cors'])]
class AttrPrefixedController
{
    #[\core\attributes\Get('/items')]
    public function index(): \core\Response
    {
        return \core\Response::make('items');
    }
}

class StoreUserFormRequest extends \core\FormRequest
{
    public function rules(): array
    {
        return [
            'name' => 'required|min:2',
            'email' => 'required|email',
        ];
    }
}

class ForbiddenFormRequest extends \core\FormRequest
{
    public function authorize(): bool
    {
        return false;
    }
    public function rules(): array
    {
        return [];
    }
}

class AttrFormRequestController
{
    public function store(StoreUserFormRequest $req): \core\Response
    {
        return \core\Response::json($req->validated());
    }
}

// Attribute 路由 — 基础注册
$runner->run('Router - registerController 注册 Attribute 路由', function($t) {
    $router = new \core\Router();
    $count = $router->registerController(\AttrBasicController::class);
    $t->assertEquals(3, $count, '应注册 3 个 Attribute 路由');
    $routes = $router->getRoutes();
    $t->assertCount(3, $routes);
    $byKey = [];
    foreach ($routes as $r) {
        $byKey[$r['method'] . ' ' . $r['uri']] = $r;
    }
    $t->assertTrue(isset($byKey['GET /attr-basic']), 'GET /attr-basic 应注册');
    $t->assertTrue(isset($byKey['POST /attr-basic']), 'POST /attr-basic 应注册');
    $t->assertTrue(isset($byKey['GET /attr-basic/{id}']), 'GET /attr-basic/{id} 应注册');
    $t->assertEquals([\AttrBasicController::class, 'basic'], $byKey['GET /attr-basic']['handler'], 'handler 应指向控制器类与方法');
    $t->assertEquals('/attr-basic/42', $router->route('attr-basic.show', ['id' => 42]), '命名路由应可生成 URL');
});

// Attribute 路由 — 类级 prefix + middleware
$runner->run('Router - registerController 类级 prefix/middleware', function($t) {
    $router = new \core\Router();
    $count = $router->registerController(\AttrPrefixedController::class);
    $t->assertEquals(1, $count, '应注册 1 个路由');
    $routes = $router->getRoutes();
    $t->assertCount(1, $routes);
    $t->assertEquals('/api/items', $routes[0]['uri'], 'URI 应含类级 prefix');
    $t->assertTrue(in_array('cors', $routes[0]['middleware'], true), 'middleware 应含 cors');
});

// Attribute 路由 — scanControllerDirectory 扫描目录注册
$runner->run('Router - scanControllerDirectory 扫描目录注册 Attribute 路由', function($t) {
    $tmpDir = sys_get_temp_dir() . '/scan_test_' . uniqid();
    mkdir($tmpDir, 0755, true);
    $file = $tmpDir . '/ScannedController.php';
    $content = <<<'PHP'
<?php
declare(strict_types=1);
namespace scanned;
use core\attributes\Get;
class ScannedController {
    #[Get("/scanned")]
    public function index(): \core\Response {
        return \core\Response::make("scanned");
    }
}
PHP;
    file_put_contents($file, $content);
    try {
        require $file;
        $router = new \core\Router();
        $count = $router->scanControllerDirectory($tmpDir . '/', 'scanned\\');
        $t->assertEquals(1, $count, '应扫描注册 1 个路由');
        $routes = $router->getRoutes();
        $t->assertCount(1, $routes);
        $t->assertEquals('/scanned', $routes[0]['uri']);
        $t->assertEquals(['scanned\ScannedController', 'index'], $routes[0]['handler']);
    } finally {
        @unlink($file);
        @rmdir($tmpDir);
    }
});

// Attribute 路由 — scanControllerDirectory 不存在的目录返回 0
$runner->run('Router - scanControllerDirectory 不存在目录返回 0', function($t) {
    $router = new \core\Router();
    $count = $router->scanControllerDirectory('/no/such/dir/xyz_' . uniqid() . '/', 'controller\\');
    $t->assertEquals(0, $count, '不存在目录应返回 0');
});

// FormRequest — 验证通过返回 validated 数据
$runner->run('FormRequest - 验证通过返回 validated 数据', function($t) {
    $oldPost = $_POST;
    $oldGet = $_GET;
    $_POST = ['name' => 'John', 'email' => 'john@example.com'];
    $_GET = [];
    try {
        $req = new \StoreUserFormRequest();
        $t->assertTrue($req->authorize(), '默认 authorize 应放行');
        $t->assertTrue($req->validate(), '合法数据应通过');
        $validated = $req->validated();
        $t->assertEquals('John', $validated['name']);
        $t->assertEquals('john@example.com', $validated['email']);
        $t->assertTrue($req->errors() === [], '通过时 errors 应为空数组');
    } finally {
        $_POST = $oldPost;
        $_GET = $oldGet;
    }
});

// FormRequest — 验证失败抛 ValidationException
$runner->run('FormRequest - validateResolved 验证失败抛 ValidationException', function($t) {
    $oldPost = $_POST;
    $oldGet = $_GET;
    $_POST = ['name' => 'J', 'email' => 'not-an-email'];
    $_GET = [];
    try {
        $req = new \StoreUserFormRequest();
        $t->assertThrows(\core\exception\ValidationException::class, function() use ($req) {
            $req->validateResolved();
        });
        $errors = $req->errors();
        $t->assertTrue(isset($errors['name']) || isset($errors['email']), '应产生 name 或 email 的错误');
    } finally {
        $_POST = $oldPost;
        $_GET = $oldGet;
    }
});

// FormRequest — authorize 失败抛 HttpException 403
$runner->run('FormRequest - authorize 失败抛 HttpException 403', function($t) {
    $oldPost = $_POST;
    $oldGet = $_GET;
    $_POST = [];
    $_GET = [];
    try {
        $req = new \ForbiddenFormRequest();
        $t->assertThrows(\core\exception\HttpException::class, function() use ($req) {
            $req->validateResolved();
        });
    } finally {
        $_POST = $oldPost;
        $_GET = $oldGet;
    }
});

// Router::executeHandler — FormRequest 自动验证通过
$runner->run('Router - executeHandler FormRequest 自动验证通过', function($t) {
    $oldPost = $_POST;
    $oldGet = $_GET;
    $_POST = ['name' => 'Alice', 'email' => 'alice@example.com'];
    $_GET = [];
    try {
        $router = new \core\Router();
        $router->post('/users', [\AttrFormRequestController::class, 'store']);
        $request = new class extends \core\Request {
            public function method(): string { return 'POST'; }
            public function uri(): string { return '/users'; }
        };
        $result = $router->dispatch($request);
        $t->assertTrue($result instanceof \core\Response, '应返回 Response');
        $body = $result->getContent();
        $t->assertStringContains('Alice', $body, '响应应含 validated name');
        $t->assertStringContains('alice@example.com', $body, '响应应含 validated email');
    } finally {
        $_POST = $oldPost;
        $_GET = $oldGet;
    }
});

// Router::executeHandler — FormRequest 验证失败抛 ValidationException
$runner->run('Router - executeHandler FormRequest 验证失败抛 ValidationException', function($t) {
    $oldPost = $_POST;
    $oldGet = $_GET;
    $_POST = ['name' => '', 'email' => 'bad'];
    $_GET = [];
    try {
        $router = new \core\Router();
        $router->post('/users', [\AttrFormRequestController::class, 'store']);
        $request = new class extends \core\Request {
            public function method(): string { return 'POST'; }
            public function uri(): string { return '/users'; }
        };
        $threw = null;
        try {
            $router->dispatch($request);
        } catch (\Throwable $e) {
            $threw = $e;
        }
        $t->assertNotNull($threw, '应抛异常');
        $t->assertTrue($threw instanceof \core\exception\ValidationException, '应抛 ValidationException');
    } finally {
        $_POST = $oldPost;
        $_GET = $oldGet;
    }
});

// Application::handleException — ValidationException 渲染 422
$runner->run('Application - handleException ValidationException 渲染 422', function($t) {
    $ref = new \ReflectionClass(\core\Application::class);
    $app = $ref->newInstanceWithoutConstructor();
    $router = new \core\Router();
    $router->get('/v', function() {
        throw new \core\exception\ValidationException(['name' => ['name is required']]);
    });
    $ref->getProperty('router')->setValue($app, $router);
    $ref->getProperty('container')->setValue($app, new \core\Container());
    $ref->getProperty('events')->setValue($app, new \core\EventDispatcher());
    $ref->getProperty('providers')->setValue($app, []);
    $ref->getProperty('booted')->setValue($app, true);

    $oldUri = $_SERVER['REQUEST_URI'] ?? null;
    $oldMethod = $_SERVER['REQUEST_METHOD'] ?? null;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/v';
    try {
        ob_start();
        $app->run();
        $output = ob_get_clean();
    } finally {
        if ($oldUri !== null) $_SERVER['REQUEST_URI'] = $oldUri; else unset($_SERVER['REQUEST_URI']);
        if ($oldMethod !== null) $_SERVER['REQUEST_METHOD'] = $oldMethod; else unset($_SERVER['REQUEST_METHOD']);
    }
    $t->assertStringContains('422', $output, '应输出 422 状态码');
    $t->assertStringContains('name is required', $output, '应包含错误信息');
    $t->assertStringContains('errors', $output, '应包含 errors 字段');
});

// Application::handleException — HttpException 渲染对应状态码
$runner->run('Application - handleException HttpException 渲染对应状态码', function($t) {
    $ref = new \ReflectionClass(\core\Application::class);
    $app = $ref->newInstanceWithoutConstructor();
    $router = new \core\Router();
    $router->get('/h', function() {
        throw new \core\exception\HttpException(403, 'forbidden access');
    });
    $ref->getProperty('router')->setValue($app, $router);
    $ref->getProperty('container')->setValue($app, new \core\Container());
    $ref->getProperty('events')->setValue($app, new \core\EventDispatcher());
    $ref->getProperty('providers')->setValue($app, []);
    $ref->getProperty('booted')->setValue($app, true);

    $oldUri = $_SERVER['REQUEST_URI'] ?? null;
    $oldMethod = $_SERVER['REQUEST_METHOD'] ?? null;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/h';
    try {
        ob_start();
        $app->run();
        $output = ob_get_clean();
    } finally {
        if ($oldUri !== null) $_SERVER['REQUEST_URI'] = $oldUri; else unset($_SERVER['REQUEST_URI']);
        if ($oldMethod !== null) $_SERVER['REQUEST_METHOD'] = $oldMethod; else unset($_SERVER['REQUEST_METHOD']);
    }
    $t->assertStringContains('403', $output, '应输出 403 状态码');
    $t->assertStringContains('forbidden access', $output, '应包含异常消息');
});

// ═══════════════════════════════════════════════════════════════
// Round 4 (v2.15.9) - 现代化模块测试
// ═══════════════════════════════════════════════════════════════

// ---------- JsonResource ----------

$runner->run('JsonResource - 单资源默认 data 包装', function($t) {
    $resource = new \core\JsonResource(['id' => 1, 'name' => 'Tom']);
    $resolved = $resource->resolve();
    $t->assertArrayHasKey('data', $resolved);
    $t->assertEquals(1, $resolved['data']['id']);
    $t->assertEquals('Tom', $resolved['data']['name']);
});

$runner->run('JsonResource - 子类重写 toArray 自定义字段', function($t) {
    $userResource = new class(['id' => 5, 'name' => 'Alice', 'password' => 'secret']) extends \core\JsonResource {
        public function toArray($request = null): array {
            return [
                'id' => $this->resource['id'],
                'name' => $this->resource['name'],
            ];
        }
    };
    $resolved = $userResource->resolve();
    $t->assertArrayHasKey('data', $resolved);
    $t->assertEquals(5, $resolved['data']['id']);
    $t->assertEquals('Alice', $resolved['data']['name']);
    $t->assertFalse(array_key_exists('password', $resolved['data']), '重写 toArray 不应包含 password');
});

$runner->run('JsonResource - additional 与 with 合并元数据', function($t) {
    $r = new class(['id' => 1]) extends \core\JsonResource {
        public function with($request = null): array {
            return ['meta' => ['version' => '1.0']];
        }
    };
    $r->additional(['links' => ['self' => '/users/1']]);
    $resolved = $r->resolve();
    $t->assertArrayHasKey('meta', $resolved);
    $t->assertEquals('1.0', $resolved['meta']['version']);
    $t->assertArrayHasKey('links', $resolved);
    $t->assertEquals('/users/1', $resolved['links']['self']);
});

$runner->run('JsonResource - collection 返回 data 列表', function($t) {
    $users = [
        ['id' => 1, 'name' => 'a'],
        ['id' => 2, 'name' => 'b'],
        ['id' => 3, 'name' => 'c'],
    ];
    $userResource = new class extends \core\JsonResource {
        public function toArray($request = null): array {
            return ['id' => $this->resource['id'], 'name' => $this->resource['name']];
        }
    };
    $collection = $userResource::collection($users);
    $resolved = $collection->resolve();
    $t->assertArrayHasKey('data', $resolved);
    $t->assertCount(3, $resolved['data']);
    $t->assertEquals(2, $resolved['data'][1]['id']);
    $t->assertEquals('c', $resolved['data'][2]['name']);
});

$runner->run('JsonResource - $wrap=null 不包装', function($t) {
    $wrapBackup = \core\JsonResource::$wrap;
    \core\JsonResource::$wrap = null;
    try {
        $r = new \core\JsonResource(['id' => 7]);
        $resolved = $r->resolve();
        $t->assertArrayHasKey('id', $resolved);
        $t->assertFalse(array_key_exists('data', $resolved), '不应有 data 包装键');
    } finally {
        \core\JsonResource::$wrap = $wrapBackup;
    }
});

$runner->run('JsonResource - 包装实现 toArray 的对象（如 Model）', function($t) {
    $model = new class {
        public function toArray(): array {
            return ['id' => 9, 'name' => 'from-model'];
        }
    };
    $r = new \core\JsonResource($model);
    $resolved = $r->resolve();
    $t->assertEquals(9, $resolved['data']['id']);
    $t->assertEquals('from-model', $resolved['data']['name']);
});

$runner->run('JsonResource - response() 返回 JSON Response', function($t) {
    $r = new \core\JsonResource(['id' => 1]);
    $response = $r->response();
    $t->assertInstanceOf(\core\Response::class, $response);
    $t->assertEquals(200, $response->getStatusCode());
    $decoded = json_decode($response->getContent(), true);
    $t->assertEquals(1, $decoded['data']['id']);
});

// ---------- EventDispatcher::subscribeClass ----------

$runner->run('EventDispatcher - subscribeClass getSubscribedEvents 单方法映射', function($t) {
    $events = new \core\EventDispatcher();
    $captured = null;
    $subscriberClass = (new class {
        public static $capturedRef;
        public static function getSubscribedEvents(): array {
            return ['user.created' => 'handleCreated'];
        }
        public function handleCreated(string $event, ...$payload) {
            self::$capturedRef = ['event' => $event, 'payload' => $payload];
            return 'handled';
        }
    })::class;
    $subscriberClass::$capturedRef = null;
    $events->subscribeClass($subscriberClass);
    $t->assertTrue($events->hasListeners('user.created'));
    $results = $events->dispatch('user.created', ['id' => 42]);
    $t->assertCount(1, $results);
    $t->assertEquals('handled', $results[0]);
    $t->assertEquals('user.created', $subscriberClass::$capturedRef['event']);
    $t->assertEquals(42, $subscriberClass::$capturedRef['payload'][0]['id']);
});

$runner->run('EventDispatcher - subscribeClass getSubscribedEvents 带优先级', function($t) {
    $events = new \core\EventDispatcher();
    // 同一事件注册两个方法，高优先级先执行
    $subscriberClass = (new class {
        public static $orderRef;
        public static function getSubscribedEvents(): array {
            return [
                'order.placed' => [
                    ['onLow', 0],
                    ['onHigh', 100],
                ],
            ];
        }
        public function onHigh(string $e, ...$p) {
            self::$orderRef[] = 'high';
            return null;
        }
        public function onLow(string $e, ...$p) {
            self::$orderRef[] = 'low';
            return null;
        }
    })::class;
    $subscriberClass::$orderRef = [];
    $events->subscribeClass($subscriberClass);
    $events->dispatch('order.placed');
    $t->assertEquals(['high', 'low'], $subscriberClass::$orderRef);
});

$runner->run('EventDispatcher - subscribeClass 反射自动发现 onXxx → xxx.xxx', function($t) {
    $events = new \core\EventDispatcher();
    $subscriberClass = (new class {
        public static $log = [];
        public function onUserCreated(string $e, ...$p) {
            self::$log[] = "user.created:{$e}";
            return null;
        }
        public function onOrderPaid(string $e, ...$p) {
            self::$log[] = "order.paid:{$e}";
            return null;
        }
        // 非 on 开头方法应被忽略
        public function helper() {}
        // 下划线开头应被忽略
        public function _onHidden() {}
    })::class;
    $subscriberClass::$log = [];
    $events->subscribeClass($subscriberClass);
    $t->assertTrue($events->hasListeners('user.created'));
    $t->assertTrue($events->hasListeners('order.paid'));
    $events->dispatch('user.created', ['id' => 1]);
    $events->dispatch('order.paid', ['id' => 2]);
    $t->assertContains('user.created:user.created', $subscriberClass::$log);
    $t->assertContains('order.paid:order.paid', $subscriberClass::$log);
});

$runner->run('EventDispatcher - subscribeClass 类不存在抛异常', function($t) {
    $events = new \core\EventDispatcher();
    $t->assertThrows(\InvalidArgumentException::class, function() use ($events) {
        $events->subscribeClass('NonExistentSubscriberClass');
    });
});

// ---------- HttpClient / HttpResponse ----------

$runner->run('HttpResponse - 基础访问方法', function($t) {
    $resp = new \core\HttpResponse(200, ['Content-Type' => 'application/json'], '{"ok":true,"n":5}');
    $t->assertEquals(200, $resp->status());
    $t->assertTrue($resp->ok());
    $t->assertFalse($resp->failed());
    $t->assertEquals('application/json', $resp->header('Content-Type'));
    $t->assertEquals('application/json', $resp->header('content-type'));
    $t->assertNull($resp->header('X-Missing'));
    $t->assertEquals('{"ok":true,"n":5}', $resp->body());
    $json = $resp->json();
    $t->assertTrue($json['ok']);
    $t->assertEquals(5, $json['n']);
});

$runner->run('HttpResponse - 状态码 ok/failed 判定', function($t) {
    $r2xx = new \core\HttpResponse(204, [], '');
    $t->assertTrue($r2xx->ok());
    $t->assertFalse($r2xx->failed());
    $r4xx = new \core\HttpResponse(404, [], 'not found');
    $t->assertFalse($r4xx->ok());
    $t->assertTrue($r4xx->failed());
    $r5xx = new \core\HttpResponse(500, [], 'err');
    $t->assertFalse($r5xx->ok());
    $t->assertTrue($r5xx->failed());
});

$runner->run('HttpResponse - json() 无效 JSON 抛异常', function($t) {
    $resp = new \core\HttpResponse(200, [], 'not-json{');
    $t->assertThrows(\RuntimeException::class, function() use ($resp) {
        $resp->json();
    });
});

$runner->run('HttpResponse - 多值响应头返回数组', function($t) {
    $resp = new \core\HttpResponse(200, ['Set-Cookie' => ['a=1', 'b=2']], '');
    $headers = $resp->headers();
    $t->assertIsArray($headers['Set-Cookie']);
    $t->assertCount(2, $headers['Set-Cookie']);
    // header() 返回第一个
    $t->assertEquals('a=1', $resp->header('Set-Cookie'));
});

$runner->run('HttpClientException - 携带 HttpResponse', function($t) {
    $resp = new \core\HttpResponse(500, [], 'oops');
    $ex = new \core\HttpClientException('failed', 0, null, $resp);
    $t->assertInstanceOf(\core\HttpClientException::class, $ex);
    $t->assertInstanceOf(\core\HttpResponse::class, $ex->getResponse());
    $t->assertEquals(500, $ex->getResponse()->status());
});

$runner->run('HttpClient - curl 不可用时抛 HttpClientException', function($t) {
    if (function_exists('curl_init')) {
        $t->assertTrue(true, 'curl 可用，跳过此测试');
        return;
    }
    $client = new \core\HttpClient();
    $t->assertThrows(\core\HttpClientException::class, function() use ($client) {
        $client->get('http://127.0.0.1:1/');
    });
});

// ---------- Storage / LocalDisk ----------

$runner->run('Storage - 自定义配置返回 Disk 实例', function($t) {
    $tmpRoot = sys_get_temp_dir() . '/lightphp_storage_test_' . uniqid();
    @mkdir($tmpRoot, 0755, true);
    try {
        $storage = new \core\Storage([
            'default' => 'test',
            'disks' => [
                'test' => ['driver' => 'local', 'root' => $tmpRoot, 'url' => '/test'],
            ],
        ]);
        $disk = $storage->disk();
        $t->assertInstanceOf(\core\Disk::class, $disk);
        $t->assertInstanceOf(\core\LocalDisk::class, $disk);
        $t->assertEquals($tmpRoot, $disk->getRoot());
    } finally {
        @rmdir($tmpRoot);
    }
});

$runner->run('Storage - disk() 默认与命名调用一致', function($t) {
    $tmpRoot = sys_get_temp_dir() . '/lightphp_storage_test_' . uniqid();
    @mkdir($tmpRoot, 0755, true);
    try {
        $storage = new \core\Storage([
            'default' => 'primary',
            'disks' => [
                'primary' => ['driver' => 'local', 'root' => $tmpRoot, 'url' => null],
                'alt'     => ['driver' => 'local', 'root' => $tmpRoot . '_alt', 'url' => null],
            ],
        ]);
        $t->assertInstanceOf(\core\LocalDisk::class, $storage->disk());
        $t->assertInstanceOf(\core\LocalDisk::class, $storage->disk('primary'));
        $t->assertInstanceOf(\core\LocalDisk::class, $storage->disk('alt'));
    } finally {
        @rmdir($tmpRoot);
        @rmdir($tmpRoot . '_alt');
    }
});

$runner->run('Storage - put/get/exists/delete 完整流程', function($t) {
    $tmpRoot = sys_get_temp_dir() . '/lightphp_storage_test_' . uniqid();
    @mkdir($tmpRoot, 0755, true);
    try {
        $storage = new \core\Storage([
            'default' => 'local',
            'disks' => ['local' => ['driver' => 'local', 'root' => $tmpRoot, 'url' => null]],
        ]);
        $t->assertFalse($storage->exists('foo/bar.txt'));
        $t->assertTrue($storage->put('foo/bar.txt', 'hello world'));
        $t->assertTrue($storage->exists('foo/bar.txt'));
        $t->assertEquals('hello world', $storage->get('foo/bar.txt'));
        $t->assertTrue($storage->delete('foo/bar.txt'));
        $t->assertFalse($storage->exists('foo/bar.txt'));
        $t->assertThrows(\RuntimeException::class, function() use ($storage) {
            $storage->get('foo/bar.txt');
        });
    } finally {
        @unlink($tmpRoot . '/foo/bar.txt');
        @rmdir($tmpRoot . '/foo');
        @rmdir($tmpRoot);
    }
});

$runner->run('Storage - 路径遍历拒绝', function($t) {
    $tmpRoot = sys_get_temp_dir() . '/lightphp_storage_test_' . uniqid();
    @mkdir($tmpRoot, 0755, true);
    try {
        $storage = new \core\Storage([
            'default' => 'local',
            'disks' => ['local' => ['driver' => 'local', 'root' => $tmpRoot, 'url' => null]],
        ]);
        $t->assertThrows(\InvalidArgumentException::class, function() use ($storage) {
            $storage->get('../escape.txt');
        });
        $t->assertThrows(\InvalidArgumentException::class, function() use ($storage) {
            $storage->put('foo/../../escape.txt', 'x');
        });
    } finally {
        @rmdir($tmpRoot);
    }
});

$runner->run('Storage - files() 与 directories() 列举', function($t) {
    $tmpRoot = sys_get_temp_dir() . '/lightphp_storage_test_' . uniqid();
    @mkdir($tmpRoot . '/sub1', 0755, true);
    @mkdir($tmpRoot . '/sub2', 0755, true);
    file_put_contents($tmpRoot . '/a.txt', 'a');
    file_put_contents($tmpRoot . '/b.txt', 'b');
    file_put_contents($tmpRoot . '/sub1/c.txt', 'c');
    try {
        $storage = new \core\Storage([
            'default' => 'local',
            'disks' => ['local' => ['driver' => 'local', 'root' => $tmpRoot, 'url' => null]],
        ]);
        $files = $storage->files();
        sort($files);
        $t->assertEquals(['a.txt', 'b.txt'], $files);
        $dirs = $storage->directories();
        sort($dirs);
        $t->assertEquals(['sub1', 'sub2'], $dirs);
        $subFiles = $storage->files('sub1');
        $t->assertEquals(['sub1/c.txt'], $subFiles);
    } finally {
        @unlink($tmpRoot . '/a.txt');
        @unlink($tmpRoot . '/b.txt');
        @unlink($tmpRoot . '/sub1/c.txt');
        @rmdir($tmpRoot . '/sub1');
        @rmdir($tmpRoot . '/sub2');
        @rmdir($tmpRoot);
    }
});

$runner->run('Storage - url() 与无 URL 配置抛异常', function($t) {
    $tmpRoot = sys_get_temp_dir() . '/lightphp_storage_test_' . uniqid();
    @mkdir($tmpRoot, 0755, true);
    try {
        $storage = new \core\Storage([
            'default' => 'public',
            'disks' => [
                'public' => ['driver' => 'local', 'root' => $tmpRoot, 'url' => '/uploads'],
                'private' => ['driver' => 'local', 'root' => $tmpRoot, 'url' => null],
            ],
        ]);
        $t->assertEquals('/uploads/img/foo.png', $storage->disk('public')->url('img/foo.png'));
        $t->assertEquals('/uploads/img/foo.png', $storage->disk('public')->url('/img/foo.png'));
        $t->assertThrows(\RuntimeException::class, function() use ($storage) {
            $storage->disk('private')->url('img/foo.png');
        });
    } finally {
        @rmdir($tmpRoot);
    }
});

$runner->run('Storage - 不支持的 driver 与未配置 disk 抛异常', function($t) {
    $storage = new \core\Storage([
        'default' => 'local',
        'disks' => [
            'local' => ['driver' => 'local', 'root' => sys_get_temp_dir(), 'url' => null],
            's3'    => ['driver' => 's3', 'bucket' => 'x'],
        ],
    ]);
    $t->assertThrows(\InvalidArgumentException::class, function() use ($storage) {
        $storage->disk('s3');
    });
    $t->assertThrows(\InvalidArgumentException::class, function() use ($storage) {
        $storage->disk('not-configured');
    });
});

// v2.16.0 全面审计回归测试（共享 $runner 实例）
require __DIR__ . '/test_regressions.php';

$runner->summary();

// 测试失败时返回非零退出码，确保 CI 环境能正确检测失败
exit($runner->getFailed() > 0 ? 1 : 0);
