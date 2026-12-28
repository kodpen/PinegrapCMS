---
name: list-table-driver-hunt
description: Bug hunt of the list table driver itself (list_table.php, pg_list_table.js): the long sort value cursor fixed, what read clean, what was left
module: list_table
---

## What was fixed?
- A sort value as long as its column: the cursor (`pg_list_table_cursor_encode()`) holds the last row's sort values, and `pg_list_table_cursor_decode()` refused one over 4,096 bytes. The Site Log sorted by Description (LONGTEXT) with a description of a few thousand letters past row 100: the next batch came back `restarted`, the list jumped to its first row on every scroll and never passed it; "Export this view to Excel" stopped with an error.
- JSON escaped every Turkish letter as `\u00e7` (6 bytes), so a few hundred Turkish letters over three levels did the same.
- Now: JSON keeps letters as they are, and the limit is `pg_list_table_cursor_max()` (1 MB): the cursor comes in a request body already read whole. Test `test_list_table_cursor_carries_a_long_sort_value`.

## What read clean?
- Keyset: ties broken by the id; NULLs both ways (`IS NOT NULL` / `<=> NULL` alternatives); a cursor of another sort or a tampered one restarts and its values are bound, never SQL; text compared by the database collation in both ORDER BY and WHERE, so case and İ/ı tie the same way.
- Count: `COUNT(DISTINCT id)` matches `GROUP BY id`; Contacts groups, Pages RSS view group; branches count per branch.
- Search: `%`, `_` and `\` literal (`pg_list_like_pattern()`), 200 letters and 10 words at most, `!word` with NULL columns.
- Address and request: an unknown sort column, an array for sort, search, order or params falls back to the default or nothing.
- Browser: a later request wins (`request` number), a stale batch of an old filter or search is dropped; the observer and "Daha fazla göster" load only while no batch runs; the end of the list stops loading.
- Selection: a whole-list selection resolves by the condition the browser sends with the list's own WHERE (rights); the bulk endpoints read the condition's params, not the page's.

## What was left?
- A LONGTEXT sort: MySQL orders by its first `max_sort_length` bytes (1,024) while the keyset compares the whole value, so rows that begin alike are skipped or repeated at a batch edge. It was met in the Site Log's description; a list that sorts by a long text gives a shortened expression, as `LEFT(log_description, 120)` there.
- A BIGINT id above 2^53: the cursor's id is bound as text and MySQL compares it as a double. No table is near it.
- The search box restored by the browser on Back: the driver starts with an empty search, so the box may show words the list does not apply. Not tried on a sandbox.
