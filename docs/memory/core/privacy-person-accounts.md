---
name: privacy-person-accounts
description: Which ERP accounts the personal data export and the erasure take as the person's own (pg_privacy_person_accounts()), what is left out and counted, and the sentence staff read
module: privacy_accounts
---

## Which rule do the export and the erasure follow?
- Architect (2026-12-29, agent channel message 12920): both read ONE function, `pg_privacy_person_accounts()` (`includes/fn/privacy_accounts.php`), through `pg_privacy_erase_scope()`. An account that is not the person's keeps its data, its documents too, and it is counted.
- Every section of a person's data copy follows the persons chosen ([[personal-data-request-one-person]]).

## Which accounts are looked at?
- Those the person's contacts name (`contacts.erp_account_id`), those linked to them (`erp_accounts.contact_id`), those of their orders, and those with their address as `pg_privacy_address_where()` reads it. Never `ERP_WALKIN_ACCOUNT_ID`, not counted either.

## Which of them are the person's own?
- A company's (`is_person = 0`) never, not even linked to their contact.
- Linked to a contact that still exists: that contact decides alone.
- Linked to none: the name agrees TOGETHER with the person's e-mail address, phone number or full postal address (the measure of `workflow/decisions-made-product-381.md`). A name alone is not enough, an address alone neither. One that somebody else's contact names is not theirs.
- A name or number from an order that only their user account placed proves nothing.

## What happens to the rest?
- `account_ids` are taken, `left_account_ids` are left. The order itself stays in the copy, and the erasure still replaces the person's fields on it.
- An erasure finished later keeps the side each account had the first time (`pg_privacy_erase_scope_kept()`); one already taken is not counted as left.
- `pg_privacy_accounts_left_text()` gives the number its own sentence on Personal data export, Personal data erasure and the request's Answer tab. It is for staff: the person's file does not carry it.

- Architect (2026-12-31): when the contact is deleted, every account of its number lets the number go (`contact_id` 0), those left out too, an earlier holder's of the same number not (`_pg_privacy_erase_apply_contacts()`). Nothing else of an account left out changes. The passive contacts rule goes through the same step.

## What is said when accounts left out are all that was found?
- The page of a personal data request says what happened (`tests/privacy_request_says_what_happened_test.php`, #23644).
- The prepared answer (`pg_privacy_request_answer_text()`) says that no record was found that can be told to be theirs, and asks for another name or a company name they used. Where records were found and accounts left out, only that last sentence is added.
- So it says where nothing was found and anything else was left out (`pg_privacy_request_unsure()`: records of the address, of an old number, of a phone number under another name or not ticked, a place): the letter never says "We keep no personal data about you" while the page says that something may be theirs.
- The answer never carries the number or a detail of those accounts: they may be somebody else's.

## How is it held?
- `tests/privacy_persons_chosen_test.php`: the rule on made-up people, and that the copy and the erasure read the one function.

Related: [[personal-data-erasure]], [[personal-data-export-document-mails]], [[personal-data-request-one-person]]
