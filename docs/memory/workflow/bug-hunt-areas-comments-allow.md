---
name: bug-hunt-areas-comments-allow
description: Bug hunt of the Allow / Disallow New Comments switch (allow_or_disallow_new_comments.php, 2026-12-09): which thread it changes (pg_comments_allow_switch_thread()), what was read clean, what was left
module: comments
---

## What was read?
- `allow_or_disallow_new_comments.php`, the classic block's button in `get_page_content.php`, the widget's `comment_allow_new_form` and `pg_comments_small_form_hidden_html()` in `includes/fn/widgets_comments.php`, `pg_comments_allow_new()` and `check_edit_access()`.

## Which thread does the button change now?
- `pg_comments_allow_switch_thread($item_type, $item_id)` (`includes/fn/comments.php`) decides. No id, '' or 0: the page's own switch (`page.comments_allow_new_comments`). A whole number 1 to 4294967295 with type `submitted_form`, `calendar_event`, `product_group` or `product`: that item's row in `allow_new_comments_for_items`, the id stored as an integer.
- Anything else ends on "Record not found." (404) and changes nothing: an id with text in it, an item with no or an unknown type.

## What did it fix?
- On PHP 8 an empty item id (a catalog or form item view page whose item was not found, where `$item_id` stays null) went to the item branch, since `'' == 0` is false there: it wrote an item row with id 0 that nothing reads, or "Query failed." in strict SQL mode. The comment form on that page follows the page's switch, so the button seemed to do nothing. It now changes the page's switch.
- On PHP 7 an id like `abc` compared equal to 0 and changed the whole page's switch.
- An unknown type was kept by the `item_type` enum as '' with the id, a row no thread reads.
- The access-denied Site Log line went through `lang()`, in the language of the page the button was pressed on (a `/en/` page); it now uses `pg_log_lang()`. The refusal answers 403 and drops the form's session state.
- Test: `tests/comments_allow_switch_test.php`.

## What was checked and read clean?
- Who may press it: any signed-in user passes `validate_area_access('user')`, then `check_edit_access()` on the page's folder: Designer (1), Manager (2) and above everywhere, a member only with edit rights (2) on the folder or a parent. The block and the widget draw the button on the same test.
- Token: `validate_token_field()` before anything is read; a GET with no posted fields ends on "Record not found.".
- A page that does not exist: "Record not found." (404) before the access test.
- Where it sends the user back: `pg_safe_redirect_path()` refuses an outside address (`//`, `/\`, a scheme, control characters) and sends to the site root.
- The visitor's form follows the new state: the block, the widget and `add_comment.php` all read `pg_comments_allow_new()`; a signed-in POST marks the page cache dirty (`platform/page-cache-invalidation.md`).
- Field lists (`page_id[]=`) are already one value (`core/visitor-form-list-fields.md`).

## What was left, and why?
- Whether the page really shows the posted item (`pg_comment_thread_verify()`, as `add_comment.php` and `add_or_remove_watcher.php` ask): only an editor of the page can post here, and a wrong item writes a row no visitor reads.
- A page in the Recycle Bin can still be switched by its editor; its rows go with the page when the bin is emptied, and no sibling handler refuses it either.
- No message is shown after a change: the button's label flips, which is the screen's long-standing behaviour.
