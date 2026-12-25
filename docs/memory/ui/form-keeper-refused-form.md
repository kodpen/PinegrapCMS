---
name: form-keeper-refused-form
description: Which form of a screen with several counts as unsaved after a refused save (#20345): what the form keeper stores of the form that was sent and how it finds it again on the page drawn anew
---

## After a refused save, which forms of the screen count as unsaved?
- Only the form that was sent. Before, every form of the page was marked, and sending the corrected one still asked "Leave site?" for the untouched others (Application Access, an account's prices, store credit on a user's screen).
- The other forms go on being compared with what they were: one with typed work in it still asks when a neighbour is sent.

## What is stored of the sent form?
- `sessionStorage` `pg_form_sent`: the page's path, the time, and `sentMark()`: the form's id, address, the names of its hidden and submit fields, and a short digest of each of their values and of the address's query. No value, no name of a typed field, never the form token.
- The marks are taken when the page is ready (`mark()`), before scripts and the pressed button add hidden fields. Another send replaces the stored mark; one into another window or frame (`target`) leaves none.

## How is it found on the page drawn anew (`refusedForms()`)?
- The page's only form is the one. Else: the form with the same id; else, among forms with the same address and field names, the one whose values agree; equal twins by their place among each other.
- A value all of them share (`send_to`, a count) may have changed and is left out; with fewer such forms than before the sent row may be gone, so every value has to agree. A row that is gone never marks its neighbour.

## The form is not found again. What then?
- The forms on screen that hold a field marked wrong, or stand in the same `dialog` or `.card` as an error box, count as unsaved; if there is none, none is marked and the ordinary comparison goes on. Marking them all would bring the false question back, and a form the screen no longer draws holds no typed work to lose.
- A form in a closed window is marked but asks only once the window is open again (`shown()`).

## Which page counts as the answer of the send?
- The one the send opened: its start (`performance.now()` back from now) lies within 10 s of the send, however slow the server was (`answersSend()`). Before, a mark left by a download made a later visit to the same address with an error of its own ask.
- The way back from an error page without a form has no such limit; out of the browser's page cache the form sent last is taken itself (`last`), not every form a script had stored.

Tests: `tests/form_keeper_test.php`.

Related: docs/memory/ui/form-keeper.md, docs/memory/ui/form-keeper-saved-mark.md
