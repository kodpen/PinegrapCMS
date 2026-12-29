---
name: contact-one-name
description: How a contact is named on panel screens, searches and notices: full name, else company, else e-mail (pg_contact_heading_name()); who leaves the address out, who names somebody else
module: contacts
---

## Which function names a contact on the panel?
- `pg_contact_heading_name($contact)` in `includes/fn/contacts.php`: first and last name, else the company, else the e-mail address, else ''. Unescaped: the caller writes `h()`. The nickname, salutation and suffix are never part of it.
- A caller with nothing to show writes the number ("#12"), or its own word ("Contact", "Unknown", "Walk-in sale").
- Public pages use `pg_contact_display_name()` (name, else nickname; never an address or a username).

## Which column must the caller's SELECT read beside the names?
- `business_country`: the name's order follows it (`commerce/address-in-country-order.md`), and a row without it is written in the order of the site's country. A Hungarian contact stood given name first on the order screen and about twenty other places for that reason.
- It is read for the name alone: an API answer or a screen gets no field from it. `erp_contact_search()` reads it for every row, the town and the phone only for who may see them.
- `tests/contact_name_country_test.php` finds the callers itself: a function that names a contact and whose own SELECT forgets the column fails it. A SELECT kept in another function (contact list, Users, connected records, the API's cart quote) has its own check there.

## How does a reader who may not see contacts learn no address?
- The row is read without `email_address`, so the name ends at the company. A new caller asks first who opens its screen.
- Read so: the ERP's contact search without the contacts right (`ui/erp-contact-search-rights.md`), the Cart quotes list, its heading, tag and API answer (the store's right alone opens them), and `customer` in the API's answer to an order it created (`pg_local_order_customer()`: `label` ends at the company, `name` is what Create Order shows).

## Which places name somebody else, on purpose?
- An ERP account opened from a contact is titled by the company first: documents are issued to it (`erp_account_data_from_contact()`).
- A user: the contact's name, else the username (`pg_user_display_name()`, `ws_display_name()`, chat, bookings), in the order of that contact's country: `staff-name-country.md`.
- An order's customer: the billing name first (`pg_order_list_customer_text()`, `erp_order_picker_label()`, Customers Report).
- A volunteer: name, else e-mail; the coordinator writes to the person and sees no company.
- A Workspace channel opened for a lead: the same order, but a leading # is taken off each candidate (`ws_lead_channel_name()`); the scheduled action's SELECT (`scheduled.php`) reads no country yet.
- Recipient suggestions carry a person's name or none: it is written into the mail beside the address (`workspace/mail-suggest.md`).
- Submitted Forms and Recent forms name the contact, else "[No Name]" or the username: they open without the contacts right.

## What did it fix? (PN4 of the plan features-merged-2, #18603)
- One contact had up to four names: the panel search called a company "Unknown", the ERP's search called a contact with an address alone "#12", the dashboard's activity called a nameless contact by the username of whoever saved it, Users and the File Manager's Shared list put the nickname first.
- A Users or Shared row whose contact has a nickname shows the full name now.

Tests: `tests/contact_one_name_test.php` (the rule for a company, an address, a phone, nothing, a "<"; every caller), `tests/erp_contact_search_rights_test.php`. Related: docs/memory/core/person-records-read.md, docs/memory/ui/connected-records-card.md
