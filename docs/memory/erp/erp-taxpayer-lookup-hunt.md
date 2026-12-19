---
name: erp-taxpayer-lookup-hunt
description: Bug hunt of the account form's taxpayer lookup (Query button, erp_taxpayer_lookup.php): what was fixed, what read clean
---

## What was fixed?
- A card whose tax number was changed on Edit Account kept GİB's answer about the old number (`einvoice_user`, `einvoice_alias`, `einvoice_checked_at`). `erp_edoc_invoice_expected_kind()` and the drivers read it, so the next invoice went as an e-Invoice to the old number's mailbox. `erp_account_save()` now clears the four columns when `erp_account_tax_number_changed()` says the number is another one; the provider sync already did so for its own changes.
- The answer under the number, and its "Use the registered name" button, stayed after another number was typed, so a click put the old number's company name on the card. The account form and the New account dialog now clear the answer on typing and drop a reply for a number no longer in the box.

## What read clean?
- The endpoint's gates: POST only, JSON on every refusal, ERP switched on, ERP access, the read-only accountant refused (and no Query button for them), the form token, one value per field.
- Spaces and dots in the number (digits only are asked), 10 and 11 digits, the check digits (a TCKN cannot start with 0; a VKN may), the final-consumer number passed on as PR #1114 decided.
- No provider or one without `check_taxpayer`: no button, and the endpoint answers 409 with the E-Invoice card's sentence. A provider error with no text falls back to the button's "could not be read" line.
- Kept on the card only for the card's own number; a new account keeps nothing. The registered name is never written by the lookup; it is clipped to 255 characters.
- The answer is written with `textContent`; the redrawn status line escapes the mailbox.

## What was left?
- Nothing opened as an issue. The status line under the number still shows the card's stored answer while another number is typed and not yet saved; it says what the card holds, so it was left.
