<?php

declare(strict_types=1);

namespace Mercurius\Todo;

/**
 * One step of a plan: an id, what to do, its status and, for a subtask, the id of its parent.
 *
 * spec: packages/todo/BRIEF.md#как-устроено
 * ref: references/hermes-agent/tools/todo_tool.py@e96221fa:L9-L25 — the four statuses and their markers
 */
final class Item {
    public const PENDING = 'pending';
    public const IN_PROGRESS = 'in_progress';
    public const COMPLETED = 'completed';
    public const CANCELLED = 'cancelled';
    public const STATUSES = [self::PENDING, self::IN_PROGRESS, self::COMPLETED, self::CANCELLED];
    /** what is still to be done: shown after the context was shortened */
    public const ACTIVE = [self::PENDING, self::IN_PROGRESS];
    public const MARKERS = [self::COMPLETED => '[x]', self::IN_PROGRESS => '[>]', self::PENDING => '[ ]', self::CANCELLED => '[~]'];

    public function __construct(
        public readonly string $id,
        public readonly string $content,
        public readonly string $status = self::PENDING,
        public readonly ?string $parent = null,
    ) {}

    public function active(): bool {
        return in_array($this->status, self::ACTIVE, true);
    }

    public function withParent(?string $parent): self {
        return new self($this->id, $this->content, $this->status, $parent);
    }

    /** @return array{id: string, content: string, status: string, parent?: string} */
    public function toArray(): array {
        $item = ['id' => $this->id, 'content' => $this->content, 'status' => $this->status];
        if ($this->parent !== null) {
            $item['parent'] = $this->parent;
        }
        return $item;
    }
}
