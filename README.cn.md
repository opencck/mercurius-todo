[English](README.md) | [Русский](README.ru.md) | **中文**

> 本文由模型翻译，尚未经人工审校；如有出入，以英文版为准。

# mercurius-todo

面向 AMPHP 智能体的对话待办列表，由 [Mercurius](https://github.com/opencck/mercurius) 智能体使用：带状态和子任务的条目；写入时可替换整个列表，或按条目编号合并；为压缩后的上下文提供尚未完成的条目；存储可放在内存或 PostgreSQL 中。规则与 hermes-agent 的待办列表一致。

## 安装

```bash
composer require opencck/mercurius-todo
```

PHP 8.2+；PostgreSQL 存储需要 `amphp/postgres`。

## 使用

```php
use Mercurius\Todo\Infrastructure\InMemoryTodoStore;

$store = new InMemoryTodoStore();
$list = $store->load('conversation:42');

$next = $list->write([
    ['id' => '1', 'content' => '收集订阅源', 'status' => 'completed'],
    ['id' => '2', 'content' => '撰写摘要', 'status' => 'in_progress'],
    ['id' => '3', 'content' => '发送', 'status' => 'pending'],
]);
$store->save('conversation:42', $next, $list->revision); // 如果期间有人写入，则返回 false

$done = $next->write([['id' => '2', 'status' => 'completed']], merge: true);
echo $done->render('计划：');
// 计划：
// - [ ] 3. 发送 (pending)
```

- 状态：`pending`、`in_progress`、`completed`、`cancelled`；`parent` 使条目成为子任务。
- 含有无文本条目的写入会被整体拒绝（`InvalidTodo`），列表保持不变。
- 重复编号合并为最后一个；进行中的条目排到更早写入的待办条目之前；悬空和循环的父级被移除；最多 256 个条目，每个条目最多 4000 个字符。
- `render()` 只显示尚未完成的内容，并保留活动子任务的父级；已完成的条目不显示。
- PostgreSQL：`PostgresTodoStore`，表 `todo_lists`，迁移位于 `Migrations::directory()`。
- 任何存储都可以通过继承 `Mercurius\Todo\Testing\TodoStoreContract` 来检查。

## 开发

```bash
composer install
composer check   # PHPUnit、PHPStan、Psalm
```

## 许可证

MIT，见 [LICENSE](LICENSE)。
