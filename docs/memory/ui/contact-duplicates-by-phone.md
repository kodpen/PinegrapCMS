---
name: contact-duplicates-by-phone
description: Contacts, All Duplicate Contacts lists contacts with the same phone number too: how two numbers compare across countries, what is no number, that only a person merges them
module: contact_duplicates
---

## Which contacts are duplicates by phone?
- Architect (2026-12-24): contacts with the same phone are listed too, merged by a person only, never by itself. A family, a shop's head office or a switchboard shares one number, so a number alone proves nothing.
- Two contacts are the same by phone when any of their mobile, business or home numbers is one number, in any spelling: the mobile of one may be the home phone of the other. A number a contact has in two of its own boxes makes no duplicate.
- Contacts joined by an address or a number stand together, each contact once; the column "Shared with another contact" says by what. The browser sorts the printed rows by that cell's `data-pg-sort-value`, so the list's sort is `same`, not `email`: sorted by e-mail the groups fall apart.

## When are two numbers the same?
- When their country code and their number are the same (`pg_contact_phone_key()`, `includes/fn/contact_duplicates.php`). Spaces, brackets, dashes, dots and a leading 0 do not count.
- A number written without a country code is read by the contact's country, then by the shop's: for the business phone the business address first, for the other two the home address first.
- Equal last digits of two countries are not the same number.
- A number with an extension is the same only as that number with that extension.
- No number: "0", "-", a short code, an extension alone, one digit repeated, 1234567890, two numbers in one box.
- Not joined: Mexico's old `+52 1` and Argentina's `+54 9` mobile spellings with the national form.

## Who merges them?
- "Merge" on All Duplicate Contacts takes the whole view, so it goes on with e-mail addresses only and leaves contacts that share just a phone number.
- "Merge Selected" merges the ticked contacts that share a phone number too. Its question names each number with the names, e-mail addresses and user accounts of its contacts before anything is merged. The contact that stays keeps its own e-mail address.
- One merge takes at most ten phone groups of up to ten contacts, so the question stays readable, and no group with more than one user account. A group past that is left and counted in the question and in the notice; its contacts with one address are still merged.
- No other door merges contacts, and the Site API, the Workspace and Pinegrap AI list no duplicates.

## What does it cost?
- 100,000 contacts, all duplicates printed at once: 0.65 s (4,000 rows, 91 MB) with addresses alone, 1.35 s (6,250 rows, 161 MB) with phones; a page is now at most about 2,000 rows (`ui/contact-list-duplicates-view.md`). One query reads the phones; only contacts whose last six digits somebody else has are read in full.

Test: `tests/contact_duplicates_test.php`.

Related: docs/memory/ui/contact-list-duplicates-view.md, docs/memory/core/contact-merge-refused.md, docs/memory/core/contact-merge-different-names.md, docs/memory/ui/phone-search-places.md
