---
name: let-people-know-record-tags
description: A "Let people know" line draws the # tags of its text for its reader in the bell, the phone's notice, the Workspace inbox and the API's inbox (notice_words.php, PR #21448)
---

## What does a "Let people know" text with {{record}} show?
- The record's name to a reader who may see the record, its kind's word ("Contact", "Form", "Page") to one who may not; never the tag's code. An order reads "Order #<number>" for both, as a tag in a channel does; a record that is gone reads "Deleted record".
- `{{record}}` fills in as a tag (`<#order:1>`), and the text is stored with it in `ws_scheduled_notices`: the name is given when the line is drawn, by the reader's rights at that moment. So lines stored before read right too.
- Bold, a link, a mention and a channel's tag read as plain words, on one line, as in a message's excerpt.
- Symptom it fixed (issue #21446): the bell showed "New order <#order:1>".

## Where is it decided?
- `includes/workspace/notice_words.php`, `ws_notice_words($viewer, $text)`, asked by the `scheduled_notice` case of `ws_inbox_describe()`. The bell, its banner on a phone, the Workspace inbox, the API's inbox and an assistant's inbox all draw a line there: no second place reads the text.
- `ws_notice_reader()` makes the reader: a right that is not told counts as not held, and an application is held to its scopes (`workspace-app-record-names.md`) whichever door drew the line.
- A run's end (`flow_finished`) goes through `ws_notice_run_words()`: its sentence is the software's own and stays as written, unless a value a box was given brought a tag into it (a table's key that was `{{record}}`).
- The other kinds with words in `ws_scheduled_notices` (a flow shared, a hand-over, leave days) hold names or data of their own shape and are not drawn here.

## A text cut in the middle of a tag?
- Those that store a text cut it at 1000 characters, which may fall inside a tag. `ws_notice_whole()` takes the half tag off when the line is drawn; a shorter text that ends in "<" is what a person typed and stays.

## What does it cost in a long list?
- `ws_notice_refs_ahead()`, at the end of `ws_inbox_rows_ahead()`, reads the records of all lines together, one query a kind of record. What it read answers only for a reader of the very same rights and scopes; another is resolved alone.
- Measured in a warm process, MariaDB sandbox, 30 lines of orders, contacts, forms and pages: 3 queries before the names, 8 with them, for an administrator and for a person of no rights; 1 line: 6.

## What does an application read in a bell line?
- What an application reads names a record only with the scope that reads it, in a line of every kind. Outside a request there is no application, and a line is the person's.

## Which test holds it?
- `tests/bell_notice_words_test.php`: an order, a form, a contact and a page for a reader with the right and one without, an application with and without the scope, a line alone against the same line read together, the half tag, the queries of 2 and 30 lines; and every kind of line whose words name a record.
