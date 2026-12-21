---
name: gift-card-balance-edit
description: Edit Gift Card writes the balance only over the one it opened with, the notes and date only over the notes it opened with; why, and what a stale save sees
---

## When does saving the gift card screen write the balance?
- The form carries `balance_was`, the balance in minor units when the screen opened. A save whose balance equals it leaves the `balance` column alone and writes only the expiry date and the notes.
- A changed balance is written with `... WHERE id = … AND balance = <balance_was>`. When the card's balance is then not the one typed (an order or the API changed it meanwhile), nothing is saved: the field shows "The balance of this gift card changed while the screen was open: it is now …", `balance_was` becomes the current balance, and saving again writes the typed amount.
- A form opened before the field existed (no `balance_was`) writes the balance as before.
- The hidden `balance_was` field stays in `edit_gift_card.php`; the guarded write is `pg_gift_card_form_write()`, shared with the list's quick edit, which passes the balance its cell opened with as `balance_was` (`ui/list-table-quick-edit-gift-cards.md`); the balance input itself is drawn by the shared `includes/forms/gift_card_form.php` (`ui/gift-card-shared-form.md`).

## When does it write the notes and the expiration date?
- Only over the notes it opened with: the form carries `notes_was`, compared by `pg_gift_card_form_notes_was()` (line ends as `\n`, ends trimmed) and written `AND notes = <stored>` (`pg_gift_card_form_write()`'s `notes_was`). The list's quick edit uses the same helper.
- A cancelled order adds its line to the notes while it expires the card (`order-cancel-gift-cards.md`). A screen opened before saved the old date and notes back: the card was spendable again and the line a restore reads was gone (hunt 2026-12-21, #17260). Now the notes field says "The notes of this gift card changed while the screen was open, for example because its order was cancelled. …" and shows the stored notes and date.
- A form without `notes_was` (opened before) writes as before.

## Why? (#989, PR #1127)
- The other writers change the balance relatively or selectively: an order takes off `balance = balance - amount` (`submit_order.php`), the external API writes only the fields it is sent, the list's quick edit writes the notes `AND notes = '<read>'` and the balance `AND balance = <the one its cell opened with>`. This screen wrote the balance it had read on every save, so a note or a date saved after an order spent part of the card put the spent amount back.

## How was it checked?
- On the sandbox over HTTP with a signed-in session: card at 50,00, an order took 10,00, saving the note with the balance untouched kept 40,00; typing 60,00 over the stale 50,00 refused with "now ₺40,00"; saving again wrote 60,00.
- The amount in the message is plain text (`html_entity_decode()` of `pg_format_money()`): the field's inline feedback escapes it.

Related: docs/memory/ui/money-field-input-mask.md
