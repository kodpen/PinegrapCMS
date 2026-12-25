---
name: contact-duplicates-by-phone
description: Contacts, All Duplicate Contacts lists contacts with the same phone number too: how two numbers compare across countries, what is no number, that only a person merges them
module: contact_list
---

## Which contacts are duplicates by phone?
- Architect (2026-12-24): contacts with the same phone are listed too, merged by a person only, never by itself. A family, a shop's head office or a switchboard shares one number, so a number alone proves nothing.
- Two contacts are the same by phone when any of their mobile, business or home numbers is one number, in any spelling: the mobile of one may be the home phone of the other. A number a contact has in two of its own boxes makes no duplicate.
- Contacts joined by an address or a number stand together, each contact once, and the row says by what it is the same.

## When are two numbers the same?
- When their country code and their number are the same (`pg_contact_phone_key()`, `includes/fn/contact_duplicates.php`). Spaces, brackets, dashes, dots and a leading 0 do not count.
- A number written without a country code is read by the contact's country, then by the shop's: for the business phone the business address first, for the other two the home address first.
- Equal last digits of two countries are not the same number.
- A number with an extension is the same only as that number with that extension.
- No number: "0", "-", a short code, an extension alone, one digit repeated.

## Who merges them?
- "Merge" on All Duplicate Contacts takes the whole view, so it goes on with e-mail addresses only and leaves contacts that share just a phone number.
- "Merge Selected" merges the ticked contacts that share a phone number too. Its question names each number with the names, e-mail addresses and user accounts of its contacts before anything is merged.

Test: `tests/contact_duplicates_test.php`.

Related: docs/memory/ui/contact-list-duplicates-view.md, docs/memory/core/contact-merge-refused.md, docs/memory/core/contact-merge-different-names.md, docs/memory/ui/phone-search-places.md
