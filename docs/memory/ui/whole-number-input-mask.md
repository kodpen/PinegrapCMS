---
name: whole-number-input-mask
description: Panel boxes of whole-number columns take Inputmask's integer alias, never decimal, so a Turkish 1.000 is a thousand; the auto dialog boxes take none
---

## Which mask does a whole-number box take?
- `data-inputmask-alias="integer"` (or `'data-inputmask-alias'=>'integer'` for `$liveform->output_field()`), with `inputmode="numeric"`. Inputmask's `integer` alias is `numeric` with no decimals, so a typed `.` or `,` is ignored and `1.000` becomes 1000.
- Never `decimal`: its decimal point is `.` and it turns a typed `,` into `.`, so a Turkish `1.000` (a thousand) stayed `1.000`, and the save (raw text into an int column, non-strict session) stored 1.
- Money boxes use the `currency` alias instead (`money-field-input-mask.md`).

## Which boxes were fixed?
- Ad region Transition Duration (`includes/forms/ad_region_form.php`; `1.000` was cut to `1.00` by maxlength 4 and saved 1 ms), form list view Maximum Number of Results and per page (`edit_form_list_view.php`), calendar event Initial and Remaining Spots (`includes/forms/calendar_event_form.php`; `1.000` saved one spot, so reservations closed after one).
- The settings' Validity length, reward Goal and Membership length, Remember a tracking code for, and Days before (#21322): on `decimal` a typed `1,000` became 1.000, which an English panel saves as 1.
- Left on `decimal`: slideshow interval, sort orders, widths and the recurrence count, which never reach a grouped thousand. The custom form membership, private and offer days on `page_form.php` are edited in the designer's JSON pane on visual-design pages, which is never masked.
- `tests/whole_number_mask_test.php` pins the ten boxes; the settings ones were tried in a browser.

## Which whole-number boxes take no mask?
- The auto dialog Width, Height, Delay and Frequency (`auto-dialog-shared-form.md`): the integer mask drops a typed `.` or `-`, so `1.5` hours became 15 without a word (#9014). Their save reads thousands groups and refuses a sign or a decimal part with a message, so the box leaves the text as typed. A box whose save casts with `(int)` keeps the mask.

## How does a decimal box read a pasted comma?
- `backend.src.js` extends the `decimal` alias's `onBeforeMask` (it runs on autofill; a paste is read by `number-box-paste.md`): with no thousands separator, the last `.` or `,` becomes the decimal point and earlier ones are dropped, as `pg_parse_commission_rate()` reads it. The stock alias split at `.` only, so a pasted `8,25` became 825 (#4230). A `1,000` that reaches a whole-number box so is 1.000: such boxes take `integer`.
