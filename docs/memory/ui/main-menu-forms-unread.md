---
name: main-menu-forms-unread
description: The main menu's Forms count (MB3b): the person's unread "A custom form was submitted" bell rows, the "Unread" entry and Submitted Forms' Unread filter, opening a submission marks its row read
module: form_unread
---

## What does the Forms row count?
- The person's form submissions whose "A custom form was submitted" bell row (`action = 'form_submited'`) they have not read, among the ones they may open: the red count, hover "{var:1} unread submission(s)".
- Read state is the bell's own, a person each (`notification_reads`); on the schema before it, the shared `notifications.readed` flag. A row addressed to someone else (`target_user_id`) never counts.
- Who may open one is Submitted Forms' folder rule (`pg_submitted_form_list_access()`), the rule the bell's ladder asks too (`pg_notification_form_visible()`), so the count is exactly what the filtered list shows.

## Where is it read and how often?
- `pg_form_unread_menu_count()` in `includes/fn/form_unread.php` (loaded with `require_once`, not by functions.php): one `COUNT` and `MIN(submitted_timestamp)` over `forms` with `pg_form_unread_condition()`, once a page, kept in the session for 60 seconds as `menu_counts.forms_unread` with the person's id, as the Orders count is (`commerce/orders-list-quick-filters.md`).
- The kept count is the person's own: `pg_form_unread_kept()` counts afresh for anyone else, since Log in as user keeps the operator's session, and before the 2026-11-29 hunt the user saw the operator's count for up to a minute.
- The condition is a subquery on `notifications`, never a list of ids: a site whose bell nobody reads holds thousands.

## What does the "Unread" entry open?
- An entry under All Forms while the count is above zero, the same pill on it. It opens `pg_form_unread_menu_url()`: `view_submitted_forms.php?unread=1` with the custom form `[All]`, the search, Unpaid, the advanced filters, Not answered (`answered=any`) and Last 24 hours (`recent=0`) cleared, and all six date parts from the oldest unread submission (when older than the default month) to today, so a range picked earlier hides none.
- On Submitted Forms the toolbar's Unread toggle (`pg-button pg-button-quiet`, `aria-pressed`) shows and switches the filter; it is kept in the screen's session as `unread`, read by `pg_submitted_form_list_filter()` in the simple and the advanced view, so Export and Delete All follow it.

## When does the count fall?
- Opening a submission in Edit Submitted Form (a GET, for a person who manages it) marks every bell row of that submission read for them (`pg_notification_record_opened()`, [[bell-record-opened-reads]]) and drops the kept count, so the next page counts again.
- The bell's Mark read, Mark unread, Remove, Mark all read and Delete All (`includes/panel/notifications.php`) and a deleted submission (`pg_submitted_form_delete()`) drop the kept count too (`pg_form_unread_forget()`), so the next page shows the new number (2026-12-18 hunt, `form-unread-hunt.md`).

Test: `tests/form_unread_test.php`.

Related: docs/memory/ui/notifications-one-inbox.md, docs/memory/ui/notification-links.md, docs/memory/commerce/orders-list-quick-filters.md
