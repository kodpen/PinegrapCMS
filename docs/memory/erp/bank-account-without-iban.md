---
name: bank-account-without-iban
description: A bank account without an IBAN on Open a Till and Edit Till: account number, bank code by country, SWIFT code; what is refused and who reads them
module: bank_number, transfer_buyer_account
---

## How does a shop in a country without the IBAN keep its bank account?
- Architect (2026-12-25, issue #20578, the site owner agreed to the columns): `erp_cash_accounts` has `swift_code` VARCHAR(11) and `routing_code` VARCHAR(34) beside `iban`. An account number stands in `iban` itself, as it was written.
- Symptom before (PR #20607): a Canadian shop could not save its account ("This IBAN is not valid."), and its transfer buyers read no account.
- Whether a till has an IBAN is no column. "The account has" (IBAN / Account number, field `number_kind`) stands on what the box holds (`erp_till_number_choice()`), and on an empty box on the store's country. A country changed later changes no saved till, only the default and the bank code's label.

## What tells an IBAN from an account number?
- `pg_bank_iban_shaped()` alone (`includes/fn/bank_number.php`): two letters, two digits, eleven letters or digits more, in any case, with or without spaces, dashes or the word IBAN before it.
- An entry of that shape must be a valid IBAN whichever option is chosen, so a mistyped IBAN is never kept as an account number. A valid one is stored as an IBAN under "Account number" too. An account number that has that shape by chance is refused.
- An account number needs a digit and holds at most 34 characters. A SWIFT code is 8 or 11 letters and digits, stored in capitals without spaces. The bank's code is free text of at most 34.

## What is the bank's code called?
- `pg_bank_country_rules()` is the one list: whether the country's banks use the IBAN, and the name: Routing number (US), Transit and institution number (CA), BSB (AU), IFSC (IN), Sort code (GB, IE), else "Bank code". A country not known counts as one with an IBAN.

## Who reads the number, and what does an account number do there?
- The transfer buyer's box: [[transfer-buyer-bank-account]].
- Cash and Bank: the column's heading is "IBAN or account number" once a till holds one. The printed Cash Book names it by what it is.
- "is also written in" after a changed account (`pg_company_iban_written()`): looked for in one piece and as entered, from seven letters or digits on.
- `GET /erp/cash-accounts` (API, MCP): `iban` or `account_number`, the other one empty, with `routing_code`, `routing_code_label` (the name the store's country gives it) and `swift_code`. There is no route that opens or changes a till.
- Not read by the bank statement import (the person picks the account), the invoice, the quote and the payment reminder: none of them prints a till's number.

Tests: `tests/bank_number_test.php`.
