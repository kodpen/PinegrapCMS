---
name: erp-isbasi-hunt
description: Bug hunt of the İşbaşı e-document driver (2026-12-17): how İşbaşı's status words are read, which poll error is shown, what read clean and what was left.
---

## How are İşbaşı's status words read?
- Folded to plain lower-case letters first (`erp_edoc_isbasi_fold()`: İ, I, ı → i; ş → s; ğ, ü, ö, ç likewise), then matched: `erp_edoc_isbasi_words_status($status, $reject)` for the outgoing list row, `erp_edoc_isbasi_words_error($description)` for the record's description.
- Order: rejected or cancelled (`red|reject|iptal|cancel`, status and reject note), then error (`hata|error|basarisiz|fail`), then accepted (`basar|tamamlan|kabul|onayl`); no match leaves the status as the record gave it.
- Why: İşbaşı writes states in capitals ("HENÜZ İŞLENMEDİ") and PCRE's `/iu` folds neither the dotted İ nor I to the dotless ı. Before the fix a list row "BAŞARISIZ" matched `başar` and the invoice read **accepted**; "İPTAL EDİLDİ" matched nothing.

## Which error does a failed status question show?
- When neither `GET invoices/{id}` nor the outgoing list could be read, the record's own answer (`erp_edoc_isbasi_error_text($detail)`); it used to show the list's.

## What read clean?
- Line amounts (`unit_price/100`, discount rate or amount), item codes, withholding rate text, internet-sale block, payment type codes, government types, session cache and expiry, 401 re-login, cancel and delete paths, PDF/UBL fetch, inbox amounts (`round()` to minor units).

## What was left?
- A record deleted on İşbaşı's screen: `poll` answers 404 as an error without `'gone'`, so the row keeps its id and a new send is refused until the invoice is cancelled here (the cancel reads 404 as deleted and frees it). Freeing it on the poll needs Paraşüt's other-company guard (erp-parasut-send-failures.md).
- A send whose answer never came (timeout) leaves no id; the next send may leave a second draft at İşbaşı, so it is asked about first (erp-edoc-unclear-answer.md); İşbaşı has no lookup for it.
- ERP VAT is taken per rate (a line may be a kuruş off its rate); whether İşbaşı's total then differs was not tried in the test environment.

Related: docs/memory/erp/erp-isbasi-poll-documents-screens.md
