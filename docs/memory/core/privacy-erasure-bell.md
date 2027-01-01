---
name: privacy-erasure-bell
description: What an erasure does to the bell's lines that hold the person's name or address: an order, money received, an answered quote, a WhatsApp message, an e-mail that could not be sent
module: privacy
---

## Which lines of the bell hold a person?
- `new_order` (`user`: the buyer), `new_comment` (`user`), `erp_money` (`title`: the account), `erp_quote_signed`, `erp_quote_declined`, `erp_quote_change` (`title`: the account), `whatsapp_message` (`title`: the words, `order_total`: the sender), `mail_failed` (`order_total`: the recipient), a site chat's `custom` line.
- The others name their record by its id and read the name when they are drawn (`booking_customer`, `membership_waits`): nothing is left in them.

## What does an erasure do to them?
- A line whose record stays loses the name: "$100.00 from Deleted customer", "Deleted customer signed and accepted quote …". A line whose record goes (a WhatsApp message, a chat, a submission) goes with it.
- `mail_failed` goes too. It is found by the address it shows (entry `mail_failed_bells`), since the queue drops a message sooner than the bell.
- The steps of the records do it, in `includes/fn/privacy.php`: `_pg_privacy_erase_apply_orders()`, `…_erp_cash_transactions()`, `…_erp_quotes()`, `…_whatsapp_inbox()`, `…_mail_failed_bells()`.
- Before (#24197) the name of a customer who had signed a quote or paid, and the address of one whose mail failed, stayed in every staff member's bell.

## What does a new line of the bell do?
- It names its record by the id and reads the name when drawn. One that stores a name gets its step here.

Tests: `tests/privacy_erase_bell_names_test.php`, `tests/privacy_erase_order_bell_test.php`.

Related: docs/memory/core/personal-data-erasure.md, docs/memory/core/privacy-copied-texts.md
