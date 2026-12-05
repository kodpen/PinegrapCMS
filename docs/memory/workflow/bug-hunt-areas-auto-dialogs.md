---
name: bug-hunt-areas-auto-dialogs
description: The bug hunt of the auto dialogs (pop-ups, 2026-12-04): the three faults fixed, what was read clean, what is no fault
---

## What was hunted?
- Area "auto-dialogs": `view_auto_dialogs.php`, `add_auto_dialog.php`, `edit_auto_dialog.php`, their templates, `includes/forms/auto_dialog_form.php`, `includes/fn/auto_dialogs.php`, `auto_dialog_counts.php`, the pop-up branch of `get_page_content.php` and `page_view.php`, `frontend.src.js` (`init_auto_dialogs` to `open_dialog`), the cart-recovery touch, the consent wait, the API resource `design_dialogs_regions.php`.
- Asked: shown again after closing, before consent, in the editor, frequency and delay across pages, counts, disabled rows, page limit, phone width, keyboard, a second save, rights, the API's fields.

## What did it fix?
- PR "Bug hunt — auto-dialogs", three faults, each with its test:
- A bar or corner pop-up (`show()`) could not be closed with Escape; only a centred one could. `open_dialog()` closes a non-modal dialog on Escape, in `frontend.src.js` and the hand-patched `frontend.min.js` (`tests/auto_dialog_script_test.php`).
- Enabled pop-ups opened over the page editor's Edit mode, covering regions and marking themselves seen in the editor's browser. `pg_auto_dialogs_open_in_mode()` leaves them out; a preview still opens (`tests/auto_dialog_edit_mode_test.php`).
- The list's Frequency was blank for a one-time pop-up while the edit screen's Summary says Once: `pg_auto_dialog_frequency_label()`.

## Which issues did it open?
- None.

## What was read clean?
- The edit form after a refused save keeps the typed values: the form posts to `?id=`, and `add_fields_to_session()` reads `$_REQUEST`, so `field_in_session('id')` holds and no prefill runs.
- Consent wait (stored answer, card reopened), the one cookie and sessionStorage memory, frequency from the shown time, a disabled row never printed, the cart row and the page cache, rights (manager on the screens, `design:write` on the API), the API using the screen's checks and limits, the count beacon's signature, rate limit and staff/crawler gates, the corner card at 390 px (`max-width: calc(100% - 16px)`).

## What is no fault?
- "Only on Page" matches a part of the page name, case-blind ("shop" also opens on "workshop"): the behaviour since LiveSite; a stricter match would change running sites.
- Several pop-ups due at the same moment open together: each row has its own delay.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/auto-dialog-pop-ups.md
