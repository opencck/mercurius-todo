-- Планы бесед: по строке на место (беседу, чат), пункты в JSON и ревизия, которая растёт с каждым изменением.
-- spec: packages/todo/BRIEF.md#как-устроено

CREATE TABLE IF NOT EXISTS todo_lists (
    place text PRIMARY KEY,
    items jsonb NOT NULL DEFAULT '[]',
    revision integer NOT NULL DEFAULT 0,
    updated_at timestamptz NOT NULL DEFAULT now()
);
