---
name: open-screen-shop-records
description: The shop's and the ERP's screens that show what the assistant changed: how each joined, the guard its save got (pg_form_opened_post), the offer editor, View Return, the Catalog Manager, Quotes
module: form_opened_values, assistant_panel
---

## Which screens?
- The list and the edit screen of product groups and variant sets, offers, gift cards, commissions, returns, ERP accounts and quotes, product attributes, shipping methods and zones, tax zones, countries, states, currencies, arrival dates, ship date adjustments, verified shipping addresses and referral sources; All Cart Quotes, which has no edit screen (its number opens the list on one quote).

## What did a save write back before?
- The whole form as it was opened. Tried on a sandbox, one word typed while the record changed elsewhere: a shipping method's rate, status and zones, a zone's rates and countries, a tax zone's rate, a country's transit days, an arrival date's cut-offs and an offer's dates and status went back to the old values.
- Edit Product Attribute was the worst: an option added meanwhile was deleted and taken off its products.

## How does a save leave alone what nobody typed?
- `includes/fn/form_opened_values.php`: `$now` is the record as the form shows it (field => value: true or false a switch, a list a picker, an int a number, else text; `amount` for a money box, `rows` for a list whose order counts and `html` for a rich text are named). The form prints `pg_form_opened_fields($now)`; the save reads `pg_form_opened_post($_POST, $now)`, where every untouched field already holds what is stored now, so its checks and its write need no change.
- A field the form was not drawn with takes the stored value too. The returned `opened_values` follow for the fields taken: a form drawn again after a refusal carries them on (third argument), so a second change is kept as well. `pg_form_opened_names()` answers the names alone.
- A `liveform` screen needs `$_REQUEST = pg_form_opened_post($_POST, $now) + array_diff_key($_REQUEST, $_POST);` before `add_fields_to_session()`: with `+ $_REQUEST` a switch turned off meanwhile comes back.
- Offers: `state.opened`, a digest a part (`_pg_offer_opened()`); dates are one part, so are all conditions and all results. Attribute options: `options_was`, row by row (`pg_product_attribute_form_options_kept()`). Arrival date cut-offs: the table is one field. Gift card: `expiration_date_was` beside the balance and the notes.
- An ERP quote refuses the first save over a changed quote and says so, as before.

## How do the screens that are no plain form join?
- An editor that draws its own data (the offer editor): `el.pgRecordScreen = {typed, follow, gone}` on the element with `data-pg-records`; `follow(fresh)` answers null for no difference, false when it cannot.
- A page of many small forms (View Return, a quote no longer open): the attribute on the wrapper; it shows the "Reload" line once the page says something else.
- A plain table (Quotes): the attribute on `<table>`, `data-pg-id` on its rows; a row the page no longer has goes.
- The Catalog Manager: `el.pgRecordsList = {again}`; the open group is read again, selection kept, and it waits while a name is typed.
- Rows a script draws before the page is ready (attribute options): `data-pg-records-own` on their card, else the screen finds a difference at every reading.

## What is easily missed?
- `includes/fn/assistant_panel.php` is required before the form is built: Edit Quote required it further down and answered 500.
- On a sandbox a form is filled only with the assistant on (`ws_ai_enabled` 1, `ws_ai_app_id` above 0); without `pg_assistant_fill.js` every change brings the line.
- After a deletion every submit button of the page goes, those of its other small forms too.

Tests: `tests/open_shop_screens_test.php`, `tests/form_opened_values_test.php`. Related: docs/memory/ui/open-screen-join.md, docs/memory/core/form-left-open-hunt.md
