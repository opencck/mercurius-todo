<?php

declare(strict_types=1);

namespace Mercurius\Todo;

/**
 * The plan of one conversation: ordered items (the order is the priority) and a revision that grows with every change.
 * The value never changes in place: a write gives a new list.
 *
 * spec: packages/todo/BRIEF.md#как-устроено
 * ref: references/hermes-agent/tools/todo_tool.py@e96221fa:L26-L247 (TodoStore) — replace or merge by id, validation,
 *      dedupe, the in-progress step lifted, dangling and cyclic parents dropped, caps, the render of active items; here
 *      a value object kept by a store, not state in process memory
 */
final class TodoList {
    public const MAX_ITEMS = 256;
    public const MAX_CONTENT = 4000;
    private const TRUNCATED = '… [truncated]';

    /** @param list<Item> $items */
    public function __construct(
        public readonly array $items = [],
        public readonly int $revision = 0,
    ) {}

    /**
     * A new list after writing $todos: the whole list replaced, or with $merge the items updated by id in the fields
     * given and new ones added. The revision grows only when something changed.
     *
     * @param list<mixed> $todos
     * @throws InvalidTodo when an item has no text; nothing is written then
     */
    public function write(array $todos, bool $merge = false): self {
        $rows = $merge ? $this->merged($todos) : self::fresh($todos);
        $rows = self::sanitizeParents(array_slice($rows, 0, self::MAX_ITEMS));
        $items = array_map(static fn(array $r): Item => new Item($r['id'], $r['content'], $r['status'], $r['parent'] ?? null), $rows);
        return new self($items, $items == $this->items ? $this->revision : $this->revision + 1);
    }

    /**
     * A list restored from a trusted record, keeping its revision.
     *
     * @param list<mixed> $todos
     */
    public static function restore(array $todos, int $revision): self {
        try {
            // no new revision is made up: the record keeps its own
            return new self((new self())->write($todos)->items, max(0, $revision));
        } catch (InvalidTodo) {
            return new self([], max(0, $revision));
        }
    }

    public function isEmpty(): bool {
        return $this->items === [];
    }

    public function hasActive(): bool {
        foreach ($this->items as $item) {
            if ($item->active()) {
                return true;
            }
        }
        return false;
    }

    /** @return array{total: int, pending: int, in_progress: int, completed: int, cancelled: int} */
    public function summary(): array {
        $count = fn(string $status): int => count(array_filter($this->items, static fn(Item $i): bool => $i->status === $status));
        return [
            'total' => count($this->items),
            'pending' => $count(Item::PENDING),
            'in_progress' => $count(Item::IN_PROGRESS),
            'completed' => $count(Item::COMPLETED),
            'cancelled' => $count(Item::CANCELLED),
        ];
    }

    /** @return list<array{id: string, content: string, status: string, parent?: string}> */
    public function toArray(): array {
        return array_map(static fn(Item $i): array => $i->toArray(), $this->items);
    }

    /**
     * The items still to be done, for the model after its context was shortened: pending and in progress, a parent
     * kept when a child of it is active; finished items are left out, or the model does them again. Null — nothing is
     * active.
     *
     * ref: references/hermes-agent/tools/todo_tool.py@e96221fa:L99-L131 (format_for_injection)
     */
    public function render(string $header): ?string {
        $children = [];
        foreach ($this->items as $item) {
            if ($item->parent !== null) {
                $children[$item->parent][] = $item;
            }
        }
        $lines = [];
        foreach ($this->items as $item) {
            if ($item->parent === null) {
                self::renderItem($item, 0, $children, $lines);
            }
        }
        return $lines === [] ? null : $header . "\n" . implode("\n", $lines);
    }

    /**
     * @param array<string, list<Item>> $children
     * @param list<string> $out
     */
    private static function renderItem(Item $item, int $depth, array $children, array &$out): bool {
        $kids = [];
        $activeKid = false;
        foreach ($children[$item->id] ?? [] as $kid) {
            $activeKid = self::renderItem($kid, $depth + 1, $children, $kids) || $activeKid;
        }
        $keep = $item->active() || $activeKid;
        if ($keep) {
            $out[] = sprintf('%s- %s %s. %s (%s)', str_repeat('  ', $depth), Item::MARKERS[$item->status], $item->id, $item->content, $item->status);
            array_push($out, ...$kids);
        }
        return $keep;
    }

    /**
     * @param list<mixed> $todos
     * @return list<array{id: string, content: string, status: string, parent?: string}>
     */
    private static function fresh(array $todos): array {
        return self::normalizeOrder(array_map(self::validate(...), self::dedupe($todos)));
    }

    /**
     * @param list<mixed> $todos
     * @return list<array{id: string, content: string, status: string, parent?: string}>
     */
    private function merged(array $todos): array {
        /** @var array<string, array{id: string, content: string, status: string, parent?: string}> $rows */
        $rows = [];
        foreach ($this->items as $item) {
            $rows[$item->id] = $item->toArray();
        }
        foreach (self::dedupe($todos) as $todo) {
            if (!is_array($todo)) {
                continue;
            }
            $id = self::text($todo['id'] ?? '');
            if ($id === '') {
                continue; // an item cannot be merged without its id
            }
            if (!isset($rows[$id])) {
                $rows[$id] = self::validate($todo);
                continue;
            }
            $content = self::text($todo['content'] ?? '');
            if ($content !== '') {
                $rows[$id]['content'] = self::cap($content);
            }
            $status = strtolower(self::text($todo['status'] ?? ''));
            if (in_array($status, Item::STATUSES, true)) {
                $rows[$id]['status'] = $status;
            }
            if (array_key_exists('parent', $todo)) {
                $parent = self::text($todo['parent'] ?? '');
                if ($parent !== '') {
                    $rows[$id]['parent'] = $parent;
                } else {
                    unset($rows[$id]['parent']);
                }
            }
        }
        return self::normalizeOrder(array_values($rows));
    }

    /** @return array{id: string, content: string, status: string, parent?: string} */
    private static function validate(mixed $todo): array {
        if (!is_array($todo)) {
            return ['id' => '?', 'content' => '(invalid item)', 'status' => Item::PENDING];
        }
        $id = self::text($todo['id'] ?? '');
        $id = $id === '' ? '?' : $id;
        $content = self::text($todo['content'] ?? '');
        if ($content === '') {
            throw new InvalidTodo($id);
        }
        $status = strtolower(self::text($todo['status'] ?? Item::PENDING));
        $row = ['id' => $id, 'content' => self::cap($content), 'status' => in_array($status, Item::STATUSES, true) ? $status : Item::PENDING];
        $parent = self::text($todo['parent'] ?? '');
        if ($parent !== '' && $parent !== $id) {
            $row['parent'] = $parent;
        }
        return $row;
    }

    /**
     * Duplicate ids collapse: the last occurrence wins, in its position.
     *
     * @param list<mixed> $todos
     * @return list<mixed>
     */
    private static function dedupe(array $todos): array {
        $last = [];
        /** @var mixed $todo */
        foreach ($todos as $i => $todo) {
            $key = is_array($todo) ? self::text($todo['id'] ?? '') : '__invalid_' . $i;
            $last[$key === '' ? '?' : $key] = $i;
        }
        $indexes = array_values($last);
        sort($indexes);
        return array_map(static fn(int $i): mixed => $todos[$i], $indexes);
    }

    /**
     * The step in progress goes ahead of a pending one written before it; a nested list keeps its order, or a subtask
     * would be torn from its siblings.
     *
     * @param list<array{id: string, content: string, status: string, parent?: string}> $rows
     * @return list<array{id: string, content: string, status: string, parent?: string}>
     */
    private static function normalizeOrder(array $rows): array {
        $statuses = array_column($rows, 'status');
        foreach ($rows as $row) {
            if (isset($row['parent'])) {
                return $rows;
            }
        }
        $active = array_search(Item::IN_PROGRESS, $statuses, true);
        if (!is_int($active)) {
            return $rows;
        }
        $pending = array_search(Item::PENDING, array_slice($statuses, 0, $active), true);
        if (!is_int($pending)) {
            return $rows;
        }
        $moved = [];
        foreach ($rows as $i => $row) {
            if ($i === $pending) {
                $moved[] = $rows[$active];
            }
            if ($i !== $active) {
                $moved[] = $row;
            }
        }
        return $moved;
    }

    /**
     * Parents that are not in the list are dropped, cycles broken: such items become roots.
     *
     * @param list<array{id: string, content: string, status: string, parent?: string}> $rows
     * @return list<array{id: string, content: string, status: string, parent?: string}>
     */
    private static function sanitizeParents(array $rows): array {
        $ids = array_flip(array_column($rows, 'id'));
        foreach ($rows as $i => $row) {
            if (isset($row['parent']) && !isset($ids[$row['parent']])) {
                unset($rows[$i]['parent']);
            }
        }
        $parents = [];
        foreach ($rows as $row) {
            if (isset($row['parent'])) {
                $parents[$row['id']] = $row['parent'];
            }
        }
        foreach ($rows as $i => $row) {
            $seen = [$row['id'] => true];
            $node = $row['id'];
            while (isset($parents[$node])) {
                $node = $parents[$node];
                if (isset($seen[$node])) {
                    unset($rows[$i]['parent'], $parents[$row['id']]);
                    break;
                }
                $seen[$node] = true;
            }
        }
        return $rows;
    }

    private static function cap(string $content): string {
        return mb_strlen($content) > self::MAX_CONTENT ? mb_substr($content, 0, self::MAX_CONTENT - mb_strlen(self::TRUNCATED)) . self::TRUNCATED : $content;
    }

    private static function text(mixed $value): string {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
