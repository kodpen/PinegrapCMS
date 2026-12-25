---
name: phone-number-that-can-exist
description: Which phone number the checkout, the address book, My Account's profile and the storefront API take (4 to 15 digits, the usual marks, an extension), who checks it, and what an old bad number does
module: address_lengths
---

## Which phone number is taken?
- `pg_phone_number_can_exist()` (`includes/fn/address_lengths.php`, pure): digits with spaces, `-`, `.`, `/`, `(` and `)` between them, one `+` at the start (also inside the first bracket), 4 to 15 digits, then an extension after `x`, `ext` or `#` if there is one. Its digits are not counted.
- 15 is the longest number E.164 knows; 4 because some countries have subscriber numbers that short. No rule of one country: no fixed length, no leading zero asked for.
- Read as pasted (`pg_phone_number_pasted()`): invisible marks, long dashes and the digits of other scripts are no fault. What is stored stays what was typed.

## Who checks it?
- `pg_address_liveform_lengths()`, so every door of the length check ([[address-text-lengths]]) and no other: billing step, express order, shipping address, address book, profile, storefront API. Never on the way back from a payment gateway; a marketplace's order never passes it.
- The fields are `phone_number`, `phone`, `home_phone` and `mobile_phone` behind any prefix (`pg_address_phone_field()`). A fax is not asked.
- The check stands behind the required fields: `validate_required_field()` takes back the error of a field that holds a value. `submit_order()` asks it once more for the billing fields of an express order, behind its own required checks.
- An empty box is no fault of this check; whether a phone is required stays the door's own question.

## What does an old number that does not fit do?
- Nothing touches it where it is stored. A form that shows it comes back with the box marked until it is mended (or emptied where it is not required). A design without the box is not stopped: only posted fields are read.
- The storefront API judges a changed address as it is left behind, so an old bad `phone` is 422 on `phone` until it is sent too; the profile judges the sent fields only.
- "Update" on the express order still writes a new quantity while the number is refused; the order is not placed and the contact not written.

- Architect (2026-12-25): a number that does not fit is refused wherever its box is on the form that is sent, typed or filled in from an earlier order. Not asked: a gateway's return, an order past the billing step, a renewal, a form without the box, an order staff enter in the panel, one a marketplace or the Site API sends.
- The sentence names the box by the label the forms draw ("Phone", "Main Phone"), so a buyer who did not type the number finds it.

## Which boxes?
- `type="tel"` with `autocomplete="tel"`: the classic screens write both; a designed form gets them from `pg_address_lengths_tree_stamp()`. An `autocomplete` the design set is kept.
- A refused box of a design is marked with its text beside it: `pg_address_phone_errors_tree_mark()`, and `pg_address_phone_box_marks()` for the parts of the express order drawn as markup. The other address fields of these designs still only have the alert's sentence ([[form-field-errors]]).
- The affiliate sign-up's designed box gets the same `type` and `autocomplete` from the stamp; its number is not checked.

## What was the symptom?
- Two orders of a running site carried phone numbers of 17 and 19 digits (#21135); letters were taken as well. A carrier's label, an SMS and a call need a number that can exist.

Tests: `tests/phone_number_can_exist_test.php`.

Related: docs/memory/commerce/address-text-lengths.md, docs/memory/platform/sms-number-country.md
