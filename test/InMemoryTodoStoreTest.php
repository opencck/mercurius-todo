<?php

declare(strict_types=1);

namespace Mercurius\Todo\Test;

use Mercurius\Todo\Infrastructure\InMemoryTodoStore;
use Mercurius\Todo\Testing\TodoStoreContract;

final class InMemoryTodoStoreTest extends TodoStoreContract {
    protected function setUp(): void {
        parent::setUp();
        $this->store = new InMemoryTodoStore();
    }
}
