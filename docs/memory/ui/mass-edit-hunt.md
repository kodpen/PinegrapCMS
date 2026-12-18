---
name: mass-edit-hunt
description: Bug hunt of Mass Edit (mass_edit.php, 2026-12-18): renames retried after the save loop, stable grid order, a question before leaving with typed changes; what read clean
---

## What did the hunt fix?
- A grid rename refused because another page held the name is put aside and tried again after the save loop, until a round renames nothing (`pg_page_bulk_retry_renames()`, `includes/fn/page_bulk.php`). Before, the save read pages in table order, so old "contact" to "contact-old" and new "contact-new" to "contact" in one save refused the second when it came first. A swap of two names still refuses both. A rename done in the retry gets its own audit line and touch.
- The grid is ordered `page_name, page_id`: pages that sort alike had no fixed order across the `LIMIT` screens, so one could show on two screens and another on none.
- Leaving the screen with a typed change (Previous page, Next page, Clear, the Find & Replace Apply, closing the tab) asks first ("You have unsaved changes.", browser `beforeunload`); Apply Changes does not ask. Before, the typed values were dropped without a word.
- Tests: `tests/mass_edit_hunt_test.php`.

## What read clean?
- Recycle Bin pages: the list, count, Find & Replace and save all use `$live_pages_where`.
- CSRF (`validate_token_field()` before both actions), the `designer` area gate, escaping of names in the cards and notices, hand-made posts (arrays, a bad `screen`).
- Find & Replace: NULL columns, the length and name checks, a refused apply keeping its fields, the screen it returns to.
- The post of only changed fields: the keyword chips write their input only on a change, so an untouched field is left out.

## What was left?
- Find & Replace renames are not retried: a chain of renames by one pattern can still be refused in table order (needs a regex shift, rare).
- A description with line breaks is posted with CRLF, two characters each against the 255 limit, while the browser's `maxlength` counts one.
