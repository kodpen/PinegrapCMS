---
name: bank-account-without-iban
description: A bank account without an IBAN on Open a Till and Edit Till: account number, bank code by country, SWIFT code; what is refused and who reads them
module: transfer_buyer_account
---

## How does a shop in a country without the IBAN keep its bank account?
- Architect (2026-12-25, issue #20578, the site owner agreed to the columns): `erp_cash_accounts` has `swift_code` VARCHAR(11) and `routing_code` VARCHAR(34) beside `iban`. An account number stands in `iban` itself, as it was written.
- Whether a till has an IBAN is no column: it is read from what the box holds. The select on the form ("IBAN" / "Account number") starts from the store's country.
