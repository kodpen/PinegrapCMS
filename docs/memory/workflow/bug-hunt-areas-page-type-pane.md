---
name: bug-hunt-areas-page-type-pane
description: Bug hunt of the designer's Page Type pane (includes/fn/page_type_pane.php, edit_page.php?properties=1, #13890): the type change leftovers it fixed, the issues it opened, what read clean
module: page_type_pane
---

## Which area did the hunt read?
- `includes/fn/page_type_pane.php`, its endpoint in `edit_page.php` (`?properties=1`), the classic save and the Pages list quick edit that share its helpers (`pg_page_quick_type_write()`), the pane in `style_designer.src.js` (`_sdPageType*`) and `tests/page_type_pane_test.php`.

## What did it fix?
- A type change left the old type's rows behind (#13890): a calendar page kept its calendar links, a form list view its filters and browse fields. Set back to that type, the page showed calendars nobody ticked, or filtered the new form's records by the old form's fields, which its editor no longer lists. `pg_page_type_change_leftovers()` names the rows and `pg_page_type_change_drop()` deletes them, for edit_page.php and the quick edit alike.

## What became an issue?
- #13895: a custom form's `form_fields` stay on a type change, and a Billing Information page with its custom form on shows them (the reader takes no `form_type`). Dropping them deletes the operator's form: a decision.
- #13896: a pane save after the type changed elsewhere wrote the posted fields as the new type and emptied its settings; fixed after the hunt: the pane posts the loaded type and the endpoint refuses another (`designer/page-type-pane-in-designer.md`).

## What read clean?
- The endpoint's order: token (`hash_equals`), folder edit access, the type right, fields, page lock, then the custom form, number, WhatsApp and support checks before any write; it writes only the stored page's own type row (`page_id` from the server, never the post).
- The basic user's limits (contact group, private folder, the custom form behind a form list or item view, the offer columns), the layout type rule, the links, and a hook code a non-designer cannot post.
