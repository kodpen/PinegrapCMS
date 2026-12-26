---
name: bell-lines-read-together
description: The bell's count, its list and the Workspace inbox read their lines and the records they name by id list: queries before and after, how a new kind joins, what may not be copied
---

## How does the bell ask which Workspace lines a person may see?
- `ws_inbox_row_visible()` stays the only rule, asked of every line. What changed (PR #20943) is where the rows come from: they are read ahead, one query a kind of record, and the single readers (`ws_message()`, `ws_task()`, `ws_note()`, `ws_note_access()`, `ws_personal_plan()`, `ws_thread()`, `ws_channel()`, …) answer from them through `ws_row_ahead($kind, $id)`.
- `includes/workspace/rows_ahead.php`: `ws_inbox_rows_ahead($viewer, $rows, $describe)` reads ahead, `ws_rows_ahead_forget()` lets it go. The store itself stands in `access.php`, because an ordinary panel page loads `access.php` and `frame.php` alone.
- The bell's callers (count, list, mark all read, remove all, banners, the app badge, `GET /notifications`) walk their rows with the generator `pg_notification_rows_ahead($rows, $user_id, $describe)`: pages of 500, each read ahead, forgotten in a `finally`.

## What did it cost before?
- One line asked for its inbox row, its reader and its records alone, every 20 seconds on every panel page.
- Queries / CPU ms, administrator, MariaDB sandbox, median of 7. 225 lines of 5 kinds: count 1003 / 45 → 25 / 23, list 2672 / 97 → 29 / 37, Workspace inbox 206 / 33 → 26 / 27. 5 lines: count 35 → 25, list 76 → 29, inbox 35 → 26.
- 405 lines of 9 kinds: count 1588 → 26, list 4517 → 168, inbox 189 → 37.

## What still reads a line at a time?
- In the list only: an approval's own decision, whether a flow run can be tried again, and the lines `ws_inbox_describe()` reads itself (a meeting about to start, mail, a guest's message, a task's note, a timer).
- The list still describes every line it holds, not a page of them: the drawer's filters and counts are made from all.

## What must a new kind of line, or a new list of lines, do?
- A kind that names a record: read it ahead in `ws_inbox_rows_ahead()` (what the rule asks) or `ws_inbox_words_ahead()` (what only the words ask), and let its single reader ask `ws_row_ahead()` first. Without it the answer is right and slow.
- `ws_row_ahead()` answers `false` for "not read ahead" (read it), `null` for "looked for and not there" (do not read again).
- Never decide access in the reading ahead, and never write a second rule for lists.
- A list walks with `pg_notification_rows_ahead()`, or calls `ws_inbox_rows_ahead()` and, only when that answered `true`, forgets in a `finally`. Do not write to the records while they are held: a row kept past its list is an old answer to a question of access.
- `ws_parts()` names `access` for a part that loads a reader which asks `ws_row_ahead()`.

## Which test holds it?
- `tests/bell_lines_ahead_test.php`, with the real access functions on SQLite: 48 states of a line (a channel left, a deleted message, a task handed on, a private note, a plan no longer shared, …) for five readers, a guest and one of narrow rights among them, line by line against read together; the queries with 1 and with 45 lines; that nothing stays held.
- A test that loads one of the readers alone needs `ws_row_ahead()`: load `access.php` or define it answering `false`.

## What would the problem report have had to hold to show this?
- The queries of the bell's count beside how many unread lines the person has. The time alone (26 ms with 5 lines) looked healthy on a quiet account.
