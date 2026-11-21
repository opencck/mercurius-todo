<?php

declare(strict_types=1);

namespace Mercurius\Todo\Test;

use Mercurius\Todo\InvalidTodo;
use Mercurius\Todo\Item;
use Mercurius\Todo\TodoList;
use PHPUnit\Framework\TestCase;

/**
 * The rules of a plan, as hermes keeps them.
 *
 * spec: packages/todo/BRIEF.md#решения
 * ref: references/hermes-agent/tools/todo_tool.py@e96221fa:L26-L247 (TodoStore)
 */
final class TodoListTest extends TestCase {
    /**
     * @param list<Item> $items
     * @return list<string>
     */
    private static function ids(array $items): array {
        return array_map(static fn(Item $i): string => $i->id, $items);
    }

    public function testAWriteReplacesTheListAndTheRevisionGrowsOnlyWithAChange(): void {
        $list = (new TodoList())->write([['id' => '1', 'content' => 'Собрать', 'status' => 'pending'], ['id' => '2', 'content' => 'Свести']]);
        self::assertSame(['1', '2'], self::ids($list->items));
        self::assertSame(1, $list->revision);
        self::assertSame(Item::PENDING, $list->items[1]->status, 'no status means pending');

        $same = $list->write([['id' => '1', 'content' => 'Собрать', 'status' => 'pending'], ['id' => '2', 'content' => 'Свести']]);
        self::assertSame(1, $same->revision, 'nothing changed');

        $replaced = $list->write([['id' => 'a', 'content' => 'Другой план']]);
        self::assertSame(['a'], self::ids($replaced->items));
        self::assertSame(2, $replaced->revision);
    }

    public function testAMergeUpdatesOnlyTheFieldsGivenAndAddsNewItemsAtTheEnd(): void {
        $list = (new TodoList())->write([['id' => '1', 'content' => 'Собрать', 'status' => 'in_progress'], ['id' => '2', 'content' => 'Свести']]);

        $merged = $list->write([['id' => '1', 'status' => 'completed'], ['id' => '3', 'content' => 'Отправить'], ['content' => 'без номера']], true);

        self::assertSame(['1', '2', '3'], self::ids($merged->items), 'an item without id is not merged');
        self::assertSame(['Собрать', Item::COMPLETED], [$merged->items[0]->content, $merged->items[0]->status]);
        self::assertSame('Отправить', $merged->items[2]->content);
    }

    public function testAnItemWithoutTextRefusesTheWholeWrite(): void {
        $list = (new TodoList())->write([['id' => '1', 'content' => 'шаг']]);

        try {
            $list->write([['id' => '1', 'content' => 'шаг'], ['id' => '2', 'content' => '  ']]);
            self::fail('an empty item is refused');
        } catch (InvalidTodo $e) {
            self::assertSame('2', $e->itemId);
        }
        self::assertSame(['1'], self::ids($list->items), 'the list stays as it was');
    }

    public function testDuplicatesCollapseToTheLastAndUnknownStatusesArePending(): void {
        $list = (new TodoList())->write([
            ['id' => '1', 'content' => 'первый'],
            ['id' => '2', 'content' => 'второй'],
            ['id' => '1', 'content' => 'первый, исправленный', 'status' => 'DONE'],
            'не пункт',
        ]);

        self::assertSame(['2', '1', '?'], self::ids($list->items));
        self::assertSame('первый, исправленный', $list->items[1]->content);
        self::assertSame(Item::PENDING, $list->items[1]->status);
        self::assertSame('(invalid item)', $list->items[2]->content);
    }

    public function testTheStepInProgressGoesAheadOfAnEarlierPendingOne(): void {
        $list = (new TodoList())->write([
            ['id' => '1', 'content' => 'готово', 'status' => 'completed'],
            ['id' => '2', 'content' => 'потом', 'status' => 'pending'],
            ['id' => '3', 'content' => 'сейчас', 'status' => 'in_progress'],
        ]);

        self::assertSame(['1', '3', '2'], self::ids($list->items));
    }

    public function testDanglingAndCyclicParentsAreDropped(): void {
        $list = (new TodoList())->write([
            ['id' => 'a', 'content' => 'a', 'parent' => 'b'],
            ['id' => 'b', 'content' => 'b', 'parent' => 'a'],
            ['id' => 'c', 'content' => 'c', 'parent' => 'нет такого'],
            ['id' => 'd', 'content' => 'd', 'parent' => 'd'],
            ['id' => 'e', 'content' => 'e', 'parent' => 'c'],
        ]);

        $parents = array_map(static fn(Item $i): ?string => $i->parent, $list->items);
        self::assertNull($parents[2], 'a missing parent');
        self::assertNull($parents[3], 'oneself is no parent');
        self::assertSame('c', $parents[4]);
        self::assertTrue(($parents[0] ?? null) === null || ($parents[1] ?? null) === null, 'the cycle is broken');
    }

    public function testCapsOfItemsAndText(): void {
        $todos = [];
        for ($i = 0; $i < TodoList::MAX_ITEMS + 10; $i++) {
            $todos[] = ['id' => (string) $i, 'content' => 'шаг ' . $i];
        }
        $todos[0]['content'] = str_repeat('я', TodoList::MAX_CONTENT + 50);

        $list = (new TodoList())->write($todos);

        self::assertCount(TodoList::MAX_ITEMS, $list->items, 'the head of the priority is kept');
        self::assertSame(TodoList::MAX_CONTENT, mb_strlen($list->items[0]->content));
        self::assertStringEndsWith('… [truncated]', $list->items[0]->content);
    }

    public function testOnlyWhatIsStillToDoIsRenderedWithParentsOfActiveChildren(): void {
        $list = (new TodoList())->write([
            ['id' => '1', 'content' => 'Собрать', 'status' => 'completed'],
            ['id' => '2', 'content' => 'Разобрать', 'status' => 'completed'],
            ['id' => '2.1', 'content' => 'Meduza', 'status' => 'in_progress', 'parent' => '2'],
            ['id' => '3', 'content' => 'Свести', 'status' => 'pending'],
            ['id' => '4', 'content' => 'Лишнее', 'status' => 'cancelled'],
        ]);

        self::assertSame(
            "План:\n- [x] 2. Разобрать (completed)\n  - [>] 2.1. Meduza (in_progress)\n- [ ] 3. Свести (pending)",
            $list->render('План:'),
        );
        self::assertSame(['total' => 5, 'pending' => 1, 'in_progress' => 1, 'completed' => 2, 'cancelled' => 1], $list->summary());
        self::assertNull((new TodoList())->write([['id' => '1', 'content' => 'x', 'status' => 'completed']])->render('План:'), 'nothing active');
    }

    public function testARestoredListKeepsItsRevision(): void {
        $list = TodoList::restore([['id' => '1', 'content' => 'шаг', 'status' => 'pending']], 7);

        self::assertSame(7, $list->revision);
        self::assertTrue($list->hasActive());
        self::assertSame(5, TodoList::restore([['id' => '1', 'content' => '']], 5)->revision, 'a broken record gives an empty list, not an error');
    }
}
