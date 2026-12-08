---
name: bug-hunt-areas-assist-new
description: Bug hunt of the assistant job's New page, new record and new form areas (assist_page_new, assist_record_new, assist_form_new): what was read, fixed in #14327 and left
---

## What did the hunt read?
- `includes/workspace/assist_page_new.php`, `assist_record_new.php`, `assist_form_new.php`, their callers in `changes.php` (kinds, record read, who may, checks) and their tests; `pg_page_draft_move()`, `pg_designer_save_page()`'s folder and draft handling, `pg_rec_new_*` and `pg_shared_component_insert()`.
- Read clean: the template's text places and the words check, the form block placed on the copy, the draft's folder on publish (the save and `pg_page_draft_publish_folder()` fall back to the top folder for a missing, binned or drafts folder), the narrowed folder, new record answers and checks, the new form's fields, names and tree.

## What was fixed (#14327)?
- A new product's drawer showed the price in minor units ("1999" for 19.99), a switch on as "1" and left a switch off out. Each row now goes through `ws_change_show()` (`ws_assist_rn_diff_html()`), as the card prints it.
- A new page a person sent to the Recycle Bin read as on the site: undo said "This page is on the site now", and publishing said "on the site already". `ws_assist_pn_record_of()` now gives `__pn_binned`; `ws_assist_pn_check()` and both writers refuse with "This page is in the Recycle Bin." and never publish it out of the bin.
- A new page whose address or title has no plain letters got the address "form": `ws_assist_fn_address()` takes the fallback as a second argument, `page` for a page.
- A new page's form block (a shared component) stayed in the list when the page was not saved; it is deleted now. A save failing with no error message gives "The operation failed." (page and form).
- The drawer named an untitled template page with nothing; it uses the page's address, as the Permissions tab does.

## What was left, and why?
- A form in the Recycle Bin still holds its name: `ws_assist_fn_check()` refuses a new form of that name. Whether a binned form's name is free is a product question, not a fault.
- `mark_checks` names only record_new and product_new for a new item; with a checklist, a new page or form stays proposed. Safe direction, left.
- A collection with more than 50 fillable fields cannot get a new record (the answers value holds 50 at most). Rare; left.
