---
name: list-replace-more-saves
description: Rights, order tax parts, gift card recipients, product options, pictures and record answers written anew, new rows first and the old ones after; the saves that still delete first and what a loss does
module: folder_right_write, form_answer_replace, product_parts
---

## What happens to a person's rights, an order's taxes or a record's answers when the database refuses one new row?
- What was stored stays: the new rows are written first and the old ones go after them, and the screen or the API answers with the error (#23496). Before, the old rows were deleted first and the save stopped at the refused one: a user without rights, an order without its taxes, a product without options.
- A saved list has the same rows in the same order as before; compared old beside new on a sandbox, with a trigger that refuses a row.

## Which saves are done here?
- Edit User: folders, regions, components, menus, contact groups, calendars, ad regions. Folder access given in the explorer, by an order or by a form: one UPDATE when the person has a row.
- The named taxes of a tax zone, an order and its lines (`tax_parts.php`); the recipients of a gift card (cart, express order, designed cart).
- Workspace: a department's members, the people of a personal plan, of an event, and of a table on the site.
- A product's options and pictures, a product group's attributes, a product cut and pasted between product groups.
- A record's answer: an earlier version put back, the API's update, rows of a collection, the record a product updates when it is sold.

## How is a table without a row id saved?
- `pg_attribute_rows_statements()` (`product_parts.php`): the missing rows in one INSERT, the held ones by UPDATE, the ones no longer named by DELETE, last.
- `pg_form_answer_replace()` (`form_answer_replace.php`): one field of a record, all rows in one INSERT, then the old ids. It returns false for record 0, which an order's own answers have.

## Is a list emptied when its part of the form was not sent?
- Not a product group's attributes (`attributes` missing or cut short) nor a gift card's recipient (a field that is not on the form keeps what is stored). An empty list that was sent still empties it.
- View Visitor Report still empties its filters when `last_filter_number` is missing.

## Which saves still delete first, and what would a loss do?
- `product_group_pictures.php`, `edit_product_group.php`: a product group's extra pictures; the table has no id and the order is the order of writing.
- `workspace/changes.php` (a record's change): the answer of one field. `import_products_f.php`: what a product writes into a record when it is sold.
- `sms_campaigns.php`: a campaign's groups; the save says it failed and keeps the campaign as a draft.
- `mfa.php`: a user's recovery codes; the error is shown, the old codes are gone. `membership_activation.php`: a link that waits to be opened.
- `contacts.php`: the opt-in answers of the contacts added to a group.
- `page_bulk.php`, `theme_file_form.php`: which page style a page has in a theme that is previewed. `theme_designer.php`: the properties of one module of a theme.
- `view_order_report.php`, `view_visitor_report.php`: the filters of a saved report; it would count everything.
- `allow_or_disallow_new_comments.php`: the comment switch of one item; the page's own counts.
- `poll_vote_write.php`: one person's vote. `interact.php`: the ticks of a checklist whose text changed. `roadmap_templates.php`: the steps of a template.
- `translate/content.php`, `translate/store.php`: which texts a record uses (`translation_uses`), written again at its next save.
