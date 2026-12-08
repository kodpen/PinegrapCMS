---
name: bug-hunt-areas-email-design-copies
description: Bug hunt of the pages offered as copies of a new e-mail design (includes/fn/email_design_copies.php, PR #14575): what was checked, fixed and left
module: email_design_copies
---

## What was read?
- `includes/fn/email_design_copies.php` whole, its callers (`messages_templates.php`, the `?copy=` line of `add_system_style.php`), `tests/email_designs_test.php`, `designer/email-designs-copies.md`.

## What was fixed (#14575)?
- A page in the Recycle Bin was offered as a copy, a template's e-mail page and a campaign's alike, and `?copy=` opened it: `pg_email_design_copy_source()` now refuses it (`pg_email_design_copy_folder_offered()`, pure).
- A system widget placed inside another shared component (components nest) was not seen, so the order or form e-mail it draws was offered; `pg_email_design_copy_places_widget()` now walks the components it places, eight rounds at most, a stored loop ending.
- The campaigns' list read the latest 100 campaign rows: a page sent again and again (a weekly newsletter) filled them and hid every older page, and campaigns sent from e-mail designs used them up too. `pg_email_design_copy_campaigns_sql()` now takes each page's latest campaign in SQL and leaves the designs folder and the bin out.
- A failed style query or a template without pages no longer warns in a `foreach`.

## What was checked and read clean?
- The same page twice: one `seen` list over both kinds. A deleted page: the `INNER JOIN page` and the folder query. The source page is never written. The limit counts each kind apart; `add_system_style.php` asks for the designer area.

## What was left, and why?
- Template pages are found by the name in the current language (known, `designer/email-designs-copies.md`).
- A user's own page named like a template e-mail page with a number ("email-welcome-2") beside the original is offered under the same title; both are real pages.
