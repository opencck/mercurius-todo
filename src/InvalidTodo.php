<?php

declare(strict_types=1);

namespace Mercurius\Todo;

use InvalidArgumentException;

/**
 * A write the list refuses as a whole: an item without its text. The list stays as it was.
 *
 * spec: packages/todo/BRIEF.md#решения
 */
final class InvalidTodo extends InvalidArgumentException {
    public function __construct(public readonly string $itemId) {
        parent::__construct(sprintf("Todo item '%s' has empty or missing content. Each item must have a non-empty description.", $itemId));
    }
}
