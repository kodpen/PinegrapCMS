---
name: saved-but-not-written-hunt
description: Bug hunt over saves that say "saved" while nothing, or half, was written (2026-12-29, #23443): what was fixed, how a list is replaced now, what read clean
module: store_zones, submitted_form_writes
---

## How is the list of a record replaced without losing it?
- New rows first, in one `INSERT` of several rows; then the `DELETE` of what is not kept. `db_q()` answers false and goes on, and a caller may already be inside a transaction, so no transaction is opened in a shared function.
- Link tables of one id and one value: `pg_store_links_write($table, $key, $id, $column, $values)` (`includes/fn/store_zones.php`). Form answers: `pg_submitted_form_answer_rows()` before, `pg_submitted_form_answer_rows_delete()` after.
- A screen of many writes asks `pg_db_refused()` before and after: Site Settings (`pg_settings_mark_refused()`), Edit Product Attribute (transaction).

## Which saves lost something or said "saved" for nothing?
- Zones, tax zones, shipping methods (zones, excluded dates), a product's zones: emptied when the new rows were refused.
- Markets: countries gone and "saved"; a delete refused by the database left the market without countries and said it was deleted.
- Bundle contents: gone, product "saved". Order tax number: logged, audited and "saved", not written.
- Site Settings: "saved" over a refused write. End of day time `17.00`, `17`, `5pm`, `25:00` was stored as 00:00; now refused with a message.
- Product attribute: a refused option was lost with the products' links to it, "saved".
- Form answers (Edit Submitted Form, the in-place editor, the applicant's correction page): the answer or file was deleted first; the correction page also said it was saved.

## How were they made to happen?
- A trigger on every table that signals an error when a helper table names it, then each panel form and API write sent once per table it writes. `tests/saved_but_not_written_test.php` does the same over a stand-in `db_q()`.

## What was left?
- Issue #23456: the choices of a form field are deleted before the new ones are written (Edit Field; an error is shown).
- An error is shown, but the save is half made: offers (`edit_offer_f.php`), `offers.delete` and a form update of the API (500), record revision restore, `workspace/changes.php` form write.
- 200 over a refused side write, main one kept: `store.shipping_methods.delete`, `store.calendars.delete` (link rows stay), `contact_groups.delete`, `store.currencies.rates`.
- Not read by the caller: the contents of a copied bundle (Duplicate, design import), `pg_market_move()`, the `stock_moves` line in `stock_locations.php`.
- A date typed wrong is emptied in silence: list cells of arrival dates (02/31), preorder date, a comment's publish date.

## What read clean?
- View Order (save, "Mark as delivered"), e-mail confirmation, contact group members, returns to stock, store credit, ERP profitability, store currencies, Connect apps, the user form, tax parts, bins, product parts, product pictures, privacy settings (a text over 64 KB is refused).
- An unchanged save of all 18 Site Settings screens counts no refused statement, so no false warning.
