<div align="center">

<img src="docs/assets/banner.png" alt="LightPHP" width="280">

# LightPHP

**零依赖 · 源码可读 · 安全默认值 · 生产可用的现代化 PHP 框架**

[![PHP Version](https://img.shields.io/badge/PHP-8.0%2B-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net)
[![License](https://img.shields.io/badge/license-MIT-22c55e?style=for-the-badge)](LICENSE)
[![Tests](https://img.shields.io/badge/tests-1376%2F1376%20passing-06b6d4?style=for-the-badge&logo=checkmarx)](tests/run_tests.php)
[![Zero Dependencies](https://img.shields.io/badge/zero%20dependencies-no%20composer%20required-f97316?style=for-the-badge)](https://github.com/chydroid/lightphp)

> **1376 项断言全部通过**，经过 13 轮系统性缺陷审计（每轮均附最小复现与回归测试）。
> 本文档同时如实描述框架的**能力边界**——包括它不擅长什么、以及几处需要你主动留意的陷阱。
> 请先阅读 [使用前必读](#使用前必读) 再动手。

</div>

---

## 定位

LightPHP 是一个面向 PHP 8.0+ 的全栈 MVC 框架，**无需 Composer 即可运行**，自带 IoC 容器、ORM、中间件、事件系统、多驱动缓存、Blade 模板引擎与 CLI 工具链。

**一句话**：把「框架」压缩到 **约 1.87 万行、89 个 PHP 文件的可通读源码**（其中 `app/core/` 为核心），换来**零供应链风险**与**看得见的安全默认值**。

**适合**：REST API、内部工具、微服务、教学项目、长期自维护的中小型系统、内网/离线/审计受限环境（无法引入 `vendor/` 的场景）。

**不适合**：需要开箱即用完整后台脚手架、大型团队分层协作、强依赖庞大生态（支付 / IM / 云厂商 SDK 一键接入）的项目。

---

## 为什么选择 LightPHP：与 Laravel、ThinkPHP 的横向对比

以下对比只列**可验证的工程差异**，不代表 Laravel / ThinkPHP 不好——它们解决的是另一类问题。

### 一、部署与依赖成本

| 维度 | LightPHP | Laravel | ThinkPHP |
|------|----------|---------|----------|
| 运行时依赖 | **只需 PHP + 扩展** | Composer + 数十个 `symfony/*` 包 | Composer + 多个 `topthink/*` 包 |
| `vendor/` 体积 | **0 字节（无该目录）** | 通常 30–80 MB | 通常 10–30 MB |
| 供应链风险面 | **框架自身 1 个仓库** | 直接 + 传递依赖上百个包 | 直接 + 传递依赖数十个包 |
| 离线/内网部署 | **`git clone` 即完事** | 需预置 `vendor/` 并校验 `composer.lock` | 同左 |
| 漏洞响应路径 | 自己的代码，改完即生效 | 等上游依赖发版 → `composer update` | 等上游依赖发版 |
| 审计可覆盖性 | **全部核心代码可被审阅** | 需审阅大量第三方包 | 需审阅 `topthink/*` |

> 对「不能联网、不能装 Composer、必须通过源码审计」的项目，这是**决定性差异**而非边际优势。

### 二、性能与请求开销

| 维度 | LightPHP | Laravel | ThinkPHP |
|------|----------|---------|----------|
| 典型简单路由请求 | **约 2–4 ms** | 通常 10–20 ms（启动容器 + 服务提供者） | 通常 5–12 ms |
| 单次请求内存 | **约 1.5–3 MB** | 通常 10–25 MB | 通常 5–15 MB |
| 自动加载类数量 | **`app/core/` 47 个类** | 数百个（含框架 + 依赖） | 百个量级 |
| 启动阶段工作 | 读配置 → 建容器 → 注册 5 个内置别名 | 引导 → 注册数十个 Provider → 编译容器 | 引导 → 注册大量门面 |

> 差距来自**结构性简化**：没有动辄几十个内置服务提供者，没有编译型容器，没有门面代理层层转发。
> 在 PHP-FPM 每次请求都要重新引导的场景下，这部分开销是**每次请求都付**的。

### 三、源码可读性与可维护性

| 维度 | LightPHP | Laravel | ThinkPHP |
|------|----------|---------|----------|
| 核心规模 | **约 1.9 万行 / 87 个 PHP 文件**（`app/core/` 47 个） | 数十万行 | 数万行 + 大量 trait/门面 |
| 调试链路深度 | 路由 → 中间件 → 控制器，**3 层** | 引导 → Kernel → Pipeline → 路由 → 控制器 → 容器解析 | 应用 → 调度 → 路由 → 控制器 |
| 出问题时的定位方式 | **通读相关类即可**（单文件 100–1100 行） | 需熟悉框架内部约定 | 需熟悉框架内部约定 |
| 二次开发冲突 | 改业务目录，不动核心 | 改业务目录，动核心需继承/覆写 | 类似 |

> 「源码可读」的实际价值在**故障排查**：当异常栈指向框架内部时，LightPHP 的栈深度通常比 Laravel 少 3–5 层，且每一层你都能看懂。

### 四、安全默认值

| 能力 | LightPHP 默认行为 | 说明 |
|------|------------------|------|
| SQL 注入 | 所有 `where/insert/update` 走 PDO 绑定；**表名/列名正则白名单** | 连 `join()` 的列名都做了校验 |
| XSS | Blade `{{ }}` **整表达式括号化转义**；`{{{ }}}` 三花括号 | 含 `{{ $a ? 'x' : $b }}` 这类三元表达式也不会绕过 |
| CSRF | `CsrfMiddleware` + `@csrf`，空 token 显式拒绝 | 不依赖 `hash_equals('', '')` 的巧合 |
| 密码 | `bcrypt`（`Hash::make()`），**构造函数与 create 均触发修改器** | 不会因 `new User([...])` 绕过哈希 |
| 加密 | AES-256-GCM 认证加密，篡改密文/标签均返回 `null` | 不使用无认证的 CBC |
| Host 头投毒 | **默认即开启**，未配置白名单时自动从 `APP_URL` 推导 | 无需额外配置就免疫 |
| 开放重定向 | `Response::redirect()` 只允许站内相对路径 | 拒绝 `//evil.com` 与 `\` |
| 路径遍历 | `LocalDisk` / `Upload` / `View` / `Blade` 全部词法级校验 | 不依赖 `realpath()` 的时序 |
| 上传安全 | 危险扩展名黑名单（含 `.htaccess`、`.user.ini`、`php` 多段扩展名） | 双扩展名 `a.php.jpg` 也会被拒 |
| 请求头注入 | `HttpClient` / `Response::header()` 剔除 CRLF/NUL | 双向对称处理 |
| SSRF | `HttpClient` 只允许 http/https，禁用代理 | 阻断 `gopher://` / `file://` |
| 限流 | `Throttle` 用 `flock` 原子计数，429 + `Retry-After` | 无 TOCTOU 竞态 |

> 这些不是「文档承诺」，而是**每条都有对应的回归测试守着**（见 `tests/test_regressions.php`）。

### 五、CLI 与开发体验

| 命令 | LightPHP | Laravel | ThinkPHP |
|------|----------|---------|----------|
| 开发服务器 | `php bin/console serve [port]` | `php artisan serve` | `php think run` |
| 配置缓存 | `config:cache` / `config:clear` | 同名 | 有类似命令 |
| 脚手架 | `make:model` / `make:controller` / `make:middleware` / `make:migration` | 同名，另有 `make:request` 等 | `think make:*` |
| 测试 | `php tests/run_tests.php`（自研 runner，**1376 断言**） | PHPUnit（需安装） | PHPUnit（需安装） |
| 依赖安装 | **无需** | `composer install` | `composer install` |

---

## 使用前必读

这几条是实测中真实踩到的坑，不是理论风险。

### 1. 敏感字段：查询链默认安全

模型声明 `$hidden` 后，**查询链返回的就是模型实例**，`toArray()` / `toJson()` /
`json_encode()` 全部自动套用该声明：

```php
class User extends \model\Model {
    protected array $hidden = ['password'];
}

$rows = User::where('status', 1)->fetchAll();  // Model[]
echo json_encode($rows);
// [{"id":1,"name":"Tom"},{"id":2,...}]        ← password 已被隐藏

$one = User::where('id', 1)->first();          // ?User
echo $one->toArray();                          // password 已被隐藏
```

`find()` / `first()` / `firstOrFail()` / `paginate()` / `fetchAll()` / `chunk()`
返回的**都是模型**，可直接 `json_encode()`。

> **什么时候需要手动处理？** 只有当你绕过查询链、直接取原始行数组时——
> 例如 `User::where(...)->toBase()->fetchAll()`（`toBase()` 返回裸 `QueryBuilder`）。
> 此时用 `User::visibleOnly($rows)` 过滤，或用 `User::hydrate($rows)` 转回模型。

### 2. 无时间戳的表要显式关闭

框架默认在 `create()` / `update()` 时写入 `created_at` 与 `updated_at`。若你的表没有这两列（如配置表、日志表、纯关联表），会直接报错：

```
PDOException: table settings has no column named created_at
```

解决：

```php
class Setting extends \model\Model {
    protected bool $timestamps = false;   // 关闭自动时间戳
}
```

### 3. `Host` 头白名单默认已开启

`Request::url()` 由 `Host` 请求头拼装，攻击者发一个伪造 Host 的请求就能让找回密码链接、OAuth 回调指向自己的域名。

框架**默认即开启防护**：未设置 `APP_TRUSTED_HOSTS` 时，白名单自动取 `APP_URL` 的主机名。

```bash
# .env
APP_URL=https://your-domain.com
# APP_TRUSTED_HOSTS 不设 → 白名单 = your-domain.com（已免疫投毒）
```

需要额外域名时再追加（逗号分隔，支持 `*.` 单层通配）：

```bash
APP_URL=https://www.example.com
APP_TRUSTED_HOSTS=example.com,*.example.com
```

注意 `*.` **只匹配一层子域**：`a.b.example.com` 不会匹配 `*.example.com`。
显式设为 `'*'` 可关闭校验（不建议）。

### 4. `config:cache` 会锁定配置

执行 `php bin/console config:cache` 后，配置被冻结在缓存文件里。改了 `app/config/` 或 `.env` **不会生效**，必须先 `config:clear`。

### 5. 路由中间件支持三种写法

```php
// 1. 类名
$router->setGlobalMiddleware([\middleware\Cors::class]);

// 2. 别名（可带构造参数，按构造函数签名自动转类型）
$router->aliasMiddleware('throttle', \middleware\Throttle::class);
$router->setGlobalMiddleware(['throttle:60,1']);   // → new Throttle(60, 1)

// 3. 已实例化对象（需要自定义配置时）
$router->setGlobalMiddleware([new \middleware\Cors(['allowed_origins' => ['*']])]);
```

> ⚠️ **`->middleware()` 必须放在路由注册之前。**
> `$router->get('/x', $h)->middleware(['auth'])` 里的 `middleware()` 作用于**随后注册的路由**，
> 而不是刚注册的 `/x`——因为 `get()` 返回的就是 `Router` 本身，框架无法区分两种意图。
> 要按路由绑定中间件，请用分组写法：
>
> ```php
> $router->group(['middleware' => ['auth']], function ($r) {
>     $r->get('/x', [XController::class, 'show']);
> });
> ```

### 6. 关联预加载要用 `withRelation()`

`with()` **不是**批量预加载入口——它只把关联挂在**当前实例**上。拼进查询链后那个实例会被丢弃，关联数据不会进入结果：

```php
// ❌ 无效：author 不会出现在结果里
$posts = Post::with('author')->where('published', 1)->fetchAll();

// ✅ 有效：批量取出并注入每个模型实例（一次查询，无 N+1）
$rows  = (new Post())->where('published', 1)->fetchAll();
$posts = Post::withRelation($rows, 'author', 'belongsTo', 'author_id', 'id');
echo json_encode($posts[0]->toArray());
// {"id":1,...,"author":{"id":1,"name":"Tom"}}
```

在关联模型里声明 `protected ?string $authorModel = Author::class;` 可避免为推断类名而多查一次。

`$type` 可选 `belongsTo` / `hasOne` / `hasMany`。

---

## 诚实的能力边界

不回避短板。以下每一项都标注了**影响**与**应对**。

| 局限 | 影响 | 应对 |
|------|------|------|
| **无 Composer 生态** | 不能 `composer require` 直接接入支付 / 短信 / 云 SDK | 手写封装，或用 `HttpClient` 走 REST |
| **无内置用户认证** | 只有 `Hash` / `Session` / `CsrfMiddleware`，没有 login / register / 权限体系 | 参照 `docs/admin-panel-tutorial.md` 自行实现 |
| **无后台脚手架** | 菜单、权限、CRUD 界面需自己写 | `JsonResource` + `make:controller` 拼装 |
| **ORM 功能有限** | 无嵌套关联写回、无多态关联、无分库分表；预加载需显式 `withRelation()` | 复杂查询用 `QueryBuilder` / `raw()` |
| **测试框架极简** | 自研 runner，无 Mock / 覆盖率 / 并行 | 简单够用；复杂项目可另配 PHPUnit |
| **升级成本** | `app/core/` 需整体替换 | 扩展写在 `app/middleware`、`model\` 或用 `Macroable` |
| **单进程假设** | 无队列 / worker / 定时任务 | CLI 命令 + 系统 cron 兜底 |
| **`->middleware()` 作用于后续路由** | 链式写法 `$router->get(...)->middleware([...])` 会把中间件挂到**之后**注册的路由 | 用 `$router->group(['middleware' => [...]], ...)`，或先 `middleware()` 再注册路由。**已在 `使用前必读` 第 5 条说明** |
| **`bin/console test` 依赖 `passthru()`** | 部分主机 `disable_functions` 禁用 `passthru` 时该命令不可用 | 直接运行 `php tests/run_tests.php` |

> 与 Laravel 相比，LightPHP **明确不试图成为「全家桶」**。它把「框架」压缩到可通读的规模，
> 代价就是上面这张表——请按项目实际需求判断是否划算。

---

## 快速开始

### 1. 启动项目

```bash
git clone https://github.com/chydroid/lightphp.git
cd lightphp
php bin/console serve           # http://localhost:8080
php bin/console serve 9000      # 自定义端口
```

### 2. 定义路由

```php
// app/route/web.php
use core\Router;
use controller\IndexController;

$router = new Router();

$router->get('/', [IndexController::class, 'index']);
$router->get('/hello/{name}', fn($name) => "Hello, {$name}!");
$router->post('/users', [UserController::class, 'store']);

// 路由分组 + 中间件
$router->group(['prefix' => '/api', 'middleware' => ['cors']], function($router) {
    $router->get('/users', [UserController::class, 'index']);
});

return $router;
```

### 3. 编写控制器

```php
namespace controller;

use core\Controller;
use core\Request;
use core\Response;

class IndexController extends Controller
{
    public function index(Request $request): Response
    {
        return $this->json([
            'framework' => 'LightPHP',
            'version'   => '2.15.9',
            'php'       => PHP_VERSION,
        ]);
    }
}
```

### 4. 使用模型

```php
namespace model;

use model\Model;

class User extends Model
{
    protected string $table    = 'users';
    protected array  $fillable = ['name', 'email', 'password'];
    protected array  $hidden   = ['password'];
    protected array  $casts    = ['created_at' => 'datetime'];
    protected bool   $timestamps = true;   // 表无 created_at/updated_at 列时设为 false

    // 密码修改器：构造函数、create、update、属性赋值都会经过这里
    protected function setPasswordAttribute(mixed $value): void
    {
        if ($value !== null && $value !== '') {
            $this->attributes['password'] = password_hash((string) $value, PASSWORD_DEFAULT);
        }
    }
}
```

```php
// 创建（模型类里定义 setPasswordAttribute() 即可自动哈希，见上）
$user = User::create([
    'name'     => 'Tom',
    'email'    => 'tom@example.com',
    'password' => 'secret',   // 由修改器自动 password_hash，不要再次 Hash::make()
]);

// 查询（find/first/paginate 返回 Model 实例，$hidden 自动生效）
$user  = User::find(1);
$users = User::paginate(15, 1);   // ['items' => [Model...], 'total' => N, ...]

// 关联预加载（withRelation 是真正生效的批量预加载，避免 N+1）
class Post extends \model\Model
{
    protected string $table = 'posts';
    protected ?string $authorModel = User::class;   // 显式声明关联类，避免额外查询

    public function author()
    {
        return $this->belongsTo(User::class, 'author_id', 'id');
    }
}

$rows  = (new Post())->where('published', 1)->fetchAll();
$posts = Post::withRelation($rows, 'author', 'belongsTo', 'author_id', 'id');

echo json_encode($posts[0]->toArray());
// {"id":1,"author_id":1,"published":1,"author":{"id":1,"name":"Tom"}}
```

> ⚠️ 查询链返回的是**模型实例**，`$hidden` / `$casts` 自动生效，可直接 `json_encode()`。
> 只有用 `->toBase()` 取原始行数组时才需手动 `User::visibleOnly($rows)`。
>
> ⚠️ `with()` **不是** 批量预加载入口：它只把关联挂在当前实例上，
> 拼进查询链（`Model::with('author')->where(...)`）不会生效。请用 `withRelation()`。

### 5. 中间件与限流

```php
// 注册中间件别名
$router->aliasMiddleware('cors', \middleware\Cors::class);
$router->aliasMiddleware('throttle', \middleware\Throttle::class);

// 全局中间件
$router->setGlobalMiddleware([
    \middleware\Cors::class,
    \middleware\RequestLogMiddleware::class,
]);

// 路由级限流
$router->group(['prefix' => '/api', 'middleware' => ['throttle']], function($router) {
    $router->get('/users', [UserController::class, 'index']);
});
```

### 6. 事件与缓存

```php
// 事件监听
$events = new \core\EventDispatcher();
$events->listen('user.registered', function ($event, $user) {
    error_log("User registered: {$user['email']}");
});
$events->dispatch('user.registered', ['id' => 1, 'email' => 'tom@example.com']);

// 标签缓存
$cache = \cache\Cache::tags(['users']);
$cache->set('online', 100, 3600);
$cache->increment('online');
$cache->flush(); // 清空 users 标签下所有 key
```

### 7. 使用 Blade 模板

```php
// 渲染视图
$blade = new \view\Blade(VIEW_PATH, STORAGE_PATH . 'views/');
return $blade->render('home', ['name' => 'LightPHP']);
```

```blade
{{-- resources/views/home.blade.php --}}
@extends('layouts.app')

@section('content')
    <h1>Hello, {{ $name }}</h1>
@endsection
```

### 8. 数据验证

```php
$validator = (new \core\Validate())->rules([
    'name'     => 'required|min:2|max:50',
    'email'    => 'required|email',
    'password' => 'required|min:8',
]);

if (!$validator->validate($request->all())) {
    return $this->error($validator->firstError(), 422);
}

$validData = $validator->validated();
```

---

## 性能参考

在 PHP 8.3 + OPcache 环境下，典型场景基准如下：

| 指标 | 数值 |
|------|------|
| 简单路由请求 | ~2–4 ms |
| 单次数据库查询 + 渲染 | ~8–15 ms |
| 内存占用（单次请求） | ~1.5–3 MB |
| 自动加载文件数 | 核心 47 个类 |

> 实际表现取决于服务器配置、数据库延迟与业务复杂度。

---

## 项目结构

```
lightphp/
├── app/
│   ├── cache/           # 缓存驱动：File / Redis / Memcached / Tagged
│   ├── config/          # 应用配置
│   ├── controller/      # 控制器
│   ├── core/            # 框架核心（不可修改）
│   │   ├── console/     #   CLI 命令
│   │   ├── contract/    #   接口契约
│   │   ├── exception/   #   异常类
│   │   └── traits/      #   复用 trait
│   ├── db/              # Connection / QueryBuilder / Schema / Migration
│   ├── log/             # 日志
│   ├── middleware/      # 中间件
│   ├── model/           # 模型
│   ├── route/           # 路由定义
│   ├── traits/          # 业务 trait（SoftDelete / HasModelEvents）
│   └── view/            # 视图引擎
├── bin/
│   └── console          # CLI 入口
├── database/
│   └── migrations/      # 迁移文件
├── docs/                # 文档与资源
├── public/              # Web 入口
├── storage/             # 缓存 / 日志 / Session（需可写）
└── tests/               # 单元测试
```

### 使用约定

- 业务代码放在 `app/controller/`、`app/model/`、`app/route/`、`app/middleware/` 中
- `app/core/` 是框架核心，升级时直接替换即可
- Web 服务器根目录指向 `public/`
- `storage/` 目录必须对 Web 进程可写

---

## 生产部署

### 1. 配置缓存

```bash
php bin/console config:cache
```

### 2. OPcache 推荐配置

```ini
opcache.enable=1
opcache.memory_consumption=256
opcache.max_accelerated_files=10000
opcache.revalidate_freq=60
```

### 3. 目录权限

```bash
chmod -R 755 storage/
chown -R www-data:www-data storage/
```

### 4. Nginx 站点配置示例

```nginx
server {
    listen 80;
    server_name yourdomain.com;
    root /var/www/lightphp/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.ht {
        deny all;
    }
}
```

### 5. 部署检查清单

| 检查项 | 操作 |
|--------|------|
| `app/config/app.php` → `debug` | 设为 `false` |
| `app/config/app.php` → `key` | 已修改为自定义值 |
| `app/config/database.php` | 数据库信息正确 |
| `.env` → `APP_URL` | **必填**，正确设置后 Host 投毒防护自动生效 |
| `.env` → `APP_TRUSTED_HOSTS` | 需额外域名时再设（可选） |
| `storage/` 权限 | Web 服务器有写入权限 |
| Web 根目录 | 指向 `public/` |
| PHP 版本 | ≥ 8.0 |
| 错误显示 | `display_errors = Off` |

### 6. 最小 `.env` 模板

```bash
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:$(php -r "echo base64_encode(random_bytes(32));")
APP_URL=https://your-domain.com

# 防 Host 头投毒（生产必填）
APP_TRUSTED_HOSTS=your-domain.com,*.your-domain.com

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_DATABASE=your_db
DB_USERNAME=your_user
DB_PASSWORD=your_password
```

---

## CLI 命令一览

```bash
php bin/console serve [port]            # 启动开发服务器
php bin/console test                    # 运行单元测试
php bin/console config                  # 查看配置概览
php bin/console config:show <section>   # 查看指定节配置
php bin/console config:cache            # 生成配置缓存
php bin/console config:clear            # 清除配置缓存
php bin/console cache:clear             # 清空应用缓存
php bin/console migrate                 # 执行数据库迁移
php bin/console migrate:rollback [n]    # 回滚最近 n 次迁移
php bin/console make:model <Name>       # 生成模型
php bin/console make:controller <Name>  # 生成控制器
php bin/console make:middleware <Name>  # 生成中间件
php bin/console make:migration <Name>   # 生成迁移文件
```

---

## 文档

| 文档 | 说明 |
|------|------|
| [开发指南](docs/guide.md) | 从零开始构建应用（32 章完整教程） |
| [快速开始](docs/quick-start.md) | 核心功能代码示例速查 |
| [API 参考](docs/api.md) | 类与方法完整参考 |
| [电商教程](docs/ecommerce-full-tutorial.md) | 完整电商系统开发 |
| [后台管理教程](docs/admin-panel-tutorial.md) | 后台管理系统开发 |
| [测试指南](docs/testing-guide.md) | 单元测试编写指南 |
| [更新日志](CHANGELOG.md) | 版本变更记录 |

---

## 安全与质量

LightPHP 内置了完整的安全机制：

- **SQL 注入防护**：所有数据库操作使用 PDO 参数绑定
- **XSS 防护**：Blade 模板 `{{ }}` 自动转义，原生模板提供 `Helper::e()` 辅助函数
- **CSRF 防护**：`CsrfMiddleware` 中间件 + `@csrf` Blade 指令
- **密码安全**：bcrypt 哈希存储（`Hash::make()`）
- **加密解密**：AES-256-GCM 认证加密（`Hash::encrypt()` / `Hash::decrypt()`）
- **路径遍历防护**：文件操作严格校验路径
- **会话安全**：Cookie 支持 `HttpOnly`、`Secure`、`SameSite` 标志

框架通过 **1376 项断言**保障核心组件稳定性：

```bash
php tests/run_tests.php   # 1376/1376 断言通过
```

> 审计发现的历史缺陷与修复记录见 [CHANGELOG.md](CHANGELOG.md)。逐轮审计报告只保留在本地（`docs/AUDIT_REPORT.md` 已加入 `.gitignore`，不再随仓库发布）。

---

## 参与贡献

欢迎提交 Issue 和 PR。请遵循：

1. 所有 PHP 文件保持 `declare(strict_types=1);`
2. 新增功能请附单元测试
3. 公共方法需有 PHPDoc 与类型声明
4. 遵循 PSR-12 编码规范

---

## License

[MIT License](LICENSE) © LightPHP Contributors
