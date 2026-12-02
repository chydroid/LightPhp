<?php
declare(strict_types=1);

namespace view;

/**
 * 循环元信息对象（Blade `$loop` 变量）
 *
 * 在 `@foreach` 内部可访问，提供当前迭代的位置与边界信息，
 * 与文档承诺的「`$loop` 对象可用」对齐（此前从未注入，模板中访问
 * `$loop->index` 会得到 Undefined variable 警告并读到 null）。
 *
 * 可用属性：
 *   $loop->index      当前迭代序号（从 0 开始）
 *   $loop->iteration  当前迭代序号（从 1 开始）
 *   $loop->remaining  剩余迭代次数
 *   $loop->count      总迭代次数（无法预知时为 null）
 *   $loop->first      是否第一次迭代
 *   $loop->last       是否最后一次迭代（总数为未知时恒为 false）
 *   $loop->even       是否偶数次迭代（iteration 为偶）
 *   $loop->odd        是否奇数次迭代
 *   $loop->depth      嵌套深度（顶层为 1）
 *   $loop->parent     父级循环的 Loop 对象（顶层为 null）
 */
class Loop
{
    /** @var int 从 0 开始的索引 */
    public int $index;

    /** @var int 从 1 开始的序号 */
    public int $iteration;

    /** @var int|null 总迭代次数；未知时为 null */
    public ?int $count;

    /** @var int 嵌套深度 */
    public int $depth;

    /** @var self|null 父级循环 */
    public ?self $parent;

    public function __construct(?int $count, int $index, int $depth = 1, ?self $parent = null)
    {
        $this->count = $count;
        $this->index = $index;
        $this->iteration = $index + 1;
        $this->depth = $depth;
        $this->parent = $parent;
    }

    /** @return int|null 剩余迭代次数（总数未知时为 null） */
    public function remaining(): ?int
    {
        return $this->count === null ? null : max(0, $this->count - $this->iteration);
    }

    public function first(): bool
    {
        return $this->index === 0;
    }

    public function last(): bool
    {
        return $this->count !== null && $this->iteration === $this->count;
    }

    public function even(): bool
    {
        return $this->iteration % 2 === 0;
    }

    public function odd(): bool
    {
        return $this->iteration % 2 === 1;
    }

    /**
     * 支持属性式访问同名方法（$loop->remaining / $loop->first ...）
     */
    public function __get(string $name): mixed
    {
        if (in_array($name, ['remaining', 'first', 'last', 'even', 'odd'], true)) {
            return $this->{$name}();
        }
        return null;
    }

    public function __isset(string $name): bool
    {
        return in_array($name, ['remaining', 'first', 'last', 'even', 'odd'], true);
    }
}
