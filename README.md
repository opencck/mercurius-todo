**English** | [Русский](README.ru.md) | [中文](README.cn.md)

# mercurius-todo

The todo list of a conversation for agents on AMPHP, used by the [Mercurius](https://github.com/opencck/mercurius) agent:
items with statuses and subtasks, a write that replaces the list or merges it by item id, the items still to do for a
shortened context, and a store in memory or on PostgreSQL. The rules follow the todo list of hermes-agent.

## Install

```bash
composer require opencck/mercurius-todo
```

PHP 8.2+; the PostgreSQL store needs `amphp/postgres`.

## Use

```php
use Mercurius\Todo\Infrastructure\InMemoryTodoStore;

$store = new InMemoryTodoStore();
$list = $store->load('conversation:42');

$next = $list->write([
    ['id' => '1', 'content' => 'Collect the feeds', 'status' => 'completed'],
    ['id' => '2', 'content' => 'Write the digest', 'status' => 'in_progress'],
    ['id' => '3', 'content' => 'Send it', 'status' => 'pending'],
]);
$store->save('conversation:42', $next, $list->revision); // false when someone wrote in between

$done = $next->write([['id' => '2', 'status' => 'completed']], merge: true);
echo $done->render('Plan:');
// Plan:
// - [ ] 3. Send it (pending)
```

- Statuses: `pending`, `in_progress`, `completed`, `cancelled`; `parent` makes an item a subtask.
- A write with an item without text is refused as a whole (`InvalidTodo`); the list stays as it was.
- Duplicate ids collapse to the last; the item in progress goes ahead of an earlier pending one; dangling and cyclic
  parents are dropped; at most 256 items and 4000 characters per item.
- `render()` shows only what is still to do, keeping the parent of an active subtask; finished items are left out.
- PostgreSQL: `PostgresTodoStore`, table `todo_lists`, migration in `Migrations::directory()`.
- Any store can be checked by extending `Mercurius\Todo\Testing\TodoStoreContract`.

## Develop

```bash
composer install
composer check   # PHPUnit, PHPStan, Psalm
```

## License

MIT, see [LICENSE](LICENSE).
