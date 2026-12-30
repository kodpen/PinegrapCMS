---
name: list-replace-more-saves
description: Rights, taxes, options, pictures, answers, opt-ins, votes, ticks and theme settings written anew, new rows first and the old ones after; what a refused row or a part that was not sent leaves
module: folder_right_write, form_answer_replace, product_parts, product_group_pictures, list_rows_replace
---

## What happens to a person's rights, an order's taxes, a record's answers or a saved report's filters when the database refuses one new row?
- What was stored stays: the new rows are written first and the old ones go after them, and the screen or the API answers with the error (#23496). Before, the old rows were deleted first and the save stopped at the refused one: a user without rights, an order without its taxes, a product without options.
- A saved list has the same rows in the same order as before; compared old beside new on a sandbox, with a trigger that refuses a row.

## Which saves are done here?
- Edit User: folders, regions, components, menus, contact groups, calendars, ad regions. Folder access given in the explorer, by an order or by a form: one UPDATE when the person has a row.
- The named taxes of a tax zone, an order and its lines (`tax_parts.php`); the recipients of a gift card (cart, express order, designed cart).
- Workspace: a department's members, the people of a personal plan, of an event, and of a table on the site; a vote; the ticks of a checklist whose text changed.
- A product's options and pictures, a product group's attributes, a product cut and pasted between product groups.
- A product group's extra pictures, a text message campaign's groups, a user's recovery codes, the filters of a saved order or visitor report, the steps of a roadmap template.
- A record's answer: an earlier version put back, the API's update, a Workspace change, rows of a collection, the record a product updates when it is sold; what an imported product writes into a record.
- The opt-in answers of contacts added to a group; a link that waits to be opened (`pg_link_request_keep()`: membership activation, an e-mail address to confirm); a page's style in a previewed theme and the styles a theme keeps; the comment switch of one item; a module's properties in the Theme Designer (Save); the places of translated texts (`pg_tr_uses_replace()`).

## Which helper fits a save?
- Rows with an id: `pg_list_rows_replace()`, or `pg_list_rows_replace_where()` when several columns name the rows together.
- One row a key and no row id: `pg_list_row_replace()`; null as the row deletes it.
- Rows held by a unique key (a vote, a tick): one INSERT … ON DUPLICATE KEY UPDATE, then a DELETE of the ones not named.
- Pages are written one after another (Edit pages, an imported product's fields): what was finished before the refused row stays saved.

## How is a list without a row id saved?
- `pg_list_rows_statements()` (`list_rows_replace.php`): for a list read in the order it was written (a product group's pictures, a campaign's groups). It returns the INSERTs and the DELETEs apart: all new rows go in, then each old row goes by its values and a LIMIT. Used by `pg_product_group_pictures_save()` and `pg_sms_campaign_groups_save()`.
- `pg_product_group_pictures_save()` runs before the group's own UPDATE, so a refused picture leaves the cover and the group as they were.
- `pg_attribute_rows_statements()` (`product_parts.php`): the missing rows in one INSERT, the held ones by UPDATE, the ones no longer named by DELETE, last.
- `pg_form_answer_replace()` (`form_answer_replace.php`): one field of a record, all rows in one INSERT, then the old ids. It returns false for record 0, which an order's own answers have.

## Is a list emptied when its part of the form was not sent?
- No: a product group's attributes (`attributes` missing or cut short), a gift card's recipient (a field that is not on the form) and a saved order or visitor report's filters (`last_filter_number` missing) keep what is stored. An empty list that was sent still empties it.
