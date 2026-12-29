---
name: workspace-search-words
description: What the Workspace's searches find by words: every word in any order, a quoted phrase, a mentioned member, numbers in any writing, finished tasks named by My Tasks (#19227, #19228)
---

## Where is the rule, and who asks it?
- `includes/workspace/search_words.php`, alone: `ws_search_words_sql($query, $fields)` is the condition, `ws_search_phrase_first()` reads the rows with the whole phrase before the others, `ws_search_holds()` is the same rule on a text already read.
- Asked by the search box (Ctrl+K; so GET /workspace/search and MCP), the # list's messages, Pinegrap AI's search_messages, My Notes, the Decision Timeline, My Tasks and every `ws_tasks_list()` search. A new search asks it too and writes no LIKE of its own.
- Panel records (`ws_ref_search()`), Pinegrap AI's `search_records` and mail keep their own.

## What does it find?
- Every word, in any order, punctuation around a word left out. Words in quotes ("…", “…”, „…“, «…», 「…」) stay a phrase; one still open runs to the end. `%` and `_` are letters.
- ß and ss, œ and oe, æ and ae are one spelling (`pg_list_search_spellings()`, #20680, #23409): LIKE compares letter by letter, so the collation's ß = ss does not hold in it. The panel lists' search (`pg_list_search_where()`) asks the same. "oe" for "ö" is not read.
- A member's name: it begins a word of their name ("dem" is Demir), or stands anywhere in it in a script without blanks. Read from `ws_refs` for messages, from the text for notes; disabled accounts count, as their name still stands in the text.
- The whole phrase first, also over a mention ("Ayşe Demir approved") and a line end. My Tasks, My Notes and the Decision Timeline keep their own order.

## What counts as a number's separator?
- Thousands: `.` `,` a blank (also the narrow and the no-break one) `'` `’` `٬`, only between whole groups of three (or 1,25,000). So "12500" finds "12.500" and never "12:500" or a date.
- "12.5" is a fraction: it finds "12,5", never "125". Under four digits without a fraction, or with a leading 0, a number is a plain word.

## What does it cost?
- 50,000 messages, one to five words, MariaDB 10.11 and MySQL 8.0: one word as before (110 to 340 ms), several words 200 to 420 ms where one phrase took 400 to 1,290.
- Why: each word reads the raw text; the REPLACEs a phrase needs are asked only of rows that hold its words. A number is one LIKE ('%12%500%') before its forms. The mentions' inner query stands in a derived table, else MySQL asks it for each row (twice the time).

## What does the screen show?
- The answer's `marks` (`ws_search_marks()`) are marked, a number as it is written there; a line whose words stand far apart shows two parts (`ws_palette_snippet()`).

## What does My Tasks say about finished tasks?
- A search with "Open tasks" set: `finished` in the answer of `ws_tasks` (`ws_my_tasks_finished_found()`, the reader's rights). The empty List says "3 finished tasks match" with "Show finished tasks"; with open ones found the line stands under them. The Board has it over its empty columns, else below them.
- The press sets Filter to "Finished tasks" and, on the Board, moves to the first column with a card.
- "T-41" finds the task by its number there too; who else reads it, and lists of numbers: `assistant-numbers-read-and-named.md`.

## What stays open?
- Asking for one writer or a span of dates (option C of #19227): not built.

Related: docs/memory/workspace/finding-old-things-hunt.md, docs/memory/workspace/workspace-text-fold.md
