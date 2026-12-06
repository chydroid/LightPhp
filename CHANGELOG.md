# Changelog

All notable changes to the LightPHP framework will be documented in this file.

## [Unreleased]

### 第十四轮全面审计修复（7 项已实证 bug）

4 个并行只读子代理分模块审计（core / model-db-cache-config / view-route-controller-entry / tests-docs）+ 主代理逐条实证复核。仅修复可复现或有明确代码证据的问题；存疑项与设计选择只记录在 `docs/AUDIT-14-2026-12-06.md`，不改动代码。全量测试 1376 → 1391 通过（新增 5 条回归测试）。

- **[B14-01] `Model::eagerLoad()` 的 hasOne/hasMany 分支对数组行调用 `getAttribute()` 致命报错**：`newQuery()->whereIn(...)->fetchAll()` 返回裸数组行，`$rm->getAttribute($foreignKey)` 触发 `Call to a member function getAttribute() on array`，任何 `withRelation(..., 'hasMany')` 预加载均崩溃。改回数组下标分组。
- **[B14-02] `public/.htaccess` 在 `.htaccess` 中使用 `<DirectoryMatch>`**：该指令合法上下文仅 server config/virtual host，Apache 解析即报 `not allowed here` 并整目录 500。改为 `RewriteRule ... [F,L,NC]` 禁止上传目录执行 PHP。
- **[B14-03] `/smarty/users` 页面主体空白**：`user/list.tpl` 用 `{extends}` + `{block name="content"}`，父布局 `layouts/app.tpl` 却只有 `{$_content_}` 占位、无同名 block，子模板内容被丢弃。父布局改为 `{block name="content"}{$_content_}{/block}`，同时兼容 `SmartyView::layout()`。
- **[B14-04] `output-cache` 中间件别名无法实例化**：`OutputCache::__construct(CacheManager $cache)` 为必填参数，容器只绑定 `'cache'` 单例、未绑定 `cache\CacheManager` 类名，别名解析抛 `Unable to resolve parameter [config]`。构造参数改为可选并回退容器/应用配置。
- **[B14-05] `EventDispatcher - Stop Propagation` 是恒真伪测试**：原测试只 `assertTrue(true)`，从不校验 `dispatch()` 返回值与后续监听器是否执行。改为断言返回 `['stop', false]`、第二个监听器执行、第三个未执行。
- **[B14-06] `tests/test_query_builder_where_null.php` 从未被执行**：`bin/console test` 只跑 `tests/run_tests.php`。`test` 命令改为依次执行两个测试文件并聚合退出码。
- **[B14-07] 文档与实现不符两处**：`docs/guide.md` 的 `bind()/singleton()` 示例传类名字符串（形参为 `callable`，实测 TypeError），改为闭包；`README.md` 仍称 `bin/console test` 依赖 `passthru()`，实际已有 `proc_open()` 回退，改为如实描述。
- 附带修正：`public/index.php` 的 `APP_DEBUG` 在 `Application` 构造（加载 `.env`）之前取值，导致 `.env` 中的 `APP_DEBUG` 对顶层兜底 catch 无效；改为构造后从应用配置读取。

> 详细记录、覆盖范围、误报与存疑项见 `docs/AUDIT-14-2026-12-06.md`（仅保留在本地，不随仓库发布）。

### 第十三轮全面审计修复（8 项已实证 bug）

主代理逐文件通读 core / db / model / view / cache / middleware / traits / console 与 CLI，并用最小复现探针实证；仅修复可复现或有明确代码证据的问题。误报/不可复现项与未验证项只记录在 `docs/AUDIT-13-2026-12-05.md`，不改动代码。同轮还完成文档-代码一致性修复：`Connection::raw()`、`ModelQuery::firstOrFail()/get()/exists()` 与多段作用域链式调用、`QueryBuilder::raw()` 附加条件语义及 `get()/exists()` 别名等，使 README/docs 示例可执行。全量测试 1376/1376 通过（相对第十二轮新增 16 条回归测试、36 项断言）。

- **[B13-01] `bin/console` 在 `passthru()` 被禁用时致命报错**：保留快路径并新增 `proc_open()` 回退，统一 stdio 与退出码。
- **[B13-02] `config:show` 只遮蔽 database 顶层标量密码**：新增递归 `redactConfigValue()`，所有分区嵌套 `password` 键均替换为 `******`。
- **[B13-03] `Router::route()` 不支持可选参数 `{name?}`**：参数正则支持 `?`，缺失时移除对应路径段并归一化重复/尾部斜杠；必填参数仍抛异常。
- **[B13-04] `CsrfMiddleware::except()` 缺失**：新增公开 setter 并返回 `static`，支持链式调用，修复 `docs/api.md` 示例。
- **[B13-05] `View::include()` 中合成器写入的数据未转义**：提前执行子视图 composer，只转义新增/变更的共享数据，`skipComposerOnce` 防止父数据二次编码。
- **[B13-06] Blade 嵌套 `$loop->depth` 恒为 2**：从父级 `\view\Loop` 的 `depth + 1` 推导任意层级深度。
- **[B13-07] Blade 嵌套 `@each` 复用固定临时变量**：按递增后缀生成独立临时变量，避免内外层互相覆盖。
- **[B13-08] `MemcachedCache::setMany()` 未复用 TTL 归一化**：抽取 `normalizeTtl()`，`set()`/`setMany()` 共同调用，负 TTL 归零、超 30 天转绝对时间戳。

> 注：历史逐轮审计报告 `docs/AUDIT_REPORT.md` 与本轮详细记录 `docs/AUDIT-13-2026-12-05.md` 均仅保留在本地，未随仓库发布。

### 第十二轮全面审计修复（13 项已实证 bug）

主代理逐文件通读 core / db / model / view / cache / middleware / traits / console 全部类，并用 60+ 组最小复现探针实证。仅修复可复现的 bug；`->middleware()` 一项因与既有分组语义冲突，**回退改动并写入 README 已知限制**。全量测试 1340/1340 通过（新增 12 条回归测试、24 项断言）。

- **[BUG-01] `app/middleware/Cors.php` 中文注释被 GBK 双重编码损坏**：全文件 60+ 处注释、docblock 变成乱码（含 PUA 私有区字符），源码不可读。同时「不允许的 Origin」分支返回裸字符串 `''`，状态码只能依赖 `http_response_code()` 副作用（CLI/测试环境不可靠）。已依据 git 历史原版中文整体重写，并改为返回 `Response::make('', 403)`。
- **[BUG-02] Blade `{{-- 注释 --}}` 完全未实现**：注释内容被 echo 正则编译成 `<?= htmlspecialchars((string) -- hidden comment --) ?>`，直接 **ParseError**。文档与 README 示例中的注释全部不可用。编译前剥离 `{{-- ... --}}`。
- **[BUG-03] Blade `@section('title', '首页')` 内联写法丢弃第二参数并遗留未关闭缓冲区**：`startSection()` 只声明一个 `$name` 形参，第二个参数被 PHP 静默丢弃，且仍执行 `ob_start()` 却永远不会 `endSection()`——实测 `@yield('title')` 为空且 ob 层级 +1。改为 `startSection(string $name, ?string $value = null)`：内联形式直接写入 sections，不进入缓冲区。
- **[BUG-04] Blade `{{ $a ? 'x' : 'y' }}` 三元表达式绕过 HTML 转义（XSS）**：旧编译产物为 `htmlspecialchars((string) $a ? 'x' : 'y')`，`?:` 优先级高于函数实参，三元分支**完全绕过转义**。改为 `htmlspecialchars((string) ($1), ...)` 整表达式括号化（`{{{ }}}` 同步修正）。
- **[BUG-05] Blade `@foreach` 不提供文档承诺的 `$loop` 对象**：`@foreach($items as $x){{ $loop->index }}@endforeach` 抛 `Undefined variable $loop` 并读到 `null`。新增 `view\Loop` 值对象（`index`/`iteration`/`count`/`remaining`/`first`/`last`/`even`/`odd`/`depth`/`parent`），`@foreach` 编译时注入、结束后恢复父级 `$loop`，递归配对 `@endforeach` 支持嵌套（计数器跨递归共享，避免内层覆盖外层临时变量）。
- **[BUG-06] `QueryBuilder::select('id','name')` 多参数形式静默丢弃后续列**：签名只接受一个参数，`docs/orm-guide.md` 主推的 `select('id', 'name', 'email')` 实测只生成 `SELECT \`id\``，返回数据缺列。`func_num_args() > 1` 时改用 `func_get_args()`。
- **[BUG-07] `QueryBuilder::max()/min()` 作用于文本列抛 TypeError**：`aggregate()` 返回类型声明为 `float|array`，但 `MAX(text_col)` 结果是 string，直接触发 `Return value must be of type array|float, string returned` **Fatal**。返回类型放宽为 `float|string|array`，非数值原样返回（`SUM`/`AVG` 仍为数值）。
- **[BUG-08] `QueryBuilder::limit(0)` 返回全表**：`buildSelect()` 用 `$limit > 0` 判断，`limit(0)` 被当成「不限制」，实测 5 行全部返回。新增 `$limitIsZero` 标记生成 `LIMIT 0`，`reset()` 同步清理。
- **[BUG-09] 原生 SQL 的 `?` 位置占位符完全不可用**：`bindAndExecute()` 把数字键 `0` 直接传给 `PDOStatement::bindValue()`，抛 `ValueError: Argument #1 ($param) must be greater than or equal to 1`。`docs/api.md`、`docs/security.md`、`docs/admin-panel-tutorial.md` 中的 `query('... WHERE id = ?', [$id])` 示例**全部无法运行**。绑定前将数字键 0 起始归一化为 1 起始。
- **[BUG-10] `Model` 构造函数绕过修改器（setXxxAttribute）**：`new User(['password' => 'plain'])` 直接赋值 `$attributes`，明文密码落库；而 `create()` / 属性赋值路径均已正确触发修改器。构造函数改为逐字段调用 `setAttribute()`。
- **[BUG-11] `db\Migration` / `db\Blueprint` / `db\Seeder` 无法自动加载**：三者定义在 `db/Schema.php`，PSR-4 单文件映射找不到 `db/Migration.php`，`new \db\Migration(...)` 直接 `Class not found`，`bin/console migrate` 必崩。`Loader` 对 `db\` 前缀补充「多类同文件」回退（`require_once db/Schema.php`），并把 realpath 校验移到 `file_exists()` 之后（否则回退分支永远走不到）。
- **[BUG-12] 全项目从未调用 `Env::load()`，`.env` 文件完全不生效**：`docs/deployment.md` 要求 `cp .env.example .env` 并填写 `APP_KEY`，但 `Application` 构造时只读 `app/config/*.php`，实测 `APP_NAME` 仍为 `LightPHP`、`APP_DEBUG` 仍为 `false`。`Application` 构造时按 `ROOT_PATH/.env`（回退 `dirname(APP_PATH)/.env`）加载。同时应用此前从未使用的 `app.timezone` 配置（实测 ini 仍为系统默认 `PRC`）。
- **[BUG-13] `Controller::error()` 的 HTTP 状态码恒为 200**：`docs/guide.md`、`docs/admin-panel-tutorial.md` 大量使用 `$this->error('文章不存在', 404)`、`error('Invalid credentials', 401)`，但旧实现把 `$code` 只写进 JSON body，HTTP 状态恒为 200——401/403/404 对客户端、中间件与日志**全部不可见**。改为当 `code` ∈ [400,599] 时映射为真实 HTTP 状态，业务自定义码（`-1` / `10001`）保持 200。

> **已回退的改动**：`Router::middleware()` 曾改为「同时作用于最近注册的路由」，以支持文档中的 `$router->get(...)->middleware([...])` 链式写法。但 `get()` 返回 `Router` 本身，该调用与「先 `middleware()` 再注册路由」的调用序列**完全一致**，两者无法区分——修改后 `$router->middleware($mw); $router->get(...)` 的既有分组语义被破坏（2 条 OPTIONS 预检测试失败）。故回退该改动，并在 README「使用前必读」第 5 条与「能力边界」表中明确说明：`->middleware()` 作用于**后续**路由，按路由绑定请用 `group(['middleware'=>...])`。

> 详细记录、覆盖范围与未修复项见 `docs/AUDIT_REPORT.md` 第十二轮章节。


### 第十一轮全面审计修复（2 项已实证 bug）

剩余模块清零轮（视图/配置/控制台/日志/Schema/Redis/Memcached/输出缓存/CSRF/Collection/ApiDoc/Generator 等全部逐行通读，2 组最小复现探针实证），仅修复可实证复现的 bug；7 项证伪、5 项潜在问题/环境限制只记录在 `docs/AUDIT_REPORT.md` 第十一轮章节，不改动代码。全量测试 1316/1316 通过（新增 2 条回归测试、9 项断言）。

- **[BUG-01] OPTIONS 预检误用「最后注册路由」的中间件**：`dispatch()` 的 OPTIONS 回退分支读取 foreach 结束后残留的 `$route`，注册 `GET /api/user`、追加拦截中间件、再注册 `GET /other` 后，`OPTIONS /api/user` 被 `/other` 的中间件拒绝（实测 403 BLOCKED，删除末尾路由后为 204）；改为循环内记录首个「URI 命中但方法不匹配」路由的中间件，预检链按「全局 → 该路由」合并。
- **[BUG-02] Request 无法识别 PHP 原生多文件上传结构**：`$_FILES['docs']` 为 `name`/`error` 键值均为数组的转置结构时，`isMultiFileField()` 因「存在 name/error 键」误判为单文件，导致 `files()` 只返回 1 个、`singleFile()` 不抛异常、`hasFile()` 对全未选择字段返回 true、`file()` 产出字段为数组的坏 `Upload`；改为按值为数组判定多文件，新增 `multiFileItems()` 统一展开两种结构，`files()`/`hasFile()`/`file()` 复用（`file()` 取第一个子文件）。

> 详细记录、覆盖文件清单、证伪项与不修复理由见 `docs/AUDIT_REPORT.md` 第十一轮章节。

### 第十轮全面审计修复（4 项已实证 bug）

全模块交叉复核（主代理逐文件通读 core/db/model/view/cache/middleware/log/traits/console 全部类，20+ 组最小复现探针实证），仅修复可实证复现的 bug；7 项证伪、3 项设计观察只记录在 `docs/AUDIT_REPORT.md` 第十轮章节，不改动代码。全量测试 1307/1307 通过（新增 4 条回归测试、9 项断言）。

- **[BUG-01] `QueryBuilder::groupBy()` 多次调用静默覆盖先前分组键**：`groupBy('g')->groupBy('h')` 生成 `GROUP BY h` 丢失第一键，聚合粒度错误（实测 3 组数据返回 2 组）；改为非空时追加列，与 `orderBy()` 语义对齐。
- **[BUG-02] `chunkById()` 已有 DESC 排序时重复读取同一批行且提前终止**：克隆体追加 `ORDER BY id ASC` 与原 `id DESC` 叠加，首列生效导致游标回退（实测 5 行表回调收到 5,4,5 即止，漏掉 1/2/3 行）；克隆体先重置 `orderBy` 再按游标列升序排序。
- **[BUG-03] Blade `@@` 转义失效**：`@@if($x)` 编译为 `@<?php if ($x): ?>`——丢一个 `@` 且生成真实控制结构，单写即 ParseError，与文档承诺的「@@ 原样输出」不符；编译前将 `@@(?=[a-zA-Z])` 换占位 token、结束后还原为单个 `@`（与 emailTokens/verbatim 机制同构）。
- **[BUG-04] Blade `@each` 循环变量泄漏到父模板作用域**：`@each('item',[1,2],'row')` 结束后 `$row` 残留并覆盖父模板同名变量（与 `@include` 隔离语义不一致）；编译产物在循环前记录原值、结束后恢复或 unset，保留 require 语义兼容既有测试。

### 第九轮全面审计修复（1 项已实证 bug）

再次全面审计（子代理工具本轮不可用，主代理手动逐文件深入检查前八轮未逐行覆盖的深层盲区文件：视图/模板、缓存、DB 连接、事件/环境/会话、容器/管道/路由、ORM 模型、核心控制器辅助类等），仅修复可实证复现的 bug；证伪/设计选择/行为差异 8 项只记录在 `docs/AUDIT_REPORT.md`，不改动代码。全量测试 1298/1298 通过（新增 1 条回归测试、4 项断言）。

- **[BUG-01] `Blade @env(...)...@endenv` 缺少结束标签编译导致模板 ParseError**：`@env('production')` 被编译为 `if(...):` 冒号语法，但 `@endenv` 在 statements 表中无映射、原样残留，缺少 `endif;` 闭合 → `Parse error: unexpected end of file, expecting endif`；新增 `'@endenv(?!\w)' => '<?php endif; ?>'` 映射（对比 `@production/@endproduction` 成对存在，属遗漏）。注：第八轮 R7-P-04 曾将其误判为"需功能需求确认，非 bug"，本轮实证推翻。

> 详细记录、覆盖文件清单、证伪项与不修复理由见 `docs/AUDIT_REPORT.md` 第九轮章节。

### 第八轮全面审计修复（10 项已实证 bug）

再次全面审计（4 个并行只读子代理分模块排查盲区 + 主代理逐条实证脚本复核），仅修复可复现的 bug；证伪/设计选择/行为差异 9 项只记录在 `docs/AUDIT_REPORT.md`，不改动代码。全量测试 1294/1294 通过（新增 18 条回归测试）。

- **[BUG-01] `ApiDoc::extractDescription()` 对标准 docblock 提取到星号**：旧正则把 `/**\n * Foo */` 提取为 `*`；改为逐行剥离 `/**`/`*`/`*/` 与 `@` 标签，取首段真实描述。
- **[BUG-02] `SoftDelete::delete()` 软删除后不写回 `deleted_at`**：当前实例 `trashed()` 仍为 false、重复删除不短路；UPDATE 成功后写回时间戳。
- **[BUG-03] `SoftDelete` 静态查询作用域跨模型污染**：单槽全局 `self::$queryScopeInstance` 使子类作用域被父类查询复用而查错表；改为按 `static::class` 分桶存储（同时解决上轮 R7-P-14 潜在问题）。
- **[BUG-04] `ValidationException::getStatusCode()` 恒返 500**：与默认 `code=422` 自相矛盾；声明 `protected int $statusCode = 422`。
- **[BUG-05] `ValidationException::getFirstError()` 遇非字符串元素抛 TypeError**：返回类型 `?string` 遇到 int 首元素触发 TypeError；string 直接返回、int 安全转字符串。
- **[BUG-06] Facade 容器从未接线**：实际请求中 `Cache::get()` 等门面 100% 抛 `Facade container not set`；`Application::registerServices()` 末尾 `Facade::setContainer()` + `clearResolved()`（解决上轮 P-05 对应的门面侧缺失）。
- **[BUG-07] 静态 `config\Config::$items` 生产环境永不加载**：`Request`/`Storage` 直接读取静态 Config 却恒空（`app.url` 返回 NULL）；`loadConfig()` 缓存分支调 `loadCached()`、目录分支调 `Config::load()` 同步静态项（解决上轮 P-05 潜在问题）。
- **[BUG-08] `/about`、`/contact` 路由指向不存在的模板**：`View::render()` 抛 RuntimeException → 500；新增 `app/view/about.php`、`app/view/contact.php`。
- **[BUG-09] `RouteNotFoundException` 声明 404 却渲染为 500**：`renderException()` 硬编码 500；改为读取 `FrameworkException::getStatusCode()` 按真实状态码渲染（含 JSON/HTML 与安全消息白名单）。
- **[BUG-10] `TaggedCache::flush()` 吞掉底层失败恒返回 true**：聚合每个 `flushByTag()` 结果，任一失败即返回 false（解决上轮 R7-P-03 潜在问题）。

> 注：原 `verify_r8.php` 因是纯 CLI 脚本未实例化 Application，误判 BUG-06/07 为失败；实例化应用后验证均通过。详细记录、证伪项与不修复理由见 `docs/AUDIT_REPORT.md` 第八轮章节。

### 第七轮复检审计修复（5 项已实证 bug）

再次全面审计（4 个并行只读子代理分模块排查 + 主代理逐条实证复核），仅修复可复现的 bug；2 项二次证伪、3 项设计选择/行为差异、4 项与上轮重叠的潜在问题只记录在 `docs/AUDIT_REPORT.md`，不改动代码。全量测试 1276/1276 通过。

- **[BUG-01] `Container::make()` 显式传入的类类型参数被容器自动解析覆盖**
  - 现象：`make(Foo::class, ['dep' => $explicit])` 得到的是容器绑定的 `stdClass`，而非显式传入的对象
  - 根因：解析顺序颠倒——先自动解析命名类类型并 `continue`，显式参数分支永远轮不到
  - 修复：循环开始处优先检查 `$parameters`，命中即使用并 `continue`

- **[BUG-02] `HttpException::getStatusCode()` 恒返 500，与 `getHttpStatusCode()` 不一致**
  - 现象：`new HttpException(404)` 的 `getHttpStatusCode()` 为 404，`getStatusCode()` 却为 500
  - 根因：构造函数只设置自身 `$httpStatusCode`，未同步父类 `FrameworkException::$statusCode`
  - 修复：构造时同步 `$this->statusCode = $httpStatusCode`

- **[BUG-03] `QueryBuilder::count()` 忽略 `distinct()`**
  - 现象：`distinct()->select('email')->count()` 对 `a,a,b` 返回 3（应为 2）
  - 根因：`count()` 把 `select` 覆写为 `COUNT(*)`，`DISTINCT` 作用于单行聚合结果无效
  - 修复：单列下沉为 `COUNT(DISTINCT col)`（未显式传列时从 `select` 字段提取，需去反引号）；多列/表达式改用 `SELECT COUNT(*) FROM (SELECT DISTINCT ...)` 子查询去重计数

- **[BUG-04] `Schema::table()` 为 `dropColumn/renameColumn/change` 误加 `ADD COLUMN` 前缀**
  - 现象：`dropColumn('email')` 生成 `ALTER TABLE ... ADD COLUMN DROP COLUMN \`email\``（非法 SQL）
  - 根因：`compileAlter()` 与 SQLite 分支把一切非 `ADD ` 开头的变更串都当作新列定义
  - 修复：新增 `isFullAlterClause()`，识别 `ADD/DROP/RENAME/MODIFY/CHANGE` 完整子句不再加前缀

- **[BUG-05] `bin/console make:model` 生成模板继承不存在的 `core\Model`**
  - 现象：生成的模型含 `use core\Model;`，但 `core/Model.php` 不存在（真实基类为 `model\Model`）
  - 根因：模板字符串硬编码了错误命名空间，与 `Generator.php:81` 已修正的写法不一致
  - 修复：模板改为 `use model\Model;`

- 新增 5 条回归测试（`tests/test_regressions.php`），覆盖上述 5 项，全量测试达 1276/1276 通过。

### 第六轮审计修复（5 项已实证 bug）

全面审计（4 个并行只读子代理 + 主代理逐条实证复核），仅修复可复现的 bug；5 个被证伪的疑似问题与 14 项潜在/存疑问题只记录在 `docs/AUDIT_REPORT.md`，不改动代码。全量测试 1265/1265 通过。

- **[BUG-01] `Middleware::except(['/'])` 无法命中根路径**
  - 现象：根路径 `/` 上 `except=['/']` 白名单失效
  - 根因：`normalizeUri()` 对根路径返回 `'/'`，而 `rtrim('/', '/')` 得到 `''`，恒不相等
  - 修复：`rtrim` 结果为空时回退为 `'/'`

- **[BUG-02] `ValidationException::getFirstError()` 遇空错误数组提前返回 null**
  - 现象：`['email' => [], 'name' => ['name required']]` 返回 `null`，丢失真实错误
  - 根因：`foreach` 首轮即 `return $fieldErrors[0] ?? null`
  - 修复：跳过空/非数组条目，返回首个真实错误，兼容字符串消息格式

- **[BUG-03] `Collection::flatten()` 不展平嵌套 `Collection`**
  - 现象：`[1, [2, new Collection([3,4])]]` 展平后仍含集合对象
  - 根因：仅判断 `is_array()`，`Collection` 实现 `IteratorAggregate` 而非 array
  - 修复：增加 `instanceof self` 分支递归展平，与 Laravel 语义一致

- **[BUG-04] `Env::get()` 对 `$_ENV` 中非字符串值抛 `TypeError`**
  - 现象：`strtolower(): Argument #1 must be of type string, bool given`
  - 根因：`load()` 会把类型化值写入 `$_ENV`，strict_types 下直接传给 `strtolower()`
  - 修复：比较时用 `(string) $val`，返回值保留原始类型

- **[BUG-05] `Config::load()` 加载应用配置目录触发 fatal**
  - 现象：`Cannot redeclare class config\Config`
  - 根因：`glob('*.php')` 包含 `Config.php` 自身，`require` 时重复声明类
  - 修复：与 `Application::loadConfig()` 一致，跳过 `Config.php`

- 新增 5 条回归测试（覆盖上述 5 项），全量测试由 1258 增至 1265 条，全部通过。

### 修复 (HIGH)

本轮审计聚焦中间件执行链路，4 个 HIGH 缺陷集中在 `Router` 的中间件解析/执行处。

- **[HIGH] Router 支持已实例化的对象中间件**
  - 现象：`setGlobalMiddleware([new Cors([...])])` 抛 `RuntimeException: Invalid middleware: object`。而 `core\Pipeline` 本就支持对象形式，同框架两套执行器能力不一致；`docs/ecommerce-full-tutorial.md` 推荐的写法无法工作
  - 根因：`executeMiddleware()` 只处理字符串类名与数组，缺 `is_object` 分支
  - 修复：抽出 `invokeMiddleware()` 统一处理三种形式——已实例化对象（含 `handle()` 方法或可调用）、`ClassName`、`[ClassName, method]`；对象缺 `handle()` 时抛出带类名的明确异常

- **[HIGH] OPTIONS 预检请求经过中间件链**
  - 现象：`OPTIONS /api/user` 返回 204 但**零** `Access-Control-*` 头，`Cors::handle()` 的预检分支成为死代码，所有需预检的跨域请求被浏览器拦截
  - 根因：`Router::dispatch()` 在进入中间件链**之前**就自动应答 OPTIONS
  - 修复：预检改为经 `executeMiddleware()` 短路到 204 兜底处理器；`Cors` 把 CORS 头同时写入返回的 `Response` 对象（而非仅 `header()` 直发），使中间层与测试可经 `getHeaders()` 读取

- **[HIGH] 中间件别名支持 `:参数` 语法**
  - 现象：`Application.php` 注释宣传的 `'throttle:60,1'` 抛 `Invalid middleware: throttle:60,1`
  - 根因：`resolveMiddleware()` 解析别名时直接整体替换，丢弃 `:args` 后缀
  - 修复：解析时按首个 `:` 切分，保留并传递参数后缀；组后缀同样向组内每项传播；`castConstructorArgs()` 按构造函数签名把字符串参数转换为 `int`/`float`/`bool`，避免 strict_types 下 TypeError

- **[HIGH] `Cors` 接受部分配置数组**
  - 现象：`new Cors([])` 或 `new Cors(['allowed_origins' => [...]])` 在构造函数即致命——`TypeError: in_array(): Argument #2 ($haystack) must be of type array, null given`
  - 根因：构造函数用 `$config ?? $defaults`，仅在参数为 `null` 时才用默认值；传入任何非 null 的数组都会丢失其余键
  - 修复：改为 `$config + $defaults` 合并，缺键回退默认

### 修复 (MEDIUM)

- **[MEDIUM] `Middleware::shouldSkip()` 无法被等价路径绕过**
  - 现象：`$except` 白名单对 `POST /api/user` 生效，但同一路由的 `POST //api//user` 未命中
  - 根因：`parse_url('//api//user')` 按 authority-form 解析出 host，得到 `/user`；且未折叠重复斜杠
  - 修复：新增 `normalizeUri()`，先折叠重复斜杠再 `parse_url`，与 `Router::normalizeUri()` 语义对齐
  - 说明：本条修复的是**白名单**（`$except`）的一致性；重复斜杠是否仍能命中路由由 Router 自身的 URI 归一化决定

- **[MEDIUM] `Cors` 在 CLI/测试环境不再产生 header 警告**
  - 现象：`headers already sent` 警告刷屏
  - 修复：新增 `sendHeader()`，在 `PHP_SAPI === 'cli'` 或 `headers_sent()` 时跳过原生发送（CORS 头仍写入 Response 对象）

### 修复 (HIGH，第五轮)

- **[HIGH] `HttpClient` 请求头注入（CRLF）**
  - 现象：实测传入 `['headers' => ["X-A: 1\r\nX-Evil: pwned"]]`，服务端收到**两个独立请求头** `HTTP_X_A=1` 与 `HTTP_X_EVIL=pwned`；头名含 CRLF、`Host` 被覆盖同样可注入
  - 根因：`normalizeHeaders()` 直接拼接 `$name . ': ' . $value`，未剔除 CRLF/NUL
  - 修复：统一剥离 `\r` `\n` `\0`；同时禁止调用方覆盖 `Host` / `Content-Length` / `Transfer-Encoding`
  - 验证：修复后服务端只收到 `HTTP_X_A: 1X-Evil: pwned`（单头），`Host` 保持真实值

- **[HIGH] `HttpClient` `timeout` 静默失效变成「永不超时」**
  - 现象：`timeout => 'abc'`、`null`、`-1` 时 `(int)` 均为 0，而 libcurl 的 `CURLOPT_TIMEOUT=0` 语义是**不设超时**，实测 `timeout='abc'` 打 sleep(6) 端点耗时 6.02s 完整返回
  - 修复：非正数回退到默认 30s；新增 `CURLOPT_CONNECTTIMEOUT`（默认 `min(timeout, 5)`）单独限制连接阶段
  - 验证：`timeout=2` 实测 2.01s 正常超时；`timeout='abc'` 回退到 30s

### 修复 (MEDIUM，第五轮)

- **[MEDIUM] `HttpClient` JSON 编码失败静默发出空请求体**
  - 现象：非法 UTF-8 请求体时 `json_encode(...) ?: ''` 把失败吞成空串，`Content-Type` 仍标 JSON，服务端收到一个**零字节的 POST**且调用方收不到任何错误
  - 修复：`json_encode` 返回 false 时抛 `HttpClientException` 并带上 `json_last_error_msg()`
- **[MEDIUM] `HttpClient` 在 `json=false` 时把数组请求体转成字面量 `"Array"`**
  - 修复：数组请求体配合 `json=false` 时抛 `HttpClientException`，提示改用 `json => true`
- **[MEDIUM] `RequestLogMiddleware` 把明文凭据写进日志**
  - 现象：`/api/user/login?token=SECRET_TOKEN_123&password=hunter2` 被整行记入日志
  - 根因：日志使用 `Request::uri()`（含 query string）
  - 修复：新增 `Request::path()`（剥离 query + 折叠重复斜杠），日志改用 `path()`；`uri()` 行为保持不变以维持 BC
- **[MEDIUM] `Request::header()` 非字符串默认值抛 TypeError**
  - 现象：返回类型声明 `?string` 但 `$default` 是 `mixed`，`header('X-Missing', ['a','b'])` 抛 `Return value must be of type ?string, array returned`
  - 修复：标量默认值转字符串，非标量（数组/对象）收窄为 `null`；同时收窄 `parseHeaders()` 存入的非标量头值
- **[MEDIUM] `Loader::autoload()` 前缀校验缺目录分隔符**
  - 现象：`str_starts_with($realFile, $realBase)` 缺分隔符，存在 `core/` 与 `coreEvil/` 兄弟目录时，命名空间根目录之外的文件可被 `require`
  - 修复：`$realBase` 补 `DIRECTORY_SEPARATOR`；并对类名中的 `.` / `..` / 空段直接跳过
- **[MEDIUM] `Loader` 前缀匹配顺序导致短前缀永久遮蔽长前缀**
  - 现象：先注册的 `core\` 会遮蔽后注册的 `core\traits\`，`addNamespace()` 新增的更具体前缀被静默忽略
  - 修复：`uksort` 按前缀长度降序匹配
- **[MEDIUM] `Macroable` 宏表在兄弟子类间互相污染**
  - 现象：`SubB::flushMacros()` 会清掉 `SubA` 注册的宏
  - 修复：宏表改为按类分层存储，读取时沿类继承链回溯，写入/清空只影响自身层
- **[MEDIUM] `Macroable::mixin()` 对带公开构造器/带参方法的类必崩**
  - 修复：跳过构造器与带必填参数的方法；其余方法照常注册
- **[MEDIUM] `Macroable::__call` 遇静态闭包宏报错**
  - 现象：`Error: Value of type null is not callable`
  - 修复：静态闭包在实例/静态两种调用方式下均正确解包
- **[MEDIUM] `JsonResource::additional()` 同名键静默覆盖包装键**
  - 现象：`additional(['data' => 'OVERRIDDEN'])` 输出 `{"data":"OVERRIDDEN"}`，**资源数据彻底消失**
  - 修复：统一单资源/集合模式的合并顺序为「资源在前、元数据在后」，并对保留包装键抛 `LogicException`（比静默丢数据更安全、更明确）
- **[MEDIUM] `JsonResource::collection()` 对必填构造参数/抽象子类抛底层异常**
  - 修复：抽象类抛带类名的 `LogicException`；带必填构造参数的子类走 `makeForCollection()` 钩子
- **[MEDIUM] `LocalDisk::url()` 不做路径清洗**
  - 现象：`url('../../secret.txt')` 产出 `/uploads/../../secret.txt`，浏览器归一化成 `/secret.txt`（任意站内路径）
  - 修复：复用 `normalizePath()` 的词法校验，并对每个路径段做 `rawurlencode`

### 修复 (LOW，第五轮)

- **[LOW] `LocalDisk::put('')` 泄漏 PHP Warning**
  - 修复：空路径/`.` 直接返回 `false`，并对 `file_put_contents` 加 `@` 抑制
- **[LOW] `LocalDisk::normalizePath()` 的 `$isDir` 是死参数**
  - 修复：移除该参数及其全部调用点
- **[LOW] `Pipeline` 对不存在的中间件类名报「Invalid pipe type: string」**
  - 现象：拼错的类名完全看不出是「类不存在」，误导排障
  - 修复：字符串且类不存在时抛 `Middleware class [X] not found`；同时支持 `'Class::method'` 静态中间件

### 修复 (遗留项收尾)

- **[HIGH] `Request::url()` / `host()` 主机头投毒**
  - 现象：实测 `$_SERVER['HTTP_HOST'] = 'evil.example.com'` 时 `url()` 返回 `https://evil.example.com/reset-password`。找回密码链接、OAuth 回调、分页链接等都会指向攻击者域名
  - 根因：`host()` 无条件返回 `HTTP_HOST`，框架无任何白名单约束
  - 修复：新增 `app.trusted_hosts` 配置（默认 `'*'` 保持既有行为）。支持精确匹配与 `*.example.com` 单层通配；`*.` **不跨点**，故 `a.b.example.com` 不匹配 `*.example.com`。不在白名单内的 Host 被忽略并回落到 `APP_URL` 的主机部分
  - 建议：生产环境显式配置 `APP_TRUSTED_HOSTS` 环境变量
- **[MEDIUM] `RequestLogMiddleware::resolveLogger()` 绑定 PSR-3 logger 时完全静默**
  - 现象：返回类型硬编码 `?Logger` 且方法为 `private`，绑非 `log\Logger` 子类的 logger 会抛 TypeError 并被空 `catch` 吞掉 —— 表现为「日志突然消失」，极难排查
  - 修复：改为 `protected` 并只要求对象具备 `info()`（PSR-3 最小契约）；失败原因写入 `error_log` 而非无声丢弃
- **[MEDIUM] `Request::file()` / `hasFile()` 不支持多文件字段**
  - 现象：`hasFile('docs')` 对 `name="docs[]"` 的多文件字段触发 `Undefined array key "error"` 警告；`file()` 会把整个嵌套数组塞进 `Upload`，产出「看起来正常」的坏对象
  - 修复：新增 `files($key)` 返回全部文件（单文件字段返回长度 1）、`singleFile($key)` 对多文件字段明确抛 `LogicException`；`hasFile()` 改为遍历子文件判断。`file()` 行为保持不变以维持 BC
- **[MEDIUM] `Throttle` 计数文件永不回收**
  - 现象：每个 `(IP, path)` 组合对应一个 `throttle_*.data`，窗口过期后仅在内存中重置计数，文件本身永不删除
  - 修复：新增机会式回收 `maybeSweep()`，以 1/100 概率删除**已过期**的计数文件；未过期与损坏的文件一律保留

### 破坏性变更 (不兼容既有代码)

- **查询链终结方法改为返回模型实例**
  - 变更前：`User::where(...)->fetchAll()` 返回**行数组**，`$hidden` / `$casts` 不生效（实测泄漏明文 password）
  - 变更后：返回 **Model[]**，敏感字段自动隐藏，可直接 `json_encode()`
  - 受影响写法（需改为对象访问）：
    - `$rows[0]['name']`      → `$rows[0]->name`
    - `$row['password']`     → `$row->getAttribute('password')`（注意 `$hidden` 只影响输出，不影响属性）
    - `is_array($row)`       → `$row instanceof \model\Model`
    - `$rows[0]['id']`       → `$rows[0]->id`
  - 需要原始行数组时：`User::where(...)->toBase()->fetchAll()`
  - 内部写入路径（`save()` / `update()` / 关联方法）仍使用裸 `QueryBuilder`，属性往返完整，隐藏字段不会被误清空

- **`Model` 实现 `JsonSerializable`**
  - 此前 `json_encode($model)` 因 `$attributes` 为 protected 会编码成 `{}`；现在与 `toJson()` 一致，自动套用 `$hidden` / `$casts`

- **`app.trusted_hosts` 默认值由 `'*'` 改为 `''`**
  - 变更前：默认不校验 Host 头，`url()` 可被投毒
  - 变更后：默认以 `app.url` 的主机名为白名单，**默认即开启防护**
  - 如需关闭：显式设置 `APP_TRUSTED_HOSTS='*'`

### 新增 (面向使用者的改进)

本轮从「拿这个框架写真实应用」的视角复核，新增 4 项能力并重写 README。

- **`Model::visibleOnly()` — 查询链结果的敏感字段过滤**
  - 问题：`$hidden` 只在 Model 实例的 `toArray()`/`toJson()` 生效；`Model::where()->first()`/`fetchAll()` 返回**裸数组**，实测直接输出会泄漏明文 password
  - 新增：`User::visibleOnly($rows)` 在输出前套用 `$hidden`

- **`Model::hydrate()` — 查询结果批量转为模型实例**
  - 新增：让 `User::where(...)->fetchAll()` 与 `User::find(...)` 行为一致（都返回 Model，`$hidden` / `$casts` / 访问器全部生效）

- **`Model::withRelation()` — 真正生效的关联批量预加载**
  - 问题：`with()` 只把关联挂在**随后会被丢弃**的原型实例上，拼进查询链完全无效；`__get` 也不触发惰性加载 —— 实测关联功能几乎不可用。原测试只覆盖了内存实例，未覆盖真实 DB 查询
  - 新增：`Post::withRelation($rows, 'author', 'belongsTo', 'author_id', 'id')`，一次 `whereIn` 查询完成批量注入（实测 200 行关联 0.2 ms）
  - 配套：`protected ?string $authorModel = Author::class;` 可避免为推断类名而多查一次

- **`Model::$timestamps` — 可关闭自动时间戳**
  - 问题：`syncTimestamps()` 无条件写入 `created_at`/`updated_at`，表无这两列时 `create()` 直接抛 `table X has no column named created_at`，且无任何关闭开关
  - 新增：`protected bool $timestamps = false;`

- **README 重写**
  - 新增「优势与不足」对照表与「使用前必读」章节，如实说明 6 处易踩的坑
  - 修正错误示例：`Post::with('author')` 静态调用会抛 `Non-static method cannot be called statically`
  - 修正过期数字：测试数 781 → 1218，审计轮次 6 → 7

### 已知行为 (非缺陷)

- **`Model` 静态化对子类覆盖的兼容性代价**：子类若以**实例方法**覆盖父类的静态方法（如 `public function create()` 覆盖 `Model::create()`），PHP 在**编译期**抛 `Cannot make static method ... non static`，无法用 try/catch 捕获。这是静态化改造的固有 BC 变更，需同步子类改为静态方法签名。
- **`Response::download()` 不会因输出缓冲而全量物化**：实测 16 MB 文件在 `Application::run()` 的 `ob_end_flush()` 路径下 peak 内存增量为 0，`readfile` 保持流式写入。

### 遗留 (无)

第五轮遗留的 4 项已全部修复：`resolveLogger()` logger 抽象边界、`Request::url()` 主机头投毒、`Request::file()` 多文件字段、`Throttle` 计数文件回收。

### 测试

- 累计新增回归测试覆盖：中间件对象/别名参数/OPTIONS 预检/`$except` 归一化、CRLF 注入/JSON 编码失败/数组请求体/timeout 校验、日志凭据剥离、`header()` 默认值收窄、`Request::path()`、Loader 前缀与分隔符、Macroable 宏隔离、`JsonResource` 包装键保护与集合实例化、`LocalDisk` 路径清洗、`Pipeline` 错误信息、PSR-3 logger 兼容、`trusted_hosts` 白名单、多文件上传、Throttle 文件回收
- 全量测试 **1194/1194 通过**，全项目 `php -l` 无错误

## [2.15.9] - 2026-08-02

### 现代化 (MEDIUM)

本轮新增 4 个现代化模块：API Resource、事件订阅者类、HTTP 客户端、多盘文件存储，保持零依赖。

- **[MEDIUM] 新增 API Resource（JsonResource）**
  - 现象：控制器返回 JSON 时直接 echo 模型字段，数据层与表现层耦合；同一模型在不同接口需要不同字段输出时需重复编写转换逻辑
  - 新增：抽象基类 `core\JsonResource`，子类重写 `toArray($request)` 定义输出字段；`resolve()` 输出 `['data' => [...], ...meta]`；支持 `with($request)` 默认附加元数据、`additional()` 链式追加、`$wrap = null` 关闭包装、`static::collection($items)` 集合模式
  - 集成：`response($request, $status)` 直接返回 `\core\Response::json`，可与现有控制器链路无缝衔接；自动适配实现 `toArray()` 的对象（如 Model）

- **[MEDIUM] 新增事件订阅者类（EventDispatcher::subscribeClass）**
  - 现象：`subscribe(object)` 仅支持显式实现 `subscribe(EventDispatcher)` 方法的对象，类名注册与自动发现缺失，订阅者需手写每条 `listen()` 调用
  - 新增：`EventDispatcher::subscribeClass(string $class)`，优先识别静态 `getSubscribedEvents()` 返回的事件映射（支持 `'event' => 'method'`、`'event' => ['method', priority]`、`'event' => [['m1', p1], ['m2', p2]]` 三种形式）；无显式声明时反射 public 方法，`on{EventName}` 自动转 `event.name`（如 `onUserCreated` → `user.created`）
  - 跳过构造函数、下划线开头方法、父类继承方法；监听器签名为 `function(string $event, mixed ...$payload): mixed`

- **[MEDIUM] 新增 HTTP 客户端（HttpClient / HttpResponse）**
  - 现象：框架无内置 HTTP 客户端，调用外部 API 需手写 cURL 或引入 Guzzle 等第三方库，违反零依赖原则
  - 新增：`core\HttpClient` 基于 ext-curl 封装，支持 `get/post/put/patch/delete`、JSON 请求体（array 自动编码 + Content-Type）、自定义头、超时、`throw` 选项（HTTP ≥ 400 抛 `HttpClientException`）、`query` URL 查询参数；curl 不可用时抛 `HttpClientException`
  - 新增：`core\HttpResponse` 提供 `status()/ok()/failed()/headers()/header()/body()/json()`；多值响应头（如 `Set-Cookie`）以数组形式存储，`header()` 返回首个值；`json()` 解析失败抛 `RuntimeException`
  - 新增：`core\HttpClientException` 携带可选 `HttpResponse`，便于错误处理时获取响应体

- **[MEDIUM] 新增多盘文件存储（Storage / LocalDisk）**
  - 现象：框架无统一文件存储抽象，上传与文件操作散落各处，多盘（local/public/s3）切换与路径遍历防护需在每个调用点重复实现
  - 新增：`core\Storage` 多盘管理，配置文件 `app/config/storage.php`（默认盘 + disks 列表，含 local/public/s3 stub）；`disk($name)` 按名称取盘，不传参使用默认盘；盘实例级缓存（同 Storage 实例同盘名复用）
  - 新增：`core\Disk` 接口与 `core\LocalDisk` 实现，支持 `put/get/exists/delete/url/files/directories`；`put` 接受字符串或流资源；`put` 自动创建父目录；`url()` 在无 URL 配置时抛异常
  - 安全：词法分析剥离 `.`/`..` 段，路径遍历直接抛 `InvalidArgumentException`；不依赖 `realpath`，对尚未创建的文件/目录也能正常工作

### 测试 (Tests)

- 新增 25 项回归测试，覆盖 4 个新模块
- 测试总数：889 → 968，全部通过

### 文档 (Documentation)

- README badge 版本 `2.15.8` → `2.15.9`，测试数 `889/889` → `968/968`
- docs/quick-start.md 版本号 `v2.15.8` → `v2.15.9`
- docs/testing-guide.md 测试断言数 `889` → `968`

## [2.15.8] - 2026-08-02

### 现代化 (HIGH)

本轮引入两项 PHP 8 现代化特性：Attribute 路由与 FormRequest 自动验证，保持零依赖。

- **[HIGH] 新增 PHP 8 Attribute 路由**
  - 现象：路由只能在 `app/route/*.php` 文件中命令式注册，控制器与路由定义分离，维护时需在两处来回切换；缺乏现代 PHP 8 attribute 声明式路由能力
  - 新增：`core\attributes\Route` 及 `Get`/`Post`/`Put`/`Patch`/`Delete`/`Options` 语法糖 attribute，可在控制器方法上直接声明路由；支持类级 `#[Route(prefix: '/api', middleware: ['cors'])]` 声明公共前缀与中间件
  - 新增 `Router::registerController()` 扫描控制器类方法 attribute 并注册路由，`Router::scanControllerDirectory()` 批量扫描目录；`Application::run()` 加载路由文件后自动扫描 `app/controller/`，与 route 文件定义的路由共存
  - 仅注册直接声明于本类的 public 方法（`getDeclaringClass()` 校验），避免继承的 `Controller` 公共方法被误注册

- **[HIGH] 新增 FormRequest 表单请求自动验证**
  - 现象：控制器内需手动调用 `Validate` 并处理错误响应，验证逻辑与业务逻辑耦合；框架异常（`HttpException`/`ValidationException`）经 `Application::handleException` 一律渲染为 500，无法正确反映 403/422 等状态码
  - 新增抽象基类 `core\FormRequest`（继承 `Request`），子类定义 `rules()`/`authorize()`/`messages()`；`Router::executeHandler` 检测到 FormRequest 子类参数时自动实例化并调用 `validateResolved()`：`authorize()` 失败抛 `HttpException(403)`，规则校验失败抛 `ValidationException`
  - `Application::handleException` 新增 `ValidationException`→422 JSON、`HttpException`→对应状态码 JSON 渲染分支，其他异常仍走 500 兜底

## [2.15.7] - 2026-08-02

### 逻辑修复 (LOW)

本轮针对 7 项 LOW 级逻辑缺陷进行修复，提升框架在边缘场景下的一致性与内存效率。

- **[LOW] Request::parseHeaders 头名格式不规范**
  - 现象：`parseHeaders()` 把 `HTTP_X_REQUESTED_WITH` 存为 `X_REQUESTED_WITH`（全大写下划线），与 HTTP 标准 `X-Requested-With` 不一致，`headers()` 返回的格式不适合直接透传给下游
  - 修复：新增 `normalizeHeaderKey()`，存储与查找统一转为标准格式（下划线转连字符 + Title-Case，如 `X-Requested-With`、`Content-Type`）；`header()` 查找大小写/分隔符无关

- **[LOW] Router::executeHandler 用 isset 导致 false/null 路由参数被跳过**
  - 现象：`isset($params[$paramName])` 在参数值为 `null` 时返回 false，导致控制器方法收不到显式传入的 null/false 值，转而走类型注入或默认值分支，甚至抛 "Unable to resolve parameter"
  - 修复：改为 `array_key_exists($paramName, $params)`，仅判断键是否存在，允许 false/null 值被原样传递

- **[LOW] Response::download 全文件读入内存**
  - 现象：`download()` 用 `file_get_contents()` 一次性读取整个文件到 `$content`，大文件下载会撑爆内存
  - 修复：新增 `$filePath` 属性，`download()` 不再读内容、改用 `filesize()` 设置 `Content-Length`；`send()` 检测 `$filePath` 非空时调用 `readfile()` 流式输出

- **[LOW] Model::castAttribute 'array' cast 把 null 转为 []**
  - 现象：`'array'` cast 对 `null` 值返回 `[]`，与 `'json'` cast（保留 null）不一致，且丢失"该字段为空"与"该字段未设置"的语义区分
  - 修复：`null` 保留为 `null`，与 `'json'` 行为对齐；非 null 值仍走 JSON 解码

- **[LOW] EventDispatcher::dispatch 把异常塞进 results 数组**
  - 现象：监听器抛异常时，`dispatch()` 把异常对象存入 `$results[]`，调用方需额外过滤 `Throwable`，且与 `until()` 的 `catch + continue` 行为不一致
  - 修复：异常改为 `error_log` 记录后 `continue`，不写入 results，与 `until()` 对齐

- **[LOW] Application::run() 对 null/false 返回 500**
  - 现象：处理程序返回 `null`/`false` 时被当作错误输出 `500 Internal Server Error`，但控制器可能有意返回 null 表示无响应体
  - 修复：`null`/`false` 改为输出空 `200` 响应；其他非法类型（int/float/true/无 `__toString` 的对象）仍走 500 兜底

- **[LOW] Env::load() $_ENV 存字符串与 $vars 类型化值不一致**
  - 现象：`$_ENV[$key]` 存原始字符串 `$originalValue`，而 `self::$vars[$key]` 存类型化值（bool/null），直接读 `$_ENV` 的下游代码拿到的是 `"true"` 而非 `true`
  - 修复：`$_ENV[$key] = $value`（类型化，与 `$vars` 一致），`putenv()` 仍用 `$originalValue`（putenv 仅接受 string）

### 测试 (Tests)

- 新增 7 项回归测试，覆盖上述全部 7 项修复
- 测试总数：828 → 855，全部通过

### 文档 (Documentation)

- README badge 版本 `2.15.6` → `2.15.7`，测试数 `828/828` → `855/855`
- docs/quick-start.md 版本号 `v2.15.6` → `v2.15.7`
- docs/testing-guide.md 测试断言数 `828` → `855`

## [2.15.6] - 2026-08-02

### 逻辑修复 (MEDIUM)

本轮针对 6 项 MEDIUM 级逻辑缺陷进行修复，提升框架在边缘场景下的健壮性与一致性。

- **[MEDIUM] Model::delete() 支持无参删除当前实例**
  - 现象：`delete(int|string $id)` 强制要求传入主键，无法删除已加载的模型实例（如 `$model->delete()`）
  - 修复：签名改为 `delete(int|string|null $id = null)`，`$id` 为 null 时使用 `$this->attributes[$primaryKey]`；当前实例无主键时抛 `RuntimeException`
  - 兼容：`deleteById()` 与 `__callStatic` 静态调用 `Model::delete($id)` 行为不变

- **[MEDIUM] Model::firstOrCreate() 不再污染当前实例**
  - 现象：`firstOrCreate` 内部调用 `$this->create($data)`，`create()` 会重写 `$this->attributes`，导致调用方实例的状态被污染
  - 修复：改为 `(new static())->create($data)`，使用全新实例执行创建，当前实例 attributes 保持不变

- **[MEDIUM] Container::build() 支持 PHP 8 union type**
  - 现象：`build()` 仅处理 `ReflectionNamedType`，遇到 `A|B` 形式的 union 类型参数时无法自动解析
  - 修复：增加 `ReflectionUnionType` 处理分支，遍历子类型逐个尝试 `get()`，首个可解析的即用；intersection type 暂不支持，走默认值

- **[MEDIUM] Validate 移除 unique/exists 桩方法**
  - 现象：`validateUnique`/`validateExists` 直接抛 `RuntimeException`，调用方无法通过 `validate()` 返回值判断失败
  - 修复：移除两个桩方法，让 `unique`/`exists` 走未知规则路径（触发 `E_USER_WARNING` + 记录错误），与拼写错误处理一致；需 DB 的规则由用户自定义
  - 测试：原 "Validate - Unique Rule Throws" 改为 "Validate - Unique Rule Treated As Unknown"

- **[MEDIUM] Request::isSecure() 尊重可信代理 X-Forwarded-Proto**
  - 现象：`scheme()` 仅检查 `$_SERVER['HTTPS']`，反向代理（如 Nginx TLS 终止）转发的不带 HTTPS 标志的请求会被误判为 http
  - 修复：新增 `isSecure()` 实例方法与 `isSecureFromServer()` 静态方法，当 `REMOTE_ADDR` 在 `trustedProxies` 中且 `X-Forwarded-Proto` 为 https 时判定为安全；`scheme()` 改用 `isSecure()`
  - 联动：`Session::start()` 的 session cookie `secure` 标志改用 `Request::isSecureFromServer()`，与 Request 共享可信代理判断逻辑

- **[MEDIUM] Router::matchRoute urldecode 路由参数**
  - 现象：URL 中编码的参数（如 `/users/john%20doe`）传递给控制器时仍为 `john%20doe`，控制器收到未解码的值
  - 修复：`preg_match` 成功后对每个命名参数值执行 `urldecode()`，与 `Router::route()` 的 `urlencode` 形成往返一致

### 测试 (Tests)

- 新增 7 项回归测试，覆盖上述全部 6 项修复
- 同步 SoftDelete trait 的 `delete()` 签名以兼容新的可选参数
- 测试总数：821 → 828，全部通过

### 文档 (Documentation)

- README badge 版本 `2.15.5` → `2.15.6`
- README 示例代码版本号同步至 `2.15.6`
- docs/quick-start.md 版本号 `v2.15.5` → `v2.15.6`

## [2.15.5] - 2026-08-02

### 生产稳定版 (Production Stable Release)

经过 6 轮系统性安全与缺陷审计，LightPHP 正式标记为**生产稳定版**。所有核心模块均通过代码审查与回归测试，805 项测试全部通过。

#### 审计总结 (Audit Summary)

| 轮次 | 审计范围 | 修复 bug 数 | 状态 |
|------|---------|-----------|------|
| R1 | 核心（Container/Router/Request/Response/Application 等） | 多个 | ✅ 完成 |
| R2 | 数据库层（Connection/QueryBuilder/Schema/Blueprint/Migration） | 多个 | ✅ 完成 |
| R3 | 缓存/Session/Cookie（FileCache/Memcached/Redis/TaggedCache/Cookie） | 多个 | ✅ 完成 |
| R4 | 中间件/安全层（CSRF/CORS/Throttle/Upload/Hash/Captcha） | 2 | ✅ 完成 |
| R5 | 视图/事件/管线（Blade/Smarty/View/EventDispatcher/Pipeline/Collection） | 0 | ✅ 完成（无 bug） |
| R6 | 控制台/工具/Trait（Console/Command/Generator/Logger/Macroable/SoftDelete/HasModelEvents） | 0 | ✅ 完成（无 bug） |

### 文档 (Documentation)

- README 新增 `stability-stable` 徽章，标记项目为生产稳定版
- README 标语由「可商用」更新为「生产就绪」，并新增 6 轮审计说明
- README badge 版本 `2.15.4` → `2.15.5`
- README 示例代码版本号同步至 `2.15.5`
- docs/quick-start.md 版本号 `v2.15.4` → `v2.15.5`

### 测试 (Tests)

- 测试总数：**805 项断言全部通过**（与 2.15.4 一致，无新增代码改动）

## [2.15.4] - 2026-08-02

### 第4轮审计缺陷修复 (Round 4 Bug Fixes — 中间件/安全层)

- **[MEDIUM] Captcha::generate() 的 finally 块重置 $ttl 破坏用户配置** — `generate()` 不使用 `$ttl`，但 `verify()` 使用。finally 块中 `self::$ttl = 300;` 会把用户之前通过 `Captcha::ttl(600)` 设置的有效期重置回默认 300 秒，导致验证码按默认 300 秒过期而非用户配置。典型流程：`ttl(600)` → `generate()` → finally 重置 `ttl=300` → `verify()` 用 300 而非 600。修复：从 finally 块移除 `self::$ttl = 300;`，仅重置 generate-time 视觉配置（`$width`/`$height`/`$length`/`$chars`），保留 verify-time 的 `$ttl`
- **[LOW] Captcha::createImage() 调用 imagedestroy() 在 PHP 8.5 已弃用** — PHP 8.0+ GD 图像对象由 PHP 自动管理，`imagedestroy()` 自 PHP 8.0 起为 no-op，自 PHP 8.5 起触发 `PHP Deprecated: Function imagedestroy() is deprecated`。修复：移除 `createImage()` 中两处 `imagedestroy($image)` 调用（ob_start 失败的错误路径与正常输出捕获后）

### 测试 (Tests)

- 新增 1 个第4轮审计回归测试：Captcha `generate()` 不破坏用户配置的 ttl（`ttl(0)` → `generate()` → `verify()` 应仍禁用过期检查）
- 测试总数：804 → **805 项断言全部通过**
- 已审查无 bug 的文件：CsrfMiddleware（hash_equals + fail-closed）、Cors（origin sanitize + 通配符/凭证互斥校验 + Vary）、Throttle（flock 原子性 + expire 重置）、Middleware base（通配符匹配）、Upload（危险扩展名黑名单 + realpath 防遍历 + is_uploaded_file）、Hash（AES-256-GCM + random IV）、OutputCache（session-aware key + safe header 白名单）、RequestLogMiddleware

### 文档 (Documentation)

- README badge 版本 `2.15.3` → `2.15.4`，测试数同步至 805
- README 示例代码版本号同步至 `2.15.4`
- docs/quick-start.md 版本号 `v2.15.3` → `v2.15.4`
- docs/testing-guide.md 测试数同步至 805 项断言

## [2.15.3] - 2026-08-02

### 第3轮审计缺陷修复 (Round 3 Bug Fixes — 缓存/Session/Cookie 层)

- **[HIGH] FileCache::attachTag()/flushByTag() 不检查 flock 返回值** — `flock($fp, LOCK_EX)` 直接调用未检查返回值，锁失败时仍读写标签文件，并发场景下可导致 tag 文件损坏。修复：检查 `flock()` 返回值，失败时 `error_log` 记录并安全返回（attachTag 返回 void，flushByTag 返回 false），不再继续操作未加锁的文件
- **[MEDIUM] MemcachedCache::set() 负 TTL 行为不一致** — 与 FileCache/RedisCache 不一致：其他驱动把 TTL<=0 视为永久，MemcachedCache 直接透传负数给 `memcached->set()`，行为未定义（可能立即过期或报错）。修复：负 TTL 归一化为 0（永久），与其他驱动行为对齐
- **[MEDIUM] MemcachedCache::get()/pull() 非 NOTFOUND 错误误返 false** — 仅检查 `RES_NOTFOUND`，服务器错误/网络错误时 `$value=false` 被当作存储值返回而非 `$default`，调用方无法区分"值就是 false"与"读取出错"。修复：改为检查 `!== RES_SUCCESS` 返回 `$default`，与 `has()` 一致
- **[MEDIUM] TaggedCache::setMany() 部分失败时漏打标签** — `store->setMany()` 返回 false 时跳过 `tagKey`，但已成功写入的 key 不被标记，`flush()` 时漏删造成缓存泄漏。修复：始终对 `$values` 中所有 key 调用 `tagKey`，与 `set()` 单 key 行为一致
- **[LOW] Cookie::set() json_encode 失败静默写空 cookie** — `json_encode` 失败返回 false，`(string)false=''` 静默设置空 cookie，用户无感知。修复：`json_encode` 失败时 `return false`，让调用方感知失败
- **[LOW] FileCache::read() unlink-on-expire 与 set() rename 竞态** — A 读到过期文件→B 通过 `set()` 的 `rename()` 写入新文件→A `unlink` 删除 B 的新文件（TOCTOU）。修复：`unlink` 前重读文件内容与首次读取的原始内容比对，仅当内容未变时才删除，避免误删并发写入的新数据

### 测试 (Tests)

- 新增 3 个第3轮审计回归测试：TaggedCache setMany 部分失败仍打标签、Cookie set json_encode 失败返回 false、FileCache read 过期文件被删除
- MemcachedCache bug（负 TTL、非 NOTFOUND 错误）因需 memcached 服务，通过代码审查验证
- FileCache attachTag/flushByTag flock 检查因锁失败难模拟，通过代码审查验证
- 测试总数：798 → **804 项断言全部通过**

### 文档 (Documentation)

- README badge 版本 `2.15.2` → `2.15.3`，测试数同步至 804
- README 示例代码版本号同步至 `2.15.3`
- docs/quick-start.md 版本号 `v2.15.2` → `v2.15.3`
- docs/testing-guide.md 测试数同步至 804 项断言

## [2.15.2] - 2026-08-02

### 第2轮审计缺陷修复 (Round 2 Bug Fixes — 数据库层)

- **[HIGH] Connection::beginTransaction() 嵌套事务触发 TypeError** — SAVEPOINT 分支通过 `PDO::exec()` 返回受影响行数 `int 0`，但方法签名声明返回 `bool`，PHP 严格类型检查直接抛 `TypeError: Return value must be of type bool, int returned`，导致**嵌套事务完全不可用**。修复：SAVEPOINT 分支显式 `$result = true`，不再透传 `exec()` 的 int 返回值
- **[MEDIUM] Blueprint::onDelete()/onUpdate() 在无前置 FOREIGN KEY 命令时静默 no-op** — 用户调用 `onDelete('CASCADE')` 期望附加到外键约束，但若前面没有 `foreign()->references()->on()`，原实现 `str_contains(..., 'FOREIGN KEY')` 检查失败后静默跳过，用户以为已设置但实际未生效，导致外键约束缺失级联行为。修复：检测到无前置 FOREIGN KEY 时抛 `RuntimeException`
- **[MEDIUM] Blueprint::unique()/index() 在无前置列定义时静默 no-op** — 独立调用 `unique()` / `index()`（未先调用列定义方法）时，`lastColumn === null` 分支静默跳过，用户以为添加了索引但实际未添加。修复：检测到无前置列时抛 `RuntimeException`
- **[MEDIUM] Schema::table() 空变更生成非法 ALTER SQL** — 回调中未添加任何列或命令时，`compileAlter()` 生成 `ALTER TABLE \`tbl\``（无内容），触发底层 SQL 错误（如 SQLite 的 `incomplete input`），错误信息晦涩。修复：编译期检测空变更并抛 `RuntimeException`，给出明确提示

### 测试 (Tests)

- 新增 5 个第2轮审计回归测试：Connection 嵌套事务返回 bool、Blueprint onDelete/onUpdate 无 FK 抛异常、Blueprint onDelete/onUpdate 正常附加、Blueprint unique/index 无前置列抛异常、Schema::table() 空变更抛异常
- 测试总数：781 → **798 项断言全部通过**

### 文档 (Documentation)

- README badge 版本 `2.15.1` → `2.15.2`，测试数同步至 798
- README 示例代码版本号同步至 `2.15.2`
- docs/quick-start.md 版本号 `v2.15.1` → `v2.15.2`
- docs/testing-guide.md 测试数同步至 798 项断言

## [2.15.1] - 2026-08-02

### 第1轮审计缺陷修复 (Round 1 Bug Fixes)

- **[HIGH] Application::run() 对无 __toString 的对象抛 TypeError** — 处理程序返回无 `__toString` 的对象（如 `stdClass`）时，原 `echo (string) $result` 触发 `TypeError`，被 catch 后渲染 500 页面但丢失原始上下文。修复：将对象/数值类型统一走 500 兜底分支，仅对 `is_string` 和有 `__toString` 的对象尝试字符串化
- **[HIGH] Request 原始 body `'0'` 被吞掉** — 构造函数 `file_get_contents('php://input') ?: ''` 使用 `?:` 短路运算，请求体为 `'0'` 时被替换为空字符串，导致 JSON `'0'` 或文本 `0` 无法被解析。修复：改用 `=== false ? '' : $raw` 显式判 false
- **[HIGH] Validate 未知规则静默放行** — `applyRule()` 对未知的规则名（如拼写错误 `requried`）仅触发 `E_USER_WARNING` 但不写入 `errors`，导致校验通过，存在安全风险。修复：同时记入 `$this->errors[$field][]`，校验结果为失败
- **[MEDIUM] Request::url() 端口重复** — 当 `HTTP_HOST` 已含端口（如 `example.com:8080`）时，`url()` 再次追加 `:8080`，生成 `http://example.com:8080:8080/...`。修复：检测 host 已含 `:` 时不再追加端口
- **[MEDIUM] Router::matchRoute 缓存无效正则** — 编译失败的正则被写入 `$compiledRoutes` 缓存，导致后续对同一 pattern 的所有匹配永久失败。修复：编译后用 `@preg_match($regex, '')` 探测可编译性，失败则不缓存并返回 false
- **[MEDIUM] Router::route() 不支持自定义正则含花括号** — `preg_replace_callback` 模式 `[^}]*` 在首个 `}` 处停止，导致 `{id:[0-9]{3}}` 无法被识别替换。修复：改用 `(?:[^{}]|\{[^{}]*\})*` 支持 1 层嵌套花括号
- **[MEDIUM] Validate min/max/between/size 小数边界被截断** — `(int) $params[0]` 把 `min:0.5` 截为 `min:0`，数值 0.3 错误通过校验。修复：数值比较路径使用 `(float)` 转换，长度/计数路径仍用 `int`
- **[LOW] Application::handleException 视图渲染失败时 ob_end_clean 警告** — `ob_start` 失败时 catch 块仍调用 `ob_end_clean`，产生 Warning。修复：记录 `$obLevel`，仅清理超过该级别的缓冲层

### 测试 (Tests)

- 新增 8 个第1轮审计回归测试：Request body '0' 保留、Application 无 __toString 对象兜底、Validate 未知规则失败、Validate 小数边界（min/between/size）、Request url() 端口去重、Router 无效正则不污染缓存、Router route() 花括号正则
- 测试总数：766 → **781 项断言全部通过**

### 文档 (Documentation)

- README badge 版本 `2.15.0` → `2.15.1`，测试数同步至 781
- docs/quick-start.md 版本号 `v2.15.0` → `v2.15.1`
- docs/testing-guide.md 测试数同步至 781 项断言

## [2.15.0] - 2026-08-02

### 缺陷修复 (Bug Fixes)

- **[HIGH] Captcha 缺少过期检查导致重放攻击** — `verify()` 仅校验码值不校验生成时间，验证码可无限期重放。修复：新增 `$ttl`（默认 300 秒）属性，`generate()` 记录生成时间到 Session，`verify()` 比对当前时间与生成时间，超时自动清理并返回 `false`；新增 `ttl()` 静态方法支持配置过期秒数，`ttl=0` 可禁用过期检查（不推荐）
- **[HIGH] QueryBuilder `sanitizeColumn` 接受非法列名生成无效 SQL** — 列名含空段（`table..col`、`.col`、`col.`）或多于两段（`a.b.c`）时原实现静默返回原始字符串，可能生成非法 SQL 并绕过防护。修复：分段空值检查并抛出 `InvalidArgumentException`，多于两段同样拒绝；同时移除"回退返回原值"分支以杜绝 SQL 注入隐患
- **[MEDIUM] Hash `setApplicationKey` 空密钥回归阻断 Application 启动** — 上一轮加固使空 `APP_KEY` 在 `setApplicationKey` 中抛异常，导致 CLI、测试及不使用加密功能的场景无法启动。修复：允许传入空字符串，将密钥校验延后到实际加解密时由 `getKey()` 抛出
- **[MEDIUM] Application `handleException` 二次崩溃风险** — 异常处理器中 `$this->container->get('request')->ip()` 在容器/请求状态异常时本身抛异常，导致错误页渲染失败。修复：包裹 try-catch 并回退到 `$_SERVER['REMOTE_ADDR']`
- **[MEDIUM] FileCache `increment/decrement` 忽略 `flock` 返回值** — `flock($fp, LOCK_EX)` 失败时仍继续读写，并发场景下丢失更新。修复：检查 `flock` 返回值，失败时回退到 `incrementFallback`/`decrementFallback`
- **[MEDIUM] Session `regenerate` 在 headers 已发送时产生警告** — `session_regenerate_id` 在 headers 已发送时返回 `false` 并触发 Warning。修复：增加 `headers_sent()` 守卫，已发送时直接返回，避免噪音
- **[LOW] Env `load` 不支持 bash 风格 `export KEY=value`** — `.env` 文件使用 `export` 前缀时键名解析错误。修复：识别并剥离 `export ` 前缀
- **[LOW] Router `matchRoute` 静默吞掉正则错误** — `preg_last_error()` 非 `PREG_NO_ERROR` 时直接返回 `false` 无日志，难以排查。修复：通过 `error_log` 记录错误码、模式与 URI
- **[LOW] Container `isInstantiable` 未复用反射缓存** — 每次 `has()` 都重新构建 `ReflectionClass`，性能浪费。修复：复用 `$reflectionCache`

### 测试 (Tests)

- 新增 9 个第九轮修复回归测试：Captcha 过期/ttl=0、Env export 语法、QueryBuilder 双点号列名、Hash 空密钥不阻断启动、FileCache flock 失败回退、Session regenerate 安全、Router 无效正则返回 false、Container 反射缓存复用、Container build 复用反射缓存
- 测试总数：729 → **766 项断言全部通过**

### 文档 (Documentation)

- README badge 版本 `2.14.0` → `2.15.0`，测试数同步至 766
- README 示例代码版本号同步至 `2.15.0`
- docs/quick-start.md 版本号 `v2.14.0` → `v2.15.0`
- docs/testing-guide.md 测试数同步至 766 项断言

## [2.14.0] - 2026-07-01

### 测试覆盖补全 (Test Coverage)

- **Loader** — 新增 3 个测试：register 幂等性、autoload 安全返回、addNamespace 注册
- **helpers** — 新增 6 个测试：env 默认值/设置值、collect 实例、value 普通值/闭包、route 异常
- **Upload** — 新增 8 个测试：构造获取方法、危险扩展名检测、双扩展名绕过、安全扩展名、链式方法、非上传文件 validate、错误码检测、file 静态方法
- **Logger** — 新增 9 个测试：基本写入、消息插值、级别过滤、setLevel/log 拒绝无效级别、所有 PSR-3 级别、clear 清除/无效日期、换行符替换
- **Captcha** — 新增 6 个测试：verify 空码/正确/大小写/错误、配置方法、generate 生成（GD 不可用时跳过）
- **Generator** — 新增 7 个测试：tableToModelName/tableToControllerName 转换、generateModel/generateController 代码生成、generateResourceRoutes、无效表名、多下划线
- **Controller** — 新增 5 个测试：json 响应、success 统一格式、error 统一格式、redirect 302、notFound 404

### 增强 (Enhancements)

- **Connection 多驱动支持** — 新增 SQLite 驱动支持，`connect()` 根据 `driver` 配置构建 DSN；支持自定义 PDO options 合并（SSL/TLS、超时、持久连接）
- **database.php 配置增强** — 新增 SQLite 连接配置、MySQL collation/engine/strict 选项、PDO options 数组（含 SSL 占位注释）
- **app.php 配置增强** — 新增 `url`、`asset_url`、`cipher`、`locale`、`fallback_locale`、`providers` 等生产配置项

### 文档 (Documentation)

- 新增 `docs/deployment.md` — 部署指南（环境要求、Nginx/Apache 配置、权限、PHP 配置、HTTPS、检查清单）
- 新增 `docs/security.md` — 安全指南（SQL 注入/XSS/CSRF/文件上传/加密/会话/CORS/限流/路径遍历防护）
- 新增 `docs/middleware-guide.md` — 中间件指南（洋葱模型、创建/注册/分组、内置中间件、自定义示例）
- 新增 `docs/orm-guide.md` — ORM 与数据库指南（配置、查询构建器、Model、关联、软删除、事件、事务、迁移）
- README badge 版本 `2.13.0` → `2.14.0`，测试数同步至 729
- docs/quick-start.md 版本号 `v2.13.0` → `v2.14.0`
- docs/testing-guide.md 测试数同步至 729 项断言

## [2.13.0] - 2026-06-30

### 缺陷修复 (Bug Fixes)

- **[HIGH] Connection `transactionLevel` 与 PDO 状态失同步** — PDO 隐式回滚（如死锁导致的 server-side rollback）后 `transactionLevel` 仍 >0，后续 `commit()`/`rollback()` 引用不存在的事务层级。修复：`beginTransaction()`/`commit()`/`rollback()` 中通过 `pdo->inTransaction()` 重新同步 `transactionLevel`
- **[MEDIUM] Session `headers_sent` 静默失败导致重试循环** — `start()` 在 headers 已发送时无法启动会话但 `$started` 保持 `false`，后续调用重试无效；`flush()` 中 `setcookie()` 未检查 `headers_sent()` 触发警告。修复：headers 已发送时标记 `$started=true` 并初始化 `$_SESSION`，`setcookie()` 前增加 `headers_sent()` 守卫
- **[MEDIUM] Router 自定义正则路由 ReDoS 风险** — 用户注册的恶意正则路由可导致灾难性回溯（catastrophic backtracking），阻塞 worker。修复：构造函数中限制 `pcre.backtrack_limit=100000`，`matchRoute()` 检查 `preg_match` 返回值与 `preg_last_error()`
- **[MEDIUM] FileCache `incrementFallback/decrementFallback` 无锁读写** — 锁文件无法创建时回退路径直接 `read()`+`set()`，无锁保护并发递增会丢失更新。修复：新增 `modifyFallback()` 方法，直接对缓存文件 `fopen`+`flock(LOCK_EX)` 实现读-改-写原子操作
- **[LOW] Validate `:value`/`:params` 占位符未替换** — `addError()` 未接收字段值，自定义错误消息中的 `:value` 和 `:params` 占位符不被替换。修复：`addError` 签名增加 `$value` 参数，新增 `stringifyValue()` 处理不同类型转字符串，`:params` 替换为参数逗号分隔列表

### 文档 (Documentation)

- README badge 版本 `2.12.0` → `2.13.0`，测试数同步至 644
- docs/quick-start.md 版本号 `v2.12.0` → `v2.13.0`
- docs/testing-guide.md 测试数同步至 644 项断言

### 测试 (Tests)

- 新增 4 个第七轮修复回归测试：Connection 事务状态同步、Router ReDoS 防护、FileCache incrementFallback 并发、Validate `:value`/`:params` 占位符

## [2.12.0] - 2026-06-30

### 缺陷修复 (Bug Fixes)

- **[HIGH] Container 循环单例依赖栈溢出** — `resolved()` 调用绑定闭包前无循环守卫，`$building` 仅保护 `build()` 反射路径。两个互相依赖的 singleton 绑定会导致无限递归。修复：新增 `$resolving` 守卫，检测重入时抛出 `NotFoundException`
- **[MEDIUM] Container `has()` 循环别名栈溢出** — `has()` 递归别名时无守卫，`alias('A','B'); alias('B','A'); has('A')` 栈溢出。修复：复用 `$aliasResolving` 守卫，检测到重入返回 `false`
- **[MEDIUM] Validate `:max` 占位符映射错误** — `addError` 中 `max:10` 的 `params[0]` 映射到 `:min` 而非 `:max`，导致自定义消息中 `:max` 不被替换。修复：增加 `max` 规则的占位符分支
- **[MEDIUM] Validate regex 规则含 `|` 被错误分割** — `explode('|', $rule)` 会把 `regex:/a|b/` 拆成两段。修复：新增 `splitRules()` delimiter-aware 解析器，识别正则分隔符并跨管道符合并
- **[MEDIUM] Connection SAVEPOINT 执行结果被丢弃** — `exec()` 失败时仍 `$result = true` 并递增 `transactionLevel`，后续 commit/rollback 引用不存在的 savepoint。修复：检查 `exec` 返回值，失败时不递增层级
- **[MEDIUM] FileCache `remember/increment/decrement` 锁文件 unlink 竞态** — finally 中 `@unlink($lockFile)` 是 flock+unlink 反模式，可导致多进程并发执行回调。修复：移除 finally 中的 unlink，锁文件持久化（由 `clear()` 清理）
- **[LOW] Validate `validateInteger/validateFloat` 接受布尔值** — `filter_var(true, FILTER_VALIDATE_INT)` 返回 `1`，导致 `true` 通过整数校验，与 `validateNumeric` 不一致。修复：开头加 `is_bool` 守卫
- **[LOW] Throttle `getAttempts()` 死代码** — 全代码库无调用方且逻辑与 `attempt()` 不一致。修复：删除该方法
- **[CRITICAL] bin/console 版本覆盖** — `new Console('LightPHP Console', '1.0.0')` 显式传入 `'1.0.0'` 覆盖了 `Console.php` 默认值，导致 `--version` 输出 `v1.0.0`。修复：同步至 `2.12.0`

### 文档 (Documentation)

- README 示例版本号 `2.10.0` → `2.12.0`，测试数同步至 629
- docs/quick-start.md 版本号 `v2.9.0` → `v2.12.0`
- docs/testing-guide.md 测试数同步至 629 项断言
- AGENTS.md `make:model` 描述修正

### 测试 (Tests)

- 新增 5 个第六轮修复回归测试：Container 循环单例、Container has 循环别名、Validate `:max` 占位符、Validate regex 管道符、Validate 拒绝布尔值

## [2.11.0] - 2026-06-29

### 缺陷修复 (Bug Fixes)

#### 回归修复 (Regression)

- **[HIGH] FileCache `read()` 未剥离 die 前缀** — 第四轮 H3 在 `write()` 添加 `<?php die; ?>\n` 前缀防止缓存文件被直接下载/执行，但 `read()` 未剥离前缀就 `json_decode`，导致所有缓存读取返回 null。修复：在 `json_decode` 前剥离前缀，并向后兼容无前缀的旧缓存文件
- **[MEDIUM] Env `.env` 加载器布尔值大小写敏感** — `env()` helper 已用 `strtolower` 规范化布尔值，但 `.env` 文件加载器仍区分大小写，`True`/`FALSE`/`Null` 不被转换。修复：加载器统一使用 `strtolower`
- **[LOW] Console 版本号与 README/CHANGELOG 不同步** — `Console.php` 仍是 `2.9.0`，落后于 `2.10.0`。修复：同步至 `2.11.0`

### 安全加固 (Security Hardening)

第四轮已应用的安全加固（本次补录 CHANGELOG）：

- **[SEC] Hash 空密钥绕过** — `setApplicationKey('')` 接受空字符串导致加密无密钥保护。修复：空密钥抛出 `RuntimeException`
- **[SEC] Cors 通配符与凭证同时启用** — `allowed_origins: ['*']` + `supports_credentials: true` 违反 W3C CORS 规范。修复：构造函数抛出 `InvalidArgumentException`
- **[SEC] Blade 路径遍历** — `compile()` 和 `compileIncludes` 的前缀检查用 `str_starts_with` 可被 `/view-evil` 绕过。修复：改用 `realpath` + `DIRECTORY_SEPARATOR` 严格匹配
- **[SEC] Response `download()` 流包装器** — 黑名单方式无法覆盖所有流包装器（如 `php://filter`）。修复：改用白名单正则拒绝所有带 scheme 的路径
- **[SEC] Session `use_strict_mode`** — 未启用严格模式导致会话固定攻击风险。修复：`ini_set('session.use_strict_mode', '1')`
- **[SEC] ExceptionHandler 调试信息暴露** — 生产环境调试模式开启时向所有客户端暴露堆栈。修复：仅信任 IP（127.0.0.1/::1）可见调试信息
- **[SEC] FileCache die 前缀** — `storage/` 误暴露为 web 可访问时缓存文件可被直接下载。修复：写入 `<?php die; ?>\n` 前缀

### 缺陷修复（第四轮补录）

- **[MEDIUM] QueryBuilder 聚合方法残留 having 绑定** — `count/sum/avg/max/min` 未清理 `:h_` 前缀的 having 绑定。修复：新增 `clearHavingBindings()`
- **[MEDIUM] QueryBuilder `chunkById` 表前缀列名** — `users.id` 列名导致 `end($results)[$column]` 取值失败。修复：提取裸列名
- **[MEDIUM] Model `create()/save()` 主键为 0 时误标 exists** — `if ($id)` 仅当主键有值时才标记 `exists = true`
- **[MEDIUM] OutputCache 未跟踪 ob 层级** — 中间件内意外开启的输出缓冲未清理。修复：跟踪 `initialLevel` 并在 finally 中清理
- **[MEDIUM] Throttle `expire<=0` 未视为过期** — `attempt()` 将 `expire<=0` 当作有效计数。修复：仅 `expire>0 && expire>time()` 才保留计数
- **[LOW] EventDispatcher `wildcardCache` 无大小限制** — 通配符事件缓存无界增长。修复：超过 1024 项时清空
- **[LOW] Validate `in/notIn` 类型强转** — `(string)$value` 破坏严格比较。修复：移除强转，使用 `in_array` 严格模式

### 测试 (Tests)

- 新增 7 个第四轮修复回归测试：Hash 空密钥、Cors 通配符+凭证、Blade 路径遍历、Response 流包装器、Throttle expire<=0、Validate 严格比较、Env 大小写不敏感布尔值
- 修复 2 个 `incrementFallback` 测试以剥离 die 前缀
- 全部 619 个测试通过

## [2.10.0] - 2026-06-29

### 缺陷修复 (Bug Fixes)

#### 高风险 (High)

- **[HIGH] Collection `collapse()` 关联数组解包崩溃** — `array_push($result, ...$item)` 在 PHP 8.0+ 中对含字符串键的数组抛 `Cannot unpack array with string keys`。修复：改用 `array_merge`
- **[HIGH] Blade `@each` 使用 echo 而非 require** — 编译为 `<?= resolveInclude(...) ?>` 输出文件路径字符串而非渲染内容。修复：改用 `require $__inc_each` 模式
- **[HIGH] RedisCache `attachTag` sAdd 在 ttl 检查前执行** — `sAdd()` 创建 key 后 `ttl()` 返回 `-1`（永久）而非 `-2`（不存在），导致新标签 SET 永不过期。修复：将 `ttl()` 读取移到 `sAdd()` 之前
- **[HIGH] Collection `take(-N)` 返回错误结果** — `array_slice($items, 0, -2)` 返回"除最后2个外的所有元素"，但 `take(-2)` 应返回最后2个。修复：负数时使用 `array_slice($items, $limit, abs($limit))`
- **[HIGH] Middleware 通配符 `[^/]*` 不匹配嵌套路径** — `/admin/*` 编译为 `^/admin/[^/]*$`，不匹配 `/admin/users/edit`，导致 OutputCache 排除项失效。修复：改用 `.*`

#### 中风险 (Medium)

- **[MEDIUM] Container `isset()` 对 null 单例失效** — `isset($this->instances[$abstract])` 对 null 值返回 false，破坏单例缓存。修复：改用 `array_key_exists`
- **[MEDIUM] Container `has()` 别名未递归验证** — 别名指向不存在的绑定时 `has()` 仍返回 true，违反 PSR-11。修复：递归验证别名目标
- **[MEDIUM] Model `create()` 未设主键和 exists** — `created` 事件触发前未设置 `$this->attributes[$primaryKey]` 和 `$this->exists`，监听器无法访问主键。修复：在触发事件前设置两者
- **[MEDIUM] Model `save()` 的 `saved` 事件在 0 行更新时跳过** — `saved` 事件在 `if ($result > 0)` 块内，0 行更新时跳过。修复：移出 if 块
- **[MEDIUM] Blade `render()` 未重置 pushStack/prependStack** — 多次 `render()` 调用间 @push/@prepend 内容跨渲染泄漏。修复：在 `render()` 开头重置
- **[MEDIUM] Request Content-Type 大小写敏感** — `str_contains` 大小写敏感，违反 RFC 7231。修复：改用 `stripos`
- **[MEDIUM] Application `setConfig()` 引用断裂容器同步** — `$config = &$this->config` 触发 COW 分离，容器中 config 副本不更新。修复：末尾同步到容器
- **[MEDIUM] Blade `@csrf()` 遗留 `()`** — `@csrf(?!\w)` 匹配后 `()` 残留在输出中。修复：正则消费可选 `()`
- **[MEDIUM] Blade `{{{ }}}` 导致 PHP 致命错误** — `\{\{(.+?)\}\}` 对 `{{{ $var }}}` 匹配出 `{ $var }`，`(string) { $var }` 是语法错误。修复：先处理三花括号
- **[MEDIUM] QueryBuilder `having()` 拒绝 LIKE 操作符** — `ALLOWED_HAVING_OPERATORS` 缺少 `LIKE`/`NOT LIKE`，但 null 处理代码中检查了它们（死代码）。修复：添加到允许列表

#### 低风险 (Low)

- **[LOW] Validate `date` 空格式参数** — `$params[0] ?? 'Y-m-d'` 空字符串不触发 `??`，`DateTime::createFromFormat('', ...)` 行为异常。修复：改用 `!empty()` 检查
- **[LOW] Validate `digits` 空参数长度为 0** — 空字符串转 0，`strlen($digits) === 0` 永远为 false。修复：空参数时跳过长度检查
- **[LOW] Validate `:length` 占位符映射错误** — `digits` 规则的 `:length` 映射到不存在的 `$params[2]`，错误消息中 `:length` 不被替换。修复：调整占位符顺序
- **[LOW] MemcachedCache TTL > 30 天被当作时间戳** — Memcached 协议规定 TTL > 2592000 秒被解释为 Unix 时间戳，导致立即过期。修复：转换为 `time() + $ttl`
- **[LOW] QueryBuilder 聚合方法未重置 forUpdate/lock** — clone 后携带不必要的锁。修复：聚合方法中重置 `forUpdate`/`lock`
- **[LOW] Throttle 边界秒数判断** — `$decoded['expire'] >= time()` 将过期边界秒仍计为活跃。修复：改为 `> time()`
- **[LOW] Model `firstOrCreate` 未检查 `create()` 返回 0** — `creating` 事件返回 false 时 `create()` 返回 0，`firstOrCreate` 继续用 `find(0)` 构造幽灵模型。修复：返回 0 时抛异常
- **[LOW] Collection `last()` null 键提前终止** — `key()` 对"指针越过起点"和"实际键为 null"都返回 null。修复：使用 `array_keys()` 显式遍历

### 文档修正 (Documentation)

- **api.md**: 修正 `each()` 箭头函数 echo 语法错误、datetime cast 描述、`first()` 返回类型、`select()` 逗号分隔字符串、聚合查询改用 `Connection::raw()`、补充 `restoring`/`restored` 事件
- **quick-start.md**: 修正 `whereOr` 格式（改用 `column => [op, value]`）、`CacheManager` 配置（补充 `default`/`stores` 键）、补充 `restoring`/`restored` 事件
- **guide.md**: 修正 datetime cast 描述、`app()` 辅助函数不存在（改用 `Container::getInstance()`）
- **admin-panel-tutorial.md**: `success()` 传入 Model 实例改为 `->toArray()`（2 处）
- **ecommerce-full-tutorial.md**: `success()` 第三参数不存在改用 `Response::json`、`fetchAll()` 返回原始数组需 `json_decode` 解码 images 字段
- **testing-guide.md**: 更新测试用例数和断言数

### 测试 (Tests)

- 新增 23 项回归测试覆盖以上所有 Bug 修复
- 测试总数从 569 提升至 608

## [2.9.0] - 2026-06-29

### 重构 (Refactors)

- **[MEDIUM] Container `has()` PSR-11 契约对齐** — `has()` 对抽象类/接口返回 true 但 `get()` 抛 `NotFoundException`，违反 PSR-11。修复：排除非实例化类，仅对 `ReflectionClass::isInstantiable()` 为 true 的类返回 true
- **[MEDIUM] Blade `endSection`/`endPush`/`endPrepend` 栈空保护** — 孤儿结束指令会通过 `ob_get_clean()` 关闭外层输出缓冲，导致后续输出错位。修复：在三个 end 方法开头增加 `if (empty($this->stack)) return;` 守卫
- **[MEDIUM] RedisCache `attachTag` TTL 对齐** — 标签 SET 永不过期，过期缓存项的键名在 SET 中永久累积（内存泄漏）。修复：attachTag 后对齐标签 TTL 到 `max(itemTtl, tagTtl)`，只延长不缩短
- **[MEDIUM] Model `create()`/`update()` 事件顺序** — `creating`/`updating` 事件在 `filterFillable()` 之前触发，监听器收到空属性模型，无法读取或修改即将写入的字段。修复：先 `filterFillable` 写入 `$this->attributes` 再触发事件，与 `save()` 实现一致
- **[LOW] FileCache `attachTag` 失败可观测性** — `@fopen` 失败时静默 return，调用方无法感知。修复：增加 `error_log()` 记录，保持 void 契约不变
- **[LOW] MemcachedCache `unserialize` 失败语义统一** — 反序列化失败时返回原始字符串，与 FileCache 返回 null 不一致，可能导致脏数据透传。修复：失败时返回 null

### 测试 (Tests)

- 新增 6 项重构的回归测试（共 43 个新断言）
  - Blade 栈空守卫：5 个测试（孤儿 endSection/endPush/endPrepend + 正常流程回归）
  - FileCache attachTag 失败日志：1 个测试
  - MemcachedCache unserialize 语义：2 个测试（损坏数据返回 null + serialize(false) 边界）
  - Container has() PSR-11：4 个测试（抽象类/接口/具体类/契约综合）
  - RedisCache attachTag TTL：3 个测试（TTL 设置/永久保留/只延长不缩短）
  - Model 事件顺序：5 个测试（create/update 监听器收属性/可修改/false 中止/save 回归）
- 测试总数从 526 提升至 569

## [2.8.1] - 2026-06-22

### 缺陷修复 (Bug Fixes)

- **[HIGH] CsrfMiddleware 验证后立即重新生成 token** — 导致多标签页或连续 AJAX 请求因 token 不一致而 419。修复：验证通过后保持当前会话 token 不变
- **[HIGH] EventDispatcher 事件传播未停止** — 监听器返回 `false` 时仍继续执行后续监听器。修复：将 `continue` 改为 `break`
- **[HIGH] EventDispatcher 通配符监听器缓存失效不完整** — 新增/移除监听器后仅清除单个事件缓存，导致通配符匹配结果过期。修复：清空整个通配符缓存
- **[MEDIUM] QueryBuilder `table.*` 列名转义错误** — `SELECT `table`.`*`` 语法非法。修复：检测到 `*` 时返回 `` `table`.* ``
- **[MEDIUM] Router route() 无法替换带自定义正则的路由参数** — 简单字符串替换会残留 `{id:\d+}` 中的正则片段。修复：使用 `preg_replace_callback` 精确替换参数名
- **[MEDIUM] Router 从文件加载路由丢失命名路由** — 仅合并 `routes` 未合并 `namedRoutes`。修复：同时合并命名路由表
- **[MEDIUM] Collection::sortByDesc() 丢失关联键** — 先 `sortBy` 再 `reverse` 导致键被重置。修复：改用 `uasort` 直接降序并保持键
- **[MEDIUM] Blade `@each` 指令编译为非法 PHP** — 原正则替换生成错误的 foreach 变量语法。修复：新增独立 `compileEach()` 方法
- **[MEDIUM] Blade 嵌套 `@include` 状态泄漏** — 保存/恢复 sections 和 stack 的变量名固定，嵌套时内层覆盖外层状态。修复：使用唯一变量后缀
- **[MEDIUM] FileCache incrementFallback/decrementFallback 与主路径 TTL 不一致** — 无锁回退路径对已有永久键错误地使用默认 TTL。修复：与加锁主路径保持一致的 TTL 逻辑
- **[MEDIUM] Validate::validateDigits() 忽略长度参数** — 未使用规则参数校验位数。修复：传入长度时校验字符串长度
- **[MEDIUM] Generator 生成 `optional` 验证规则无对应实现** — 生成的规则文件包含 `optional` 但 Validate 缺少方法。修复：新增 `validateOptional()` 返回 true
- **[LOW] Model::__clone() 共享 relations 引用** — 克隆实例共享父实例的关联模型数组。修复：在 `__clone()` 中重置 `relations`
- **[LOW] SoftDelete 对已软删除实例重复触发 delete** — 从数据库加载的已软删除记录调用 `delete()` 会再次触发 `deleting` 事件并更新 `deleted_at`。修复：已 trash 且非强制删除时直接返回 0
- **[LOW] Response::download() 文件名清洗不足** — 未处理空字节、反斜杠与空文件名。修复：空文件名回退到原始文件名，并清洗 `\r\n\0"\\`
- **[LOW] ApiDoc 错误包含 `__construct`** — 构造函数被当成 API 动作生成文档。修复：恢复排除 `__construct`
- **[LOW] bin/console test 命令硬编码 `php`** — 在 PHP 未加入 PATH 的环境无法运行测试。修复：使用 `PHP_BINARY` 常量

### 测试 (Tests)

- 新增回归测试覆盖以上所有 Bug 修复
- 测试总数从 343 提升至 483

## [2.8.0] - 2026-06-14

### 新功能 (New Features)

- **QueryBuilder** — `distinct()`, 多列 `orderBy()`, `orderByRaw()`, `whereRaw()`, `pluck()`, `chunkById()`, `when()` 条件查询
- **Model** — `findOrFail()`, `first()`, `firstOrFail()`, `firstOrCreate()`, `firstOrNew()` 便捷方法
- **Collection** — `flatMap()`, `flatten()`, `chunk()`, `diff()`, `intersect()`, `implode()`, `flip()`, `zip()`, `nth()`, `forPage()`, `slice()`, `split()`, `collapse()`, `merge()`, `pull()`, `forget()` 共 16 个新方法
- **Validate** — `array`, `string`, `size`, `between`, `boolean`, `before`, `after`, `different`, `same`, `nullable`, `digits`, `digitsBetween` 共 12 个新验证规则
- **Blade** — `@each`, `@push/@endpush`, `@prepend/@endprepend`, `@stack`, `@production`, `@env` 模板指令
- **Router** — 命名路由 `->name('route.name')`，全局 `route()` 辅助函数生成 URL
- **Response** — `download()` 文件下载响应工厂方法
- **Hash** — `makeToken()` 安全随机令牌生成，`makeKey()` 加密密钥生成
- **Application** — `getInstance()` 单例访问器，`getRouter()` 路由访问器

### 缺陷修复 (Bug Fixes)

- **[HIGH] Validate mb_strlen 命名空间问题** — `mb_strlen()` 在 `core` 命名空间中无 `\` 前缀导致混淆错误。修复：改用 `\strlen()` 作为回退
- **[HIGH] Hash openssl 扩展检查** — 加密/解密未检查 openssl 扩展是否可用。修复：添加 `function_exists()` 检查和描述性错误
- **[HIGH] public/index.php env() 加载顺序** — config 文件在 `helpers.php` 加载前调用 `env()` 导致致命错误。修复：调整加载顺序
- **[MEDIUM] Session flashGet 未消费闪存数据** — `flashGet()` 读取后不删除数据，导致闪存消息在每次页面加载都显示。修复：读取后删除
- **[MEDIUM] Validate validateUnique/validateExists 静默失败** — 始终返回 `false` 无解释。修复：抛出 RuntimeException
- **[MEDIUM] Schema SQLite 兼容性** — Schema 构建器硬编码 MySQL 语法（`SHOW TABLES`、`AUTO_INCREMENT`、`ENGINE=InnoDB`）。修复：检测 PDO 驱动并生成兼容 SQL
- **[LOW] PHP 8.4+ 隐式可空参数弃用** — Logger、Smarty、SmartyView 中 4 处参数缺少显式 `?` 类型声明。修复：添加 `?string` 类型
- **[LOW] PHP 8.5 ReflectionMethod::setAccessible() 弃用** — 测试中调用无实际作用的 `setAccessible(true)`。修复：移除
- **[LOW] SoftDelete 测试错误** — 测试调用不存在的静态方法 `forceDelete()`/`softDelete()`。修复：改为测试实际的 `force()` 实例方法
- **[LOW] Hash 测试缺少扩展检查** — Hash 加密测试在 openssl 不可用时崩溃。修复：添加跳过逻辑

### 改进 (Improvements)

- **database.php 默认数据库** — 从 `test` 改为 `lightphp`
- **首页模板** — 添加 banner 图片和 GitHub 链接
- **AGENTS.md** — 新增 AI 代理指令文件

## [2.7.0] - 2026-06-14

### 缺陷修复 (Bug Fixes)

- **[HIGH] View include() Composer XSS 漏洞** — include() 预转义数据后关闭 autoEscape 再调 render()，但 applyComposer() 通过 share() 新增的数据绕过了转义流程。修复：移除 include() 中的预转义逻辑，让 render() 统一处理所有数据
- **[HIGH] Schema renameColumn() 使用 CHANGE COLUMN 缺少列定义** — MySQL CHANGE COLUMN 必须指定完整列定义，否则必然报语法错误。修复：改用 RENAME COLUMN 语法（MySQL 8.0+）
- **[MEDIUM] QueryBuilder count() GROUP BY 查询返回原始行数** — 直接清空 groupBy 导致返回原始行数而非分组数，分页元数据全部错误。修复：GROUP BY 时用子查询包裹计算分组数
- **[MEDIUM] QueryBuilder having() 重复调用覆盖 HAVING 但残留绑定参数** — having 是 string 类型，重复调用覆盖子句但旧绑定参数残留，触发 PDO HY093 异常。修复：having 改为 array 累积模式
- **[MEDIUM] Blade @include Section/Stack 泄漏** — 编译代码直接 require 缓存文件，子模板的 section 和 stack 泄漏到父模板。修复：编译代码中保存/恢复 sections 和 stack
- **[MEDIUM] SmartyView display() Section 跨调用残留** — endsection() 将 section assign 到 Smarty，但 display() 只重置内部数组未清除 Smarty assign。修复：display() 重置前遍历 clearAssign
- **[LOW] QueryBuilder insert() 缺少 isRaw 模式检查** — raw 模式下调用 insert() 产生令人困惑的 PDO 异常。修复：与 update()/delete() 一致增加 isRaw 检查

## [2.6.0] - 2026-06-12

### 缺陷修复 (Bug Fixes)

- **[HIGH] QueryBuilder where() null 值生成错误 SQL** — `where('status', null)` 生成 `= NULL` 而非 `IS NULL`，SQL 中 `= NULL` 永远为 false。修复：自动转换为 `IS NULL`/`IS NOT NULL`
- **[HIGH] QueryBuilder whereOr() null 值同理** — `whereOr(['status' => null])` 同样生成错误 SQL。修复：同 where() 处理
- **[MEDIUM] Schema compileCreate() 注释反斜杠未转义** — 注释以 `\` 结尾时转义闭合引号导致 SQL 语法错误。修复：同时转义反斜杠和单引号
- **[MEDIUM] FileCache increment/decrement 键不存在时 TTL=0 永不过期** — 与其他驱动使用 defaultTtl 不一致。修复：键不存在时 TTL=null 让 write() 使用 defaultTtl
- **[MEDIUM] Blade @include 编译期硬编码缓存路径** — 子模板修改后父模板缓存未失效，仍加载旧内容。修复：改为运行时调用 resolveInclude() 检查缓存新鲜度
- **[MEDIUM] SmartyView display() 未重置 layout** — 多次调用 display() 时前一次 layout 泄漏到后续调用。修复：使用后重置 layout
- **[MEDIUM] Cors 通配符+凭证模式二次检查误拒** — 已正确设置 CORS 头但第72行 isOriginAllowed() 仍返回 false 导致 403。修复：排除通配符+凭证情况

## [2.5.0] - 2026-06-12

### 安全修复 (Security Fixes)

- **[HIGH] Router 正则定界符 `~` 与自定义路由正则冲突** — 用户路由正则含 `~` 时导致 preg_match 失败。修复：转义 `~` 字符
- **[HIGH] Router handleNotFound() 过早调用 http_response_code(404)** — 绕过 Response 对象的状态码管理。修复：移除直接调用
- **[HIGH] Validate validated() 返回未验证字段** — 未在规则中定义的字段也被返回，可导致批量赋值攻击。修复：仅返回规则中定义的字段
- **[HIGH] Validate in/notIn 严格比较类型不匹配** — 整数值与字符串参数比较永远失败。修复：将值转为字符串后再比较
- **[MEDIUM] Response redirect() 反斜杠绕过** — `/\evil.com` 可绕过开放重定向检查。修复：同时检查反斜杠
- **[MEDIUM] Request file() 直接读取 $_FILES** — 未使用构造函数快照，可被后续修改。修复：使用 $this->files 快照
- **[MEDIUM] Captcha generate() 异常跳过静态重置** — createImage() 抛异常时静态配置未重置。修复：使用 try/finally

### 缺陷修复 (Bug Fixes)

- **[HIGH] QueryBuilder sum() 缺少 assertNotRaw 检查** — raw 模式下调用 sum() 生成错误 SQL。修复：添加 assertNotRaw
- **[HIGH] QueryBuilder raw() 模式下 update() 未拒绝** — raw SQL 是 SELECT 语义，update 不应执行。修复：添加 isRaw 检查
- **[HIGH] QueryBuilder insert()/update() 空数组生成无效 SQL** — 传入空数组导致 SQL 语法错误。修复：添加空数组校验
- **[HIGH] QueryBuilder limit() 接受负数值** — 生成无效 SQL。修复：添加负数校验
- **[HIGH] Model eagerLoad 忽略传入的 foreignKey/ownerKey 参数** — hasMany/hasOne 分支硬编码外键。修复：使用传入参数
- **[HIGH] Model json 类型 cast 方向错误** — 数据库中 JSON 字符串应解码为数组，而非编码。修复：改为 json_decode
- **[HIGH] Model hasOne() 返回空模型而非 null** — 无关联记录时返回空模型实例，与 belongsTo 不一致。修复：返回 null
- **[HIGH] Model eagerLoad array_filter 误过滤 ID=0** — 不带回调的 array_filter 过滤假值。修复：使用 fn($id) => $id !== null
- **[HIGH] RedisCache increment/decrement TTL 保留逻辑错误** — 先 set 再 expire 导致 TTL 被重置。修复：使用 setex 原子设置
- **[HIGH] RedisCache decrement 可返回负数** — 与其他驱动不一致。修复：添加 max(0, ...)
- **[HIGH] RedisCache attachTag 标签键固定 24h 过期** — 长 TTL 缓存项的标签提前失效。修复：移除固定过期时间
- **[HIGH] MemcachedCache many() falsy 值丢失** — `?:` 运算符将含 falsy 值的数组替换为空数组。修复：使用 GET_PRESERVE_ORDER + is_array 检查
- **[HIGH] MemcachedCache delete() 对不存在键返回 false** — 与 FileCache 不一致。修复：NOTFOUND 时也返回 true
- **[HIGH] RedisCache delete() 对不存在键返回 false** — 与 FileCache 不一致。修复：始终返回 true
- **[HIGH] Connection 不支持嵌套事务** — 嵌套调用抛出 PDOException。修复：使用 SAVEPOINT 模拟嵌套事务
- **[HIGH] Upload save() 缺少危险扩展名二次校验** — 绕过 validate() 直接调用 save() 可上传危险文件。修复：save() 中再次检查
- **[MEDIUM] Throttle decaySeconds=0 导致永久限流** — 应跳过限流而非永久阻塞。修复：decaySeconds<=0 时直接放行
- **[MEDIUM] Request post(null) 与 post($key) 行为不一致** — post() 只返回 JSON 数据丢失 POST 字段。修复：合并 POST 和 JSON
- **[MEDIUM] Request all() 合并顺序与 input() 优先级不匹配** — all() 用 get+post+json，input() 优先 POST。修复：改为 get+json+post
- **[MEDIUM] Model __call 缺少 whereOr 代理** — 静态调用 whereOr 报错。修复：添加到代理列表
- **[MEDIUM] Schema engine() 缺少输入验证** — 可注入任意字符串到 SQL。修复：添加正则验证
- **[MEDIUM] QueryBuilder paginate() 空结果时 last_page=0** — 不符合常规分页约定。修复：total=0 时 last_page=1
- **[MEDIUM] Upload 未拒绝零字节文件** — 空文件通过验证被保存。修复：添加 size===0 检查
- **[MEDIUM] Validate addError() str_replace 数组长度不匹配** — search 数组多于 replace 时用空字符串替换。修复：按索引匹配
- **[LOW] Validate 空规则字符串触发未知规则警告** — `required|` 产生空规则段。修复：跳过空字符串
- **[LOW] Blade @csrf/@method/@break/@default/@continue 缺少词边界** — 可被部分匹配。修复：添加 (?!\w)
- **[LOW] Blade @csrf 未转义输出** — token 值未经 htmlspecialchars。修复：添加转义
- **[LOW] View extend() 无限递归** — 布局继承循环导致栈溢出。修复：添加深度计数器
- **[LOW] Helper asset() 使用 SCRIPT_NAME** — 包含入口文件名导致路径错误。修复：使用 dirname()
- **[LOW] FileCache increment/decrement TTL 可能为负** — 过期边界计算产生负值导致永不过期。修复：使用 max(1, ...)

## [2.4.0] - 2026-06-11

### 安全修复 (Security Fixes)

- **[CRITICAL] Response::redirect() 协议相对URL绕过** — `//evil.com` 可通过正则验证实现开放重定向。修复：使用 str_starts_with 严格验证
- **[CRITICAL] Upload 危险扩展名检查绕过** — `getExtension()` 对危险文件返回空字符串，但 validate() 用返回值检查黑名单导致通过。修复：直接检查文件名所有扩展名
- **[HIGH] Upload 路径前缀碰撞** — `str_starts_with` 无目录分隔符保护，符号链接可导致目录穿越。修复：附加 DIRECTORY_SEPARATOR
- **[HIGH] Logger::clear() 路径遍历** — `$date` 参数未校验，可删除任意文件。修复：添加日期格式正则验证
- **[HIGH] Captcha 空验证码绕过** — Session无验证码时 `hash_equals('','')` 返回 true。修复：空验证码直接返回 false
- **[MEDIUM] View::include() 子视图数据未转义** — 子视图自有数据跳过转义存在XSS风险。修复：对子视图传入数据单独转义
- **[MEDIUM] Env .env值覆盖系统环境变量** — 系统环境变量应优先于.env文件值。修复：仅当系统变量不存在时才使用.env值

### 缺陷修复 (Bug Fixes)

- **[HIGH] QueryBuilder::value() 点号列名SQL错误** — `users.name` 生成 `` `users.name` `` 而非 `` `users`.`name` ``。修复：使用 sanitizeColumn()
- **[HIGH] QueryBuilder::forUpdate() 死代码** — 设置 $forUpdate 但 buildSelect() 未检查。修复：添加 FOR UPDATE 输出
- **[HIGH] QueryBuilder forUpdate+lock 双重锁子句** — 同时调用生成无效SQL。修复：改为 elseif 互斥
- **[HIGH] QueryBuilder ALLOWED_OPERATORS 包含 where() 无法处理的操作符** — IN/BETWEEN/IS 用单占位符绑定导致SQL错误。修复：移除这些操作符
- **[HIGH] Model create()/update() 不触发模型事件** — 直接调用 QueryBuilder 绕过事件系统。修复：添加 fireEvent 调用
- **[HIGH] Model belongsTo() 返回类型 TypeError** — `?static` 在子类返回不同类型实例时抛出 TypeError。修复：改为 `?self`
- **[HIGH] Model eagerLoad belongsTo 硬编码外键** — `{relation}_id` 与 `belongsTo()` 默认外键不一致。修复：使用 getForeignKey()
- **[HIGH] Model __clone 深拷贝关联丢失主键** — 克隆关联模型触发其 __clone 导致丢失主键和exists状态。修复：不再深拷贝关联
- **[HIGH] FileCache increment/decrement 重置TTL** — 操作后使用 defaultTtl 覆盖原有过期时间。修复：保留原TTL
- **[HIGH] RedisCache increment/decrement TTL误判** — 用 `$result === $step` 判断新建key，已有key值等于step时误设TTL。修复：先检查 exists
- **[HIGH] MemcachedCache increment/decrement 竞态条件** — 并发下 add 失败仍返回初始值。修复：add 失败后重试 increment
- **[HIGH] MemcachedCache 序列化不一致** — set() 对标量值不序列化但 get() 总尝试反序列化。修复：统一序列化
- **[HIGH] MemcachedCache attachTag/flushByTag 用 !== false 判断** — 序列化后的 false 值被误判为不存在。修复：使用 getResultCode()
- **[MEDIUM] RedisCache many() 对不存在key返回 false** — 应返回 null 而非 false。修复：检查 exists 转换
- **[MEDIUM] RedisCache flushByTag 未过滤过期key** — 删除已过期key无意义。修复：先检查 exists
- **[MEDIUM] TaggedCache setMany() 失败仍附加标签** — 存储失败时标签指向不存在的key。修复：仅在成功时附加
- **[MEDIUM] Schema compileCreate() 未包含 COLLATE** — collation() 配置无效。修复：添加 COLLATE 子句
- **[MEDIUM] Schema default(false) 生成无效SQL** — 布尔值 false 字符串化为空。修复：添加 is_bool 判断
- **[MEDIUM] Collection groupBy() null转字符串** — null 值被转为 'null' 字符串。修复：使用 array_key_exists
- **[MEDIUM] Collection last() 回调丢失键** — reverse() 重置数字键。修复：用 end/prev 迭代
- **[MEDIUM] Session flash() 缺少老化机制** — flash数据永不过期。修复：添加 ageFlash() new/old 模式
- **[MEDIUM] Container/Router 可空类型参数未处理** — `?Class $param` 无法解析时抛异常而非传 null。修复：检查 allowsNull
- **[MEDIUM] Throttle hit() 每次重置过期时间** — 限流窗口持续滑动。修复：保留原 expire
- **[MEDIUM] Generator nullable类型声明** — `string $param = null` 在 strict_types 下 TypeError。修复：添加 `?` 标记
- **[MEDIUM] Upload 无扩展名文件名尾部带点** — Windows上路径不匹配。修复：空扩展名不加点号
- **[MEDIUM] HasModelEvents observe() 缺少 restoring/restored** — 观察者无法监听恢复事件。修复：添加到事件列表
- **[MEDIUM] SoftDelete 用 db() 绕过 newQuery()** — 可重复软删除已删除记录。修复：改用 newQuery()
- **[MEDIUM] Captcha 静态配置跨请求污染** — 长运行进程中配置不重置。修复：generate() 末尾重置
- **[MEDIUM] Config define() 重复调用致命错误** — 未检查常量是否已定义。修复：添加 defined() 检查
- **[MEDIUM] View validatePath() 路径前缀碰撞** — 同 Upload 问题。修复：附加 DIRECTORY_SEPARATOR
- **[MEDIUM] View render() 输出缓冲区泄漏** — require 异常时 ob 未清理。修复：try/catch 中 ob_end_clean
- **[MEDIUM] RequestLogMiddleware/Cors 使用 $_SERVER** — 绕过 Request 封装。修复：使用 $request 方法

## [2.3.0] - 2026-06-10

### 安全修复 (Security Fixes)

- **[CRITICAL] Response::redirect() 开放重定向漏洞** — 不验证 URL，攻击者可构造 `//evil.com` 重定向。修复：只允许相对路径
- **[HIGH] Generator 代码注入** — `modelName`/`controllerName` 未验证，恶意类名可注入代码到生成的 PHP 文件。修复：添加正则验证
- **[HIGH] Upload 双扩展名绕过** — `shell.php.jpg` 只检查最后扩展名 `jpg`，某些 Web 服务器会执行 `.php.jpg`。修复：检查所有扩展名
- **[HIGH] OutputCache 缓存错误响应** — 4xx/5xx 响应被缓存，后端恢复后仍返回错误。修复：只缓存 2xx/3xx 响应
- **[MEDIUM] Throttle 绕过 Request::ip()** — 直接使用 `$_SERVER['REMOTE_ADDR']`，反向代理后限流失效。修复：使用 `$request->ip()`
- **[MEDIUM] Session 盲信 X-Forwarded-Proto** — 客户端可伪造该头影响 secure 标志。修复：仅使用 `$_SERVER['HTTPS']`
- **[MEDIUM] CsrfMiddleware 直接访问 $_SERVER/$_POST** — 绕过 Request 封装层。修复：使用 `$request->method()`/`$request->post()`/`$request->header()`

### 缺陷修复 (Bug Fixes)

- **[HIGH] OutputCache 未保存状态码** — 缓存回放时始终返回 200，404 页面变为 200。修复：保存并恢复状态码
- **[HIGH] Request::all() JSON 请求丢失 POST 数据** — 有 JSON 时只合并 get+json 忽略 post。修复：合并 get+post+json
- **[MEDIUM] Request::merge() 不合并到 json** — JSON 请求调用 merge 后数据不可见。修复：同时合并到 json
- **[MEDIUM] Throttle::hit() flock() 返回值未检查** — 锁获取失败仍继续读写，高并发下数据损坏。修复：检查返回值
- **[MEDIUM] Middleware::shouldSkip() URI 尾斜杠未归一化** — `/admin/` 无法匹配 pattern `/admin`。修复：rtrim URI
- **[MEDIUM] Container::flush() 未重置 building/aliasResolving** — 异常后调用 flush 无法重置状态。修复：添加重置
- **[MEDIUM] Env 双引号值不支持转义引号** — `"hello\"world"` 被截断为 `hello\`。修复：正确处理 `\"` 转义
- **[MEDIUM] Env::get() 从 $_ENV 取值不做类型转换** — 与 self::$vars 类型不一致。修复：添加 bool/null 转换
- **[MEDIUM] ExceptionHandler TypeError 返回 500** — TypeError/ArgumentCountError 应返回 400。修复：添加专门处理
- **[MEDIUM] Application::handleException() 直接访问 $_SERVER** — 应使用 Request::ip()。修复：通过容器获取 Request
- **[MEDIUM] Generator 模板使用 $_GET** — 应使用 `$request->get()`。修复：替换为 Request 对象
- **[MEDIUM] Router 自定义正则 ReDoS** — 无长度限制的恶意正则可导致拒绝服务。修复：限制 64 字符
- **[LOW] Captcha 验证码非恒定时间比较** — 存在时序攻击风险。修复：使用 `hash_equals()`
- **[LOW] Cookie secure 默认 false** — HTTPS 站点易遗漏。修复：自动推断为 null 时根据 HTTPS 状态决定
- **[LOW] Helper::old() 直接访问 $_POST/$_GET** — 绕过 Request 封装。修复：通过容器获取 Request
- **[LOW] Validate unique/exists 重复添加错误** — 与 applyRule() 双重添加。修复：移除方法内 addError 调用

---

## [2.2.0] - 2026-06-10

### 安全修复 (Security Fixes)

- **[CRITICAL] HasModelEvents 事件监听器跨模型共享** — 所有使用 `HasModelEvents` trait 的模型共享同一份 `$eventListeners` 和 `$observers`，导致为 User 注册的事件在 Post 上也会触发。修复：使用 `static::class` 作为键隔离不同模型的事件
- **[CRITICAL] Request::ip() IP 欺骗漏洞** — 无条件信任 `X-Forwarded-For` 和 `X-Real-IP` 头，攻击者可伪造 IP 绕过限流和访问控制。修复：默认仅使用 `REMOTE_ADDR`，添加可信代理配置
- **[HIGH] Loader::autoload() 路径遍历漏洞** — 类名中的 `..` 可导致加载预期目录之外的文件。修复：验证 `realpath` 在预期目录内
- **[HIGH] ExceptionHandler 生产环境消息泄露** — `HttpException::getMessage()` 直接输出给用户，可能泄露内部信息。修复：生产环境使用状态码对应的安全消息
- **[HIGH] CsrfMiddleware token 不轮换** — 验证通过后 token 不变，可被重放攻击。修复：验证通过后调用 `Session::regenerateToken()`
- **[HIGH] Upload 危险扩展名不完整** — 缺少 `php7`/`php8` 扩展名。修复：添加到黑名单

### 缺陷修复 (Bug Fixes)

- **[HIGH] QueryBuilder 空表名生成无效 SQL** — `buildSelect/Insert/Update/Delete()` 未检查空表名。修复：添加空表名检查并抛出异常
- **[HIGH] Connection DSN 注入风险** — 配置值未验证直接拼接到 DSN。修复：验证 host/port/database/charset 格式
- **[HIGH] Schema::foreign() 外键状态管理** — `foreign()` 不重置 `lastForeignRef`，`on()` 静默失败。修复：`foreign()` 重置状态，`on()` 缺少前置条件时抛异常
- **[HIGH] Schema::getLastBatch() 负数/零值** — `$steps` 为负数或零时生成无效 SQL。修复：`max(1, $steps)`
- **[HIGH] View/Blade sections 跨渲染数据泄漏** — 多次 `render()` 调用之间 sections 不清理，导致前一个视图的 section 泄漏到下一个。修复：`render()` 开始时清理 sections
- **[HIGH] EventDispatcher::until() 不提前停止** — 先执行所有监听器再找非 null 结果，违反"直到"语义。修复：逐个执行，遇到非 null 立即返回
- **[MEDIUM] Request::input()/post() null 值穿透** — `isset()` 对 null 返回 false，导致 JSON 中显式设为 null 的字段穿透到下一层。修复：改用 `array_key_exists()`
- **[MEDIUM] Container 循环依赖无限递归** — A→B→A 导致 Fatal error 而非有意义的异常。修复：添加 `$building` 追踪，检测循环时抛出异常
- **[MEDIUM] SoftDelete::restore() 不触发事件** — 与 `delete()` 行为不一致。修复：添加 `restoring`/`restored` 事件
- **[MEDIUM] Validate::validateUnique/Exists 抛异常** — 应返回 false 标记验证失败，而非抛出 RuntimeException。修复：调用 `addError()` 并返回 false
- **[MEDIUM] Env::load() $_ENV 类型不一致** — 类型转换后的值（bool/null）直接存入 `$_ENV`，与 `set()` 行为不一致。修复：存入原始字符串值
- **[MEDIUM] SmartyView::endsection() ob_get_clean false** — 未处理 `ob_get_clean()` 返回 `false` 的情况。修复：添加 false 检查
- **[LOW] Blade @else 正则缺少词边界** — 可能误匹配 `@elsewhere` 等自定义指令。修复：添加 `(?!\w)` 负向前瞻
- **[LOW] View::render() renderData 未清理** — 渲染完成后 renderData 残留在内存中。修复：`ob_get_clean()` 后清理
- **[LOW] ConnectionInterface 缺少方法声明** — `inTransaction()` 和 `getDatabase()` 未在接口中声明。修复：添加到接口

---

## [2.1.0] - 2026-06-10

### 安全修复 (Security Fixes)

- **[CRITICAL] Upload::validate() 缺少危险扩展名黑名单** — 未配置 `allowedExtensions` 时，可上传 `.php`、`.phar`、`.htaccess` 等可执行文件。修复：添加硬编码的危险扩展名黑名单，始终拒绝 `php/phtml/phar/htaccess/jsp/asp/sh` 等扩展名
- **[HIGH] Response::json() 缺少 JSON_HEX 安全标志** — `json_encode` 未使用 `JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP`，当 JSON 响应被嵌入 HTML `<script>` 标签时可能导致 XSS 攻击。修复：与 `Helper::json()` 和 Blade `@json` 保持一致，添加安全标志

### 缺陷修复 (Bug Fixes)

- **[HIGH] OutputCache::buildCachedResponse() 返回类型不一致** — 返回 `string` 而非 `Response` 对象，与中间件链契约不一致。修复：改为返回 `Response` 对象
- **[HIGH] Cors 中间件凭证+通配符拒绝逻辑缺陷** — 当 `allowed_origins=['*']` 且 `supports_credentials=true` 时，不匹配的 Origin 请求不会被拒绝。修复：统一使用 `isOriginAllowed()` 检查
- **[MEDIUM] EventDispatcher::until() 异常误判** — 监听器抛出异常时，异常对象被当作非 null 返回值。修复：跳过 `\Throwable` 实例
- **[MEDIUM] Env::load() 引号值后注释解析错误** — 如 `KEY="val" # comment` 时引号不被剥离。修复：改用 `strpos` 查找闭合引号
- **[MEDIUM] Router::handleNotFound() null 链式访问** — config 为 null 时链式数组访问导致 PHP warning。修复：提取变量并检查 `is_array()`
- **[MEDIUM] Blueprint::unsigned() 生成无效 SQL** — UNSIGNED 插入列名和类型之间。修复：移除 `$insertAfterName` 参数
- **[LOW] Blade::getCachePath() md5 残留** — 违反项目 sha256 标准。修复：替换为 `hash('sha256', ...)`
- **[LOW] View::extend() 缺少路径验证** — 可能导致布局文件路径遍历。修复：添加 `validatePath()` 检查
- **[LOW] View::include() autoEscape 状态泄漏** — 异常时 `$this->autoEscape` 不会被恢复。修复：使用 try-finally 模式

---

## [2.0.9] - 2026-06-10

### 缺陷修复 (Bug Fixes)

- **[HIGH] OutputCache::buildCachedResponse() 返回类型不一致** — 返回 `string` 而非 `Response` 对象，与中间件链契约不一致，且直接调用 `header()` 绕过 Response 对象。修复：改为返回 `Response` 对象
- **[HIGH] Cors 中间件凭证+通配符拒绝逻辑缺陷** — 当 `allowed_origins=['*']` 且 `supports_credentials=true` 时，不匹配的 Origin 请求不会被拒绝。修复：统一使用 `isOriginAllowed()` 检查，同源请求（无 Origin 头）跳过 CORS 检查
- **[MEDIUM] EventDispatcher::until() 异常误判** — 监听器抛出异常时，异常对象被当作非 null 返回值，导致 `until()` 错误地返回异常对象。修复：跳过 `\Throwable` 实例
- **[MEDIUM] Env::load() 引号值后注释解析错误** — 带引号的值后跟注释（如 `KEY="value" # comment`）时，`str_ends_with` 检查失败导致引号不被剥离。修复：改用 `strpos` 查找闭合引号位置
- **[MEDIUM] Router::handleNotFound() null 链式访问** — `$this->container?->get('config')['app']` 在 config 为 null 时链式数组访问导致 PHP warning。修复：提取变量并检查 `is_array()`
- **[MEDIUM] Blueprint::unsigned() 生成无效 SQL** — `modifyColumn('UNSIGNED', true)` 将 UNSIGNED 插入列名和类型之间（如 `` `age` UNSIGNED INT``）。修复：移除 `$insertAfterName` 参数
- **[LOW] Blade::getCachePath() md5 残留** — 使用 `md5()` 生成缓存路径，违反项目 sha256 标准。修复：替换为 `hash('sha256', ...)`
- **[LOW] View::extend() 缺少路径验证** — `extend()` 方法未调用 `validatePath()`，与 `render()` 不一致，可能导致布局文件路径遍历。修复：添加 `validatePath()` 检查
- **[LOW] View::include() autoEscape 状态泄漏** — `render()` 抛出异常时 `$this->autoEscape` 不会被恢复。修复：使用 try-finally 模式

---

## [2.0.8] - 2026-06-10

### 缺陷修复 (Bug Fixes)

- **[HIGH] Model::save() 更新分支事件逻辑** — `save()` 更新分支在 `$result === 0`（无实际更新）时仍触发 `updated`/`saved` 事件，与 `delete()` 同类BUG。修复：仅在实际影响行数 > 0 时触发
- **[MEDIUM] Collection::map() 空数组兼容** — `array_combine()` 在 PHP 8+ 对空数组返回 `false`，导致 `map()` 对空集合返回损坏对象。修复：添加 `empty($keys)` 守卫

---

## [2.0.7] - 2026-06-07

### 缺陷修复 (Bug Fixes)

- **[HIGH] SoftDelete::delete() 事件逻辑** — 删除失败时（`$result === 0`）仍触发 `deleted` 事件，与 Model::delete() 同类BUG。修复：仅在实际影响行数 > 0 时触发
- **[MEDIUM] QueryBuilder::value() 实例污染** — `value()` 直接修改 `$this->select`，后续调用受影响。修复：使用 `clone` 隔离
- **[MEDIUM] Router HEAD 请求不匹配 GET 路由** — HTTP 规范要求 HEAD 请求应匹配 GET 路由，当前返回 404。修复：dispatch 中 HEAD 自动匹配 GET

---

## [2.0.6] - 2026-06-07

### 安全加固 (Security)

- **[HIGH] 全局 md5→sha256 统一** — OutputCache、Throttle、FileCache 中残留的 `md5()` 全部替换为 `sha256()`，与项目安全标准保持一致

### 缺陷修复 (Bug Fixes)

- **[MEDIUM] Model::delete() 事件逻辑** — 删除失败时（`$result === 0`）不应触发 `deleted` 事件。修复：仅在实际删除行数 > 0 时触发
- **[LOW] Generator 模板命名空间** — 生成的模型模板 `use core\Model` 应为 `use model\Model`

---

## [2.0.5] - 2026-06-07

### 代码质量 (Code Quality)

- **[HIGH] QueryBuilder::paginate() 实例污染** — `paginate()` 调用 `$this->limit()` 修改了当前 QueryBuilder 实例，重复调用时状态被污染。修复：使用 `clone` 隔离分页查询
- **[HIGH] Model::update() 主键泄漏** — `update()` 未从更新数据中移除主键，若主键在 `$fillable` 中会被意外修改。修复：添加 `unset($data[$this->primaryKey])`
- **[MEDIUM] QueryBuilder 缓存哈希算法** — 查询缓存键和 SQL 校验使用 `md5()`，与项目安全标准不一致。修复：统一使用 `sha256`
- **[MEDIUM] Validate 非必填字段误报** — 非必填字段值为 `null`/空字符串时仍执行其他验证规则（如 email、min），导致误报。修复：空值时跳过非 required 规则
- **[MEDIUM] Env 行内注释支持** — `.env` 文件不支持 `KEY=value # comment` 格式，`#` 后内容被当作值。修复：解析时移除行内注释

---

## [2.0.4] - 2026-06-07

### 缺陷修复 (Bug Fixes)

- **[CRITICAL] OutputCache 未初始化变量** — `handle()` 方法中当 `$next($request)` 抛出异常时，`$response` 变量未定义。修复：在 try 块前初始化 `$response = null`
- **[HIGH] EventDispatcher 监听器传播中断** — `dispatch()` 中监听器返回 `false` 时使用 `break` 错误地终止了所有后续监听器。修复为 `continue` 仅跳过当前监听器
- **[MEDIUM] EventDispatcher forget() 缓存清理** — 错误地用事件名作为 `wildcardRegexCache` 的键。修复：清空整个 `wildcardRegexCache` 数组确保缓存一致性
- **[MEDIUM] Upload.files() 单文件兼容** — 单文件上传场景 `$_FILES[$name]['name']` 为字符串时 `count()` 触发 PHP 8+ 警告。修复：增加 `is_array()` 分发兼容单文件/多文件上传
- **[MEDIUM] Application.run() 空响应处理** — `dispatch()` 返回 `null`/`false` 时无任何响应输出。修复：增加兜底逻辑返回 500 错误响应

---

## [2.0.3] - 2026-06-07

### 文档 (Documentation)

- **docs 目录 MD 文件全面审查与修正** — 对 `docs/` 目录下所有 Markdown 文档进行系统检查，确保与 v2.0.2 代码实现保持一致。
  - `quick-start.md` — 版本号更新至 v2.0.2，修正 SoftDelete API（强调实例方法），移除中间件错误的基类继承示例
  - `guide.md` — 修正 SoftDelete 章节的 API 用法，强调 `$model->delete()` 实例方法
  - `testing-guide.md` — 测试数从 259 更新为 173，修正测试覆盖表格，替换过时的 TestRunner 示例
  - `api.md` — 修复不存在的 `Model::destroy()` 为 `delete()` / `deleteById()`，修正 whereOr 示例，添加 Request/Model 返回值说明
  - `ecommerce-full-tutorial.md` — 添加模型访问模式说明（实例 vs 关联数组）
  - `admin-panel-tutorial.md` — 添加模型访问模式说明（实例 vs 关联数组）

---

## [2.0.2] - 2026-06-07

### 运行时 Bug 修复 (Bug Fixes)

- **[严重] Router 控制器 Request 注入丢失中间件修改** — 控制器方法通过类型提示注入 `Request` 时，代码创建 `new Request()` 而非使用 `dispatch()` 传入的请求对象。现已将 `$request` 传递到 `executeHandler()`，让中间件对请求的修改在控制器中可见。 (`app/core/Router.php`)
- **[严重] Router 路由正则定界符冲突** — 自定义正则 `{#}` 与定界符 `#` 冲突，攻击者可利用导致正则注入。现改用 `~` 作为定界符避免与自定义正则中的 `#` 冲突。 (`app/core/Router.php`)
- **[严重] Generator 代码生成注入风险** — `phpArray()` 拼接值未转义反斜杠/单引号，攻击者可通过特殊字符注入 PHP 代码。现已对值做 `str_replace` 转义。 (`app/core/Generator.php`)
- **[中等] Generator 填充字段未检测自定义主键** — `getFillableColumns()` 硬编码排除 `id` 字段，使用 UUID 或自定义主键时会被错误识别为可填充字段。现已通过 `getPrimaryKey()` 动态获取主键名。 (`app/core/Generator.php`)
- **[中等] Generator tinyint(1) 未识别为 bool** — MySQL 中 `tinyint(1)` 通常用作 boolean，但被识别为 int 类型。现已添加 `tinyint(1)` → `bool` 的映射。 (`app/core/Generator.php`)
- **[中等] Collection pluck() 键名冲突** — `pluck()` 和 `keyBy()` 在键为数字时使用 `count($results)` 兜底，可能与已有键冲突。现改用唯一字符串占位符。 (`app/core/Collection.php`)
- **[中等] Collection offsetExists 对 null 返回 false** — `isset()` 对 null 值返回 false，与 `get()` 行为不一致。现改为 `array_key_exists()` 统一语义。 (`app/core/Collection.php`)
- **[中等] Validate min/max 缺参数** — `min`/`max` 缺少参数时直接读取 `$params[0]` 触发 `Error`。现已添加 `empty($params)` 检查。 (`app/core/Validate.php`)
- **[中等] Validate 未知规则静默忽略** — 拼写错误的规则（如 `require` 写成 `requir`）不会触发任何错误。现已添加 `trigger_error()` 警告。 (`app/core/Validate.php`)
- **[中等] ExceptionHandler currentRequest 为空时崩溃** — `shouldReturnJson()` 在 `currentRequest` 为 null 时抛出 `TypeError`。现已添加 null 检查。 (`app/core/ExceptionHandler.php`)
- **[中等] Session 启动失败无感知** — `session_start()` 失败时 `self::$started` 仍被设为 true，导致后续操作静默失败。现已记录日志。 (`app/core/Session.php`)
- **[中等] Session destroy() 缺少 samesite** — `setcookie()` 老式参数不支持 samesite。现改用数组参数格式并保留 samesite。 (`app/core/Session.php`)
- **[中等] Upload finfo 资源泄漏** — `finfo_file()` 抛异常时 `finfo_close()` 不会被调用。现已使用 `try-finally` 确保资源释放。 (`app/core/Upload.php`)
- **[低] Request php://input 失败为 null** — `file_get_contents()` 失败时 `rawContent` 为 null，下游 json 解码报错。现已使用 `?: ''` 兜底。 (`app/core/Request.php`)
- **[低] Pipeline passable 未初始化** — 未调用 `send()` 时 `$passable` 未初始化。现已设为默认 `null`。 (`app/core/Pipeline.php`)
- **[低] Env file() 失败崩溃** — `.env` 文件不可读时 `file()` 返回 false 进入 foreach 触发警告。现已添加 false 检查。 (`app/core/Env.php`)
- **[改进] database.php 支持环境变量** — 数据库连接配置改为通过 `env()` 读取 `.env`，便于不同环境部署。 (`app/config/database.php`)
- **[改进] TestRunner assert 抛出异常** — 之前失败时仅 echo 不抛异常，循环测试会继续执行掩盖错误。现已改为抛 `RuntimeException` 让单测立即失败。 (`tests/run_tests.php`)

### 测试 (Tests)

- 修复了 TestRunner assert 行为，确保测试失败时立即中断
- 累计测试用例：300+（包含本轮新增/调整）

---

## [2.0.1] - 2026-06-07

### 安全修复 (Security)

- **[严重] QueryBuilder SQL 注入** — `join()` 方法的 `$first`/`$second` 参数未经验证直接拼入 SQL，攻击者可通过反引号逃逸注入恶意语句。现已添加 `validateColumnName()` + `sanitizeColumn()` 校验。 (`app/db/QueryBuilder.php`)
- **[严重] QueryBuilder INSERT/UPDATE 键名注入** — `buildInsert()` 和 `buildUpdate()` 中 `$data` 的键名直接拼入 SQL，现已添加 `validateColumnName()` 校验。 (`app/db/QueryBuilder.php`)
- **[严重] CORS 通配符源与凭证冲突** — 当 `allowed_origins` 包含 `*` 且 `supports_credentials` 为 `true` 时，浏览器会拒绝响应。现已修复：有凭证时回退到具体 Origin 并添加 `Vary: Origin` 头。 (`app/middleware/Cors.php`)
- **[严重] CORS 不允许的 Origin 未被拒绝** — 非 OPTIONS 请求中，不在允许列表的 Origin 仍会继续传递到控制器，CORS 保护形同虚设。现已对不允许的 Origin 返回 403。 (`app/middleware/Cors.php`)
- **[中等] CSRF 空 Token 绕过** — 当 Session 启动失败时，`Session::token()` 可能返回空字符串，`hash_equals('', '')` 返回 `true`，导致空 CSRF Token 通过验证。现已添加 `$sessionToken === ''` 检查。 (`app/middleware/CsrfMiddleware.php`)
- **[中等] Blade @json XSS** — `@json` 指令使用 `json_encode()` 未添加 `JSON_HEX_TAG` 等标志，当 JSON 数据包含 `</script>` 时可导致 XSS。现已添加 `JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP`。 (`app/view/Blade.php`)
- **[低] View normalizePath 过度删除** — `str_replace('..', '', $path)` 会删除合法文件名中的 `..`（如 `file..backup.txt`）。现改为仅移除 `../` 和 `/..` 路径遍历模式。 (`app/view/View.php`)

### 运行时 Bug 修复 (Bug Fixes)

- **[严重] Router 控制器参数解析无兜底** — 当控制器方法参数既不在路由参数中、也没有类类型提示、也没有默认值时，该参数被静默跳过，导致 `invokeArgs` 传入参数不足触发 `ArgumentCountError`。现已添加 `else` 分支抛出 `RuntimeException`。 (`app/core/Router.php`)
- **[严重] Router Request 注入丢失中间件修改** — 控制器方法通过类型提示注入 `Request` 时，代码创建 `new Request()` 而非使用 `dispatch()` 传入的请求对象，中间件对请求的所有修改在控制器中不可见。现已使用 `dispatch()` 传入的 `$request`。 (`app/core/Router.php`)
- **[严重] Router 闭包路由缓存损坏** — `cacheRoutes()` 使用 `var_export()` 序列化路由表，但闭包无法被序列化，导致缓存文件损坏。现已添加闭包检查，含闭包的路由表拒绝缓存。 (`app/core/Router.php`)
- **[严重] Application getConfig TypeError** — 对非数组配置值使用点号访问时，`array_key_exists()` 收到非数组参数在 PHP 8 中抛出 `TypeError`。现已添加 `is_array()` 检查。 (`app/core/Application.php`)
- **[严重] Container has() 违反 PSR-11** — `has()` 只检查 bindings/instances/aliases，不检查 `class_exists()`，而 `get()` 会尝试自动构建类，导致 `has()` 返回 `false` 但 `get()` 能成功。现已添加 `class_exists()` 检查。 (`app/core/Container.php`)
- **[中等] Container 无参构造函数多余参数** — 类无构造函数参数时，`newInstanceArgs($parameters)` 传入非空参数触发 `ArgumentCountError`。现改为 `new $class()`。 (`app/core/Container.php`)
- **[中等] Container 别名循环检测清空追踪** — `finally` 块中 `$this->aliasResolving = []` 清空整个追踪数组，嵌套别名解析时外层追踪丢失。现改为 `unset($this->aliasResolving[$abstract])`。 (`app/core/Container.php`)
- **[中等] Pipeline carry() 仅支持对象** — `carry()` 假设管道始终是对象，字符串类名或闭包会触发致命错误。现已支持字符串类名、闭包和对象三种管道类型。 (`app/core/Pipeline.php`)
- **[中等] Request has() 对 null 值返回 false** — `has()` 使用 `isset()` 检查参数是否存在，但 `isset()` 对 `null` 返回 `false`，与 `input()` 行为不一致。现改为 `array_key_exists()`。 (`app/core/Request.php`)
- **[中等] Model __clone 未清除主键** — 克隆已存在模型后 `exists` 被设为 `false`，但主键未清除，调用 `save()` 时触发唯一键冲突。现已添加 `unset($this->attributes[$this->primaryKey])`。 (`app/model/Model.php`)
- **[中等] Model __isset 对 null 属性返回 false** — `__isset()` 对 attributes 使用 `isset()`（null 返回 false），对 relations 使用 `array_key_exists()`（null 返回 true），逻辑不一致。现统一为 `array_key_exists()`。 (`app/model/Model.php`)
- **[中等] Model array cast 返回 null** — `castAttribute()` 中 `array` 类型在 JSON 解码失败时返回 `null`，后续 `foreach` 触发 `TypeError`。现改为返回空数组 `[]`。 (`app/model/Model.php`)
- **[中等] QueryBuilder count() 分页计数错误** — `count()` 未重置 `groupBy` 和 `having`，包含 GROUP BY 的查询返回每组计数而非总行数。现已重置。 (`app/db/QueryBuilder.php`)
- **[中等] QueryBuilder reset() 未重置缓存属性** — `reset()` 未重置 `cacheKey`/`cacheTtl`/`cacheEnabled`，重用 QueryBuilder 时会使用前一次查询的缓存配置。现已添加重置。 (`app/db/QueryBuilder.php`)
- **[低] QueryBuilder fetchAll() 未处理 false** — `PDOStatement::fetchAll()` 失败时返回 `false`，违反返回类型契约。现已添加防御性检查。 (`app/db/QueryBuilder.php`)

### 缓存驱动修复 (Cache)

- **[严重] RedisCache get() 无法区分"不存在"和"值为 false"** — `\Redis::get()` 对键不存在和值为 `false` 都返回 `false`，导致存储 `false` 后读取返回默认值。现使用 `exists()` 先判断键是否存在。 (`app/cache/RedisCache.php`)
- **[严重] RedisCache/MemcachedCache remember() 无法处理 null 值** — `remember()` 使用 `$value !== null` 判断缓存是否存在，无法区分"缓存值为 null"和"缓存不存在"。现使用哨兵对象模式。 (`app/cache/RedisCache.php`, `app/cache/MemcachedCache.php`)
- **[严重] MemcachedCache unserialize() 误判 serialize(false)** — `unserialize()` 对 `serialize(false)` 返回 `false`，被误判为反序列化失败，返回原始字符串而非布尔值。现已添加 `serialize(false)` 特判。 (`app/cache/MemcachedCache.php`)
- **[严重] MemcachedCache increment/decrement 非原子操作** — 使用 get-then-set 模式，并发下丢失更新。现改用 Memcached 原生 `increment()`/`decrement()` 原子操作。 (`app/cache/MemcachedCache.php`)
- **[中等] RedisCache pull() 与 get() 相同的 false 值问题** — `pull()` 同样使用 `$value !== false` 判断，现已使用 `exists()` 先判断。 (`app/cache/RedisCache.php`)
- **[中等] FileCache clear() 错误跳过缓存文件** — `str_contains(basename($file), 'tag_')` 会跳过 MD5 哈希恰好包含 `tag_` 的合法缓存文件，且不清理标签文件。现已移除错误检查并添加标签文件清理。 (`app/cache/FileCache.php`)
- **[中等] FileCache increment/decrement 锁文件泄漏** — `increment()`/`decrement()` 的 `finally` 块未清理锁文件，频繁操作会积累大量 `.lock` 文件。现已添加 `@unlink($lockFile)`。 (`app/cache/FileCache.php`)
- **[中等] TaggedCache set 失败仍标记标签** — 底层存储 `set()` 返回 `false` 时仍执行 `tagKey()`，导致标签数据与实际缓存不一致。现改为仅在成功时标记。 (`app/cache/TaggedCache.php`)
- **[中等] TaggedCache 缺少委托方法** — 缺少 `increment`/`decrement`/`deleteMany`/`pull`/`clear` 等方法，无法在需要 `CacheInterface` 的场景使用。现已补全。 (`app/cache/TaggedCache.php`)

### 模板引擎修复 (Template Engine)

- **[严重] Blade @verbatim 功能完全失效** — `@verbatim`/`@endverbatim` 仅被替换为空字符串，区域内的 `@if`/`@foreach` 等指令仍被编译。现改为编译前提取保护、编译后还原。 (`app/view/Blade.php`)
- **[低] Blade extract 顺序** — `extract($data)` 在 `$__blade = $this` 之前执行，若 `$data` 包含 `__blade` 键会产生短暂变量覆盖。现已将 `$__blade = $this` 移到 `extract` 之前。 (`app/view/Blade.php`)

### 其他修复 (Other)

- **[中等] Logger 无效级别静默丢弃** — `log()` 对无效级别静默返回，违反 PSR-3 规范。现改为抛出 `InvalidArgumentException`。 (`app/log/Logger.php`)
- **[中等] Logger setLevel 无校验** — `setLevel()` 不验证级别合法性，传入无效级别导致后续运行时警告。现已添加校验。 (`app/log/Logger.php`)
- **[中等] Collection map() 丢失关联键** — `array_map()` 传入多数组时重建数字索引，丢失关联键。现使用 `array_combine()` 保留原始键。 (`app/core/Collection.php`)
- **[中等] Collection sortBy() 忽略 options 参数** — `$options` 参数在方法体中从未使用。现已实现 `SORT_STRING`/`SORT_NUMERIC` 选项。 (`app/core/Collection.php`)
- **[中等] Collection first/last 调用不存在的函数** — `\value()` 是 Laravel 辅助函数，LightPHP 中未定义，集合为空时触发 Fatal Error。现改为 `is_callable()` 判断。 (`app/core/Collection.php`)
- **[低] EventDispatcher 嵌套 dispatch 被完全禁止** — 使用布尔值 `$dispatching` 禁止所有嵌套事件派发，合法场景（如注册事件触发邮件事件）被错误拒绝。现改为栈检测，仅阻止同一事件的递归派发。 (`app/core/EventDispatcher.php`)
- **[低] EventDispatcher until/dispatch 语义冲突** — `dispatch()` 中 `false` 返回值先 `break` 再记录，`until()` 看不到 `false`。现已将 `$results[] = $result` 移到 `break` 判断之前。 (`app/core/EventDispatcher.php`)

### 测试 (Tests)

- 新增 22 个缓存驱动单元测试，覆盖 RedisCache、MemcachedCache、TaggedCache、FileCache 的核心功能
- 测试结果：330/333 通过（3 个失败因 PHP 未安装 mbstring/openssl 扩展，与本次修复无关）
