---
name: person-records-merge-census-links
description: MC5 census (2026-12-22), part 2: which fields repeat across contact, user, ERP account and guest, how one finds the others (id, e-mail, phone, tax number, not at all), which copy wins
module: contacts
---

## Which fields repeat?
- Name: contact (first, last, company), account (`title`), guest (`name`); a user has only a username.
- E-mail: contact `email_address`, user `user_email`, account `email` and `invoice_email`. Phone, address, tax number and office: contact and account. Photo: contact only, the others show the contact's.
- A guest repeats only the name.

## How do they find each other by id?
- `user.user_contact` → `contacts.id` ← `erp_accounts.contact_id` (the truth; `contacts.erp_account_id` is a mirror). The contact is the middle: user and account meet only through it.
- One account per contact: `erp_account_link_contact()` (`includes/erp/accounts.php`) refuses a second. One user per contact: `pg_user_contact_holder()` (`includes/fn/user_write.php`), the form and the API ask it.
- Both by check, not by a key, so older data may hold more. `pg_person_rows()` (`includes/fn/person_records.php`, [[person-records-read]]) reads up to 3 users and 5 accounts; `erp_contact_summary()` one user in no order and the lowest account.
- Guest: no id in either direction.

## By e-mail address?
- Newest contact: `ws_lead_contact_find()` (`workspace/customer.php`), `includes/workspace/mail.php` (only when the sender passes the mail check).
- Oldest contact: `pg_event_contact_of_address()` (`fn/events.php`), `pg_booking_agenda_contact_id()`, `pg_booking_message_send()`, `fn/feedback_sends.php`, `ws_flow_mail_contact()`.
- No order given: `fn/widgets_account.php`, `includes/import/write_contact.php`, `import_contacts.php`, `email_preferences.php`.
- Why newest in some and oldest in others: not found.
- User: `user_email` is unique by check, so one hit. A guest order joins an account only when its e-mail is proven (`workflow/decisions-made-product-232.md`).
- ERP account: erasure and export (`fn/privacy.php`, `fn/privacy_export.php`), only a person's account.

## By phone or tax number?
- Phone: only `contacts.mobile_phone`: all contacts of the number for an SMS (`pg_sms_number_contacts()`), the newest for WhatsApp (`pg_whatsapp_contact_by_number()`). No user, account or guest is found by phone.
- Tax number: only account to account (`erp_account_form_check_tax_number_taken()`).

## Which copy wins when they differ?
- None is kept in step; each screen shows its own. A contact is copied to a new account once (`erp_account_data_from_contact()`), gaps filled from the order, the name replaced by the registered title (`erp/erp-taxpayer-lookup.md`).
- Documents use the account. A differing tax number holds the automatic invoice (`erp/erp-order-tax-number-difference.md`); no other difference is told of.
- Checkout writes the contact, not the user or the account (`commerce/checkout-contact-card-update.md`).
- E-mail of user and contact is carried to both only by the site's `email_preferences.php` and the affiliate sign-up. Not by Edit User (`pg_user_update()`), the Users list, a Workspace change, Edit Contact or the Contacts list; the reason: not found.
- Opt-in is spread to every contact of the address by Edit Contact (`pg_contact_form_sync_opt_in()`) and the API (`api_customer_sync_opt_in()`); a Workspace change writes one contact. A contact moved to another address keeps that address's opt-out (`email-address-moved.md`).

## What do merge, erasure and export reach?
- `pg_contact_holders()` lists where a contact's id is kept (`contact-holders.md`); user and account are in it, a guest is not.
- `fn/privacy.php` and `fn/privacy_export.php` name `ws_approval_guests` (by e-mail) but not `ws_guests`: with only a typed name, a guest cannot be found for a person.

Related: docs/memory/core/person-records-merge-census.md, docs/memory/core/person-records-merge-proposal.md
