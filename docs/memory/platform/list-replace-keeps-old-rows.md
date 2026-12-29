---
name: list-replace-keeps-old-rows
description: Saves that write a record's list anew (field choices, offer conditions, filters, cut-offs, IP lists): new rows first, the old ones go after; which saves still delete first
module: list_rows_replace
---

## What happens to a list when the database refuses one of its new rows?
- The rows it had stay, those written before the refused one are taken back, the reason is in the PHP error log and the screen says "Query failed". Before (#23456, #23472) the old rows were deleted first: a visitor's form showed an empty pick list, an offer without its conditions applied to everybody, a cart answer was gone with nothing said.
- No transaction: the caller may be inside one, and an old site's tables may be MyISAM.

## How is such a save written?
- `includes/fn/list_rows_replace.php`, loaded with `require_once` by the screen that needs it, not on every request.
- `pg_list_rows_replace($table, $key, $id, $rows)`: a table with an auto id. `pg_list_links_replace()`: a link table of two ids; only the missing links are added, in one statement, and a link standing twice is made one. `pg_form_field_choices_replace()`: `form_field_options` with their `target_options`.
- All return false when refused; the caller ends with `output_error()`. The new rows have new ids, as before: a table whose row id another table holds is updated row by row instead.

## What if two people save the same list at the same moment?
- The save that began to write last stands whole; rows of the other may stay beside it until the next save, never an empty list. A save takes away only what was there before its own rows: rows with an id below its first new one, links it read before writing.
- Never "delete all that are not mine" (`id NOT IN (mine)`): two such saves delete each other's rows. Measured with two processes on 600 offers: 511 left without conditions (#23472, mended in #23516).

## Which saves are done?
- Edit Field and Create Field, a designed form's choices, Edit Offer (conditions first, then the links; a rule's products, an action's shipping methods), the filters and browse fields of a form list view, an arrival date's cut-offs, the firewall's IP lists (`REPLACE INTO`, then the manual rows not written), the product form answers in the designed cart (the field says it), the folder right a form gives (one UPDATE when the user has a row).

## What is not covered in those saves?
- `pg_cf_save_option_names()` stores a renamed choice's earlier value before the choices are written; after a refused save the next good one corrects it.
- A site whose `banned_ip_addresses` has no `list_type` column is still emptied with TRUNCATE.

## Which saves still delete first (read, not changed)?
- `record_revisions.php`: `pg_record_revision_restore_values()`, its INSERT is not checked.
- `workspace/changes.php`: a form's fields. `api/resources/forms.php`: a form's rows.
- `cart_action.php`, `shopping_cart.php`: gift card rows; the shopper sees the error.
- `forms/user_form.php`: folder rights, menus, common regions of a user.
- `content.php`: grants of shared components.
- `edit_product_group.php`, `product_group_pictures.php`, `product_pictures_write.php`: pictures, attributes.
- `product_parts.php`: parts of a set. `sms_campaigns.php`: groups of a campaign.

## Which ones did the list name that nobody has read yet?
- `membership_activation.php`, `import_products_f.php`, `handle_catalog.php`, `page_bulk.php`, `data_site.php`, `whatsapp.php`, `tax_exemption.php`, `order_completion.php`, `time_rates.php`, `translate/content.php`, the filters of `view_order_report.php` and `view_visitor_report.php`, Workspace team settings, schedule, personal plans, roadmap templates.
