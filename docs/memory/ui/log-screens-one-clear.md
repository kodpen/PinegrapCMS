---
name: log-screens-one-clear
description: Clearing a whole log (Performance, Firewall, 404): one "Clear Log" row in the toolbar's overflow menu, who may (pg_log_clear_allowed()), the refusal of a post, what stays with the screen
module: log_clear
---

## Who may clear a log?
- `pg_log_clear_allowed(MASS_DELETION, USER_ROLE)` (`includes/fn/forms.php`): administrators, or everyone who opens the screen while mass deletion is on (`workflow/decisions-made-product-21.md`). One rule on the Performance Log, the Firewall Log and the 404 Log. (confirmed 1, 2026-12-25)
- What changed: a manager or designer cleared the Firewall Log and the 404 Log with mass deletion off; now the row is not drawn and a post is refused with "Access denied" and logged.

## Which helpers draw and guard it?
- `includes/fn/log_clear.php`, loaded with `require_once` by the three screens (`tests/log_clear_test.php`):
- `pg_log_clear_item($action, $question)`: the "Clear Log" row, a token form that posts `submit_clear`; the question is asked by the shared `data-confirm-content` handler. Its value `delete` gives the dialog's button the look of a delete: "clear" is not a word `pgConfirmButtonDeletes()` knows.
- `pg_log_clear_menu($items)`: the overflow menu; no row, no button.
- `pg_log_clear_require($can_clear)`: called after the token check and before anything is emptied.

## What stays with each screen?
- What it empties, its notice and where it lands: the Performance and Firewall logs on the filtered view, the 404 Log on the bare list.
- Clear Reports on the Firewall Log (policy reports, a file) keeps its own row and its right: everyone who opens the screen. A manager sees the menu only when there are reports.
- Deleting one address of the 404 Log stays for everyone who opens it.
- The Site Log keeps its own delete controls: Delete All Site Logs needs mass deletion on, for administrators too. The shared rule there would let more people delete. (confirmed 1, 2026-12-25)

Related: docs/memory/ui/log-screens-shared-filters.md, docs/memory/ui/confirm-button-panel-dialog.md, docs/memory/ui/admin-screen-toolbar-rules.md
