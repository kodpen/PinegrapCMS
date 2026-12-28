---
name: person-records-hunt
description: Bug hunt of one person kept as contact, user and ERP account (2026-12-28): the Connected records card, the one name, the contact of an address; what was fixed, what read clean, what was left
module: person_records
---

## What was looked at?
- The "Connected records" card on Edit Contact, Edit User, Edit Account, Create Account and the ERP drawer, the one name of a contact, which contact an e-mail address belongs to, and their callers.

## What was fixed (#22613)?
- Several ledger accounts of one contact all read "Ledger account: <balance>", a passive one too. Each now goes by its title and a passive one is marked; a long title wraps (ui/connected-records-card.md).
- A contact's fourth user and sixth account were left out without a word, and an open account past the limit was listed as if it were another one. The limit is 20 and what is left out is said (core/person-records-read.md).
- A contact picked on Create Account or Edit Account and deleted before the save refused every later save, with Unlink hidden (erp/erp-account-contact-link.md).

## What read clean?
- The name: a phone-only contact, a company-only one, the Hungarian order, the longest names.
- The address: letter case and spaces do not matter, a "+" address is a different address, one contact on an address is taken whatever its name (decided).
- Mail senders, leads, checkout, the member profile, the membership link and the paid form link; the delete paths refuse a tied contact; an erased person's token is not shown.

## What was left?
- Only older data has several accounts on one contact. Places that need one account take the lowest or an unordered id, a passive one too: `includes/local_sale.php`, `subscription_customer_price`, `ecommerce`, `local_order`, `includes/erp/waybills.php`, `accounts.php`, `order_bridge.php`, `api_resources.php`, `add_erp_account.php`.
- The ledger line of an account in a foreign currency shows the site currency's balance alone.
- `pg_booking_agenda_contact_id()` and `pg_contact_bookings_contact_ids()` can answer a `user_contact` whose contact is gone; the panel refuses to delete such a contact, so only outside edits make one.

Related: docs/memory/core/person-records-read.md, docs/memory/ui/connected-records-card.md, docs/memory/core/contact-one-name.md, docs/memory/core/contact-of-address.md
