<?php

declare(strict_types=1);

namespace Mercurius\Todo;

/**
 * Where the plans live, one per place (a conversation, a chat). A write names the revision it was made from, so two
 * writers at once do not overwrite each other silently.
 *
 * spec: packages/todo/BRIEF.md#как-устроено
 */
interface TodoStore {
    /** The plan of a place; an empty list when there is none. */
    public function load(string $place): TodoList;

    /** Saves the plan; false when the stored revision is no longer $expected (someone wrote in between). */
    public function save(string $place, TodoList $list, int $expected): bool;

    public function clear(string $place): void;
}
