[English](README.md) | **Русский** | [中文](README.cn.md)

# mercurius-todo

Список дел беседы для агентов на AMPHP, его использует агент [Меркуриус (Меркурий)](https://github.com/opencck/mercurius): пункты со
статусами и подзадачами, запись, которая заменяет список или сливает его по номеру пункта, пункты, которые ещё не
сделаны, — для контекста после сжатия, и хранилище в памяти или на PostgreSQL. Правила — как у списка дел hermes-agent.

## Установка

```bash
composer require opencck/mercurius-todo
```

PHP 8.2+; хранилищу на PostgreSQL нужен `amphp/postgres`.

## Использование

```php
use Mercurius\Todo\Infrastructure\InMemoryTodoStore;

$store = new InMemoryTodoStore();
$list = $store->load('conversation:42');

$next = $list->write([
    ['id' => '1', 'content' => 'Собрать ленты', 'status' => 'completed'],
    ['id' => '2', 'content' => 'Написать дайджест', 'status' => 'in_progress'],
    ['id' => '3', 'content' => 'Отправить', 'status' => 'pending'],
]);
$store->save('conversation:42', $next, $list->revision); // false, если кто-то записал раньше

$done = $next->write([['id' => '2', 'status' => 'completed']], merge: true);
echo $done->render('План:');
// План:
// - [ ] 3. Отправить (pending)
```

- Статусы: `pending`, `in_progress`, `completed`, `cancelled`; `parent` делает пункт подзадачей.
- Запись с пунктом без текста отклоняется целиком (`InvalidTodo`); список остаётся прежним.
- Повторы номера схлопываются до последнего; пункт «в работе» встаёт перед ожидающим, записанным раньше; висячие и
  циклические родители снимаются; не больше 256 пунктов и 4000 символов в пункте.
- `render()` показывает только несделанное и родителя активной подзадачи; законченные пункты не показываются.
- PostgreSQL: `PostgresTodoStore`, таблица `todo_lists`, миграция в `Migrations::directory()`.
- Любое хранилище проверяется наследником `Mercurius\Todo\Testing\TodoStoreContract`.

## Разработка

```bash
composer install
composer check   # PHPUnit, PHPStan, Psalm
```

## Лицензия

MIT, см. [LICENSE](LICENSE).
