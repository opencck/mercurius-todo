<?php

declare(strict_types=1);

namespace Mercurius\Todo\Infrastructure;

use Amp\Postgres\PostgresLink;
use Mercurius\Todo\TodoList;
use Mercurius\Todo\TodoStore;

/**
 * Plans in PostgreSQL, table `todo_lists`: a row per place, the items as JSON and the revision. Saving is one
 * statement that writes only over the expected revision.
 *
 * spec: packages/todo/BRIEF.md#как-устроено
 */
final class PostgresTodoStore implements TodoStore {
    public function __construct(private readonly PostgresLink $db) {}

    public function load(string $place): TodoList {
        $row = $this->db->execute('SELECT items::text AS items, revision FROM todo_lists WHERE place = ?', [$place])->fetchRow();
        if ($row === null) {
            return new TodoList();
        }
        $raw = $row['items'] ?? null;
        $stored = $row['revision'] ?? null;
        /** @var mixed $items */
        $items = is_string($raw) ? json_decode($raw, true, 8) : null;
        $revision = is_int($stored) ? $stored : 0;
        return TodoList::restore(is_array($items) ? array_values($items) : [], $revision);
    }

    public function save(string $place, TodoList $list, int $expected): bool {
        $items = json_encode($list->toArray(), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        return $this->db->execute(
            'INSERT INTO todo_lists (place, items, revision) VALUES (?, ?::jsonb, ?)
             ON CONFLICT (place) DO UPDATE SET items = EXCLUDED.items, revision = EXCLUDED.revision, updated_at = now()
             WHERE todo_lists.revision = ?
             RETURNING place',
            [$place, $items, $list->revision, $expected],
        )->fetchRow() !== null;
    }

    public function clear(string $place): void {
        $this->db->execute('DELETE FROM todo_lists WHERE place = ?', [$place]);
    }
}
