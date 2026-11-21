<?php

declare(strict_types=1);

namespace Mercurius\Todo\Infrastructure;

use Mercurius\Todo\TodoList;
use Mercurius\Todo\TodoStore;

/** Plans in process memory: for tests and for an agent without a database. */
final class InMemoryTodoStore implements TodoStore {
    /** @var array<string, TodoList> */
    private array $lists = [];

    public function load(string $place): TodoList {
        return $this->lists[$place] ?? new TodoList();
    }

    public function save(string $place, TodoList $list, int $expected): bool {
        if ($this->load($place)->revision !== $expected) {
            return false;
        }
        $this->lists[$place] = $list;
        return true;
    }

    public function clear(string $place): void {
        unset($this->lists[$place]);
    }
}
