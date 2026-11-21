<?php

declare(strict_types=1);

namespace Mercurius\Todo\Testing;

use Amp\PHPUnit\AsyncTestCase;
use Mercurius\Todo\TodoList;
use Mercurius\Todo\TodoStore;

/**
 * Behaviour every store of plans must have: the in-memory one locally, PostgreSQL in the application.
 *
 * spec: packages/todo/BRIEF.md#проверки
 */
abstract class TodoStoreContract extends AsyncTestCase {
    protected TodoStore $store;
    /** a unique place per test: the database is shared */
    protected string $place;

    protected function setUp(): void {
        parent::setUp();
        $this->place = 'conversation:' . random_int(100_000, 999_999_999);
    }

    public function testAPlaceWithoutAPlanHasAnEmptyOne(): void {
        $list = $this->store->load($this->place);

        self::assertTrue($list->isEmpty());
        self::assertSame(0, $list->revision);
    }

    public function testAPlanIsSavedAndReadBackWithItsRevision(): void {
        $list = (new TodoList())->write([
            ['id' => '1', 'content' => 'Собрать ленты', 'status' => 'completed'],
            ['id' => '2', 'content' => 'Разобрать', 'status' => 'in_progress'],
            ['id' => '2.1', 'content' => 'Meduza', 'status' => 'pending', 'parent' => '2'],
        ]);

        self::assertTrue($this->store->save($this->place, $list, 0));
        $read = $this->store->load($this->place);

        self::assertSame($list->toArray(), $read->toArray());
        self::assertSame(1, $read->revision);
    }

    public function testAWriteOverAnotherWriteIsRefused(): void {
        $first = (new TodoList())->write([['id' => '1', 'content' => 'шаг', 'status' => 'pending']]);
        $this->store->save($this->place, $first, 0);
        $second = $first->write([['id' => '1', 'status' => 'completed']], true);

        self::assertFalse($this->store->save($this->place, $second, 0), 'made from a revision that is gone');
        self::assertTrue($this->store->save($this->place, $second, 1));
        self::assertSame('completed', $this->store->load($this->place)->items[0]->status);
    }

    public function testPlacesAreApartAndAPlanIsCleared(): void {
        $other = $this->place . ':other';
        $this->store->save($this->place, (new TodoList())->write([['id' => '1', 'content' => 'здесь']]), 0);
        $this->store->save($other, (new TodoList())->write([['id' => '1', 'content' => 'там']]), 0);

        $this->store->clear($this->place);

        self::assertTrue($this->store->load($this->place)->isEmpty());
        self::assertSame('там', $this->store->load($other)->items[0]->content);
        $this->store->clear($other);
    }
}
