---
name: form-left-open-hunt
description: Bug hunt of a form left open while its record changes (2026-12-25): eight saves that wrote back a value nobody touched, the shared hidden field opened_values, what read clean, what was left (#20716)
module: form_opened_values
---

## What does the save of a form left open write?
- A save writes what the person changed, not what the screen happened to show.
- `includes/fn/form_opened_values.php` (loaded by the screens that use it): the form carries `opened_values`, a short digest of each stored column as it was drawn. The save compares what it would write with the digest, as the column stores it, so a money mask, a date format or a line ending is no change. NULL and 0 differ (`products.tax_rate`: NULL is the default rate, 0 is exempt).
- Columns that mean something together are given as a group: one changed, all are written.
- A form without the field is written as posted. A refused save carries the first digests on.
- A text the rich text editor rewrites by itself counts as changed. A value set back to the opening one counts as untouched.

## Which saves undid a change, before #20716?
- Edit Commission: an order cancelled meanwhile made its commission ineligible; a save made it payable again. Now an unchosen status is not written, and one chosen over a moved status is refused once ("This record changed meanwhile").
- Edit Recurring Commission Profile: a profile the cancellation switched off was switched on again, its `disabled_by_cancel` mark lost.
- Edit Currency: an automatic rate was put back by a new symbol. Untouched rate, base and Keep rate go to `pg_base_move_save()` as kept; a currency made the base still takes its rate of 1.
- Edit Contact: a member's new address, e-mail, end date or affiliate approval. The untouched boxes take the stored values before the checks (`pg_contact_form_keep_unchanged()`), so what the save sets off follows them; no check refuses an untouched value (`ui/contact-form-untouched-value.md`).
- Edit Product: every column without a guard of its own (`pg_pb_untouched_columns()`); a pre-order's switch, date, limit and Backorder go together. A switch that is off posts '' over a stored 0: no change, but for tax rate and pre-order limit. From #21609 also the address, the image code, zones, options and shelf (`*_was`).
- Edit Account (ERP): credit limit, status, payment days, tax number, linked contact.
- Edit Comment: a comment taken off the site was published again. Published, its date and its end are one choice.
- Edit User: the account fields nobody changed stay as stored.
- From #21729 also Edit Short Link, Edit Contact Group, Edit Campaign and Edit Common Region (`ui/open-screen-site-records.md`).

- Edit Event, Calendar, Event Location, Ad, Ad Region and Auto Dialog wrote every untouched field back, the time and the room of a moved event among them: `ui/open-screen-bookings-ads.md`.

## What read clean?
- Already guarded: View Order, returns, product stock, prices, measures, groups and pictures, Edit Product Group, Edit Page, a menu item, a contact's opt-in and groups, a user's rights, reward points, a submitted form, an offer's Enabled, a gift card, a key code, a draft invoice, a purchase order, Next Order Number, a booking, an SMS campaign, Workspace notes.
- A Workspace task: the page of an existing task saves each row at once.
- Seven of the eight records (the product was not tried) deleted while the form was open: not made again, and the save says so.

## What was left?
- A bundle's Backorder box and the Bundle card are written as the screen shows them.
- A plain text where the last save wins is no fault: a short link's address, for one.
- Guarded since: offers, shipping methods and zones, tax zones, countries, states, arrival dates, ship date adjustments, verified addresses, referral sources, product attributes (`ui/open-screen-shop-records.md`).
- Not followed: the site settings panes, My Account in two tabs, the cart in two tabs, the designer beside a page's settings, a folder's rights, ERP till and waybill, ads, supplier feeds.

Tests: `form_opened_values_test.php`, `*_form_left_open_test.php`, `erp_account_left_open_test.php`. Related: docs/memory/ui/two-people-one-record-hunt.md, docs/memory/commerce/order-screen-opened-earlier.md.
