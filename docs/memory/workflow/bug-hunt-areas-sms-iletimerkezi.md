---
name: bug-hunt-areas-sms-iletimerkezi
description: The bug hunt in the İleti Merkezi SMS driver (2026-12-08): a coded 429 never retried, a coded 5xx a clean failure, the sender check refusing on an outage; what was read clean and what is left
---

## Which area was it?
- `sms-iletimerkezi`: `includes/sms/iletimerkezi.php` and `tests/sms_iletimerkezi_test.php`: the send request, the answer codes, retry and uncertain, the sender check, the inbox reader.
- Compared with İleti Merkezi's documentation of 2026-08-05 (send-sms, get-sender, authentication, error-codes), read on 2026-12-08. Not tried on a live account.

## What was fixed?
- A JSON code 429 (İleti Merkezi throttles abnormal traffic) was a final refusal: a queued message failed for good. Now retried later like a bare 429, with its own sentence.
- A JSON code 500/502/504 was a clean failure: the queue showed it failed and Retry could send a second copy. Now `uncertain`, as a bare 5xx already was (Twilio's driver does the same).
- The sender check on save marked the API Hash refused on a JSON 429 or 5xx, so the account could not be saved during an outage. Now "could not ask": saved unchecked.
- Rules now in `platform/sms-iletimerkezi-driver.md`.

## What was read and found clean?
- The request: `receipents` under `order.message`, `iys` always sent, `iysList` BIREYSEL for a marketing text, key and hash passed unchanged, Turkish text as UTF-8 JSON (`pg_sms_text()` keeps it valid).
- Numbers: only `905XXXXXXXXX` passed on; anything else is refused before a call. Order id kept as a string. Sender list: a list or a single name.
- The 401 text names the panel places the documentation names. No secret reaches an error text or the queue's last error: only İleti Merkezi's status message.

## What is left, and why?
- Delivery report (`get-report`) and balance (`get-balance`): the driver reads neither, and no other SMS driver does; a feature, not a fault.
- 460 also means "longer than 11 characters or Turkish characters"; the text says "not approved". The save only keeps a sender from the approved list, so it is not met.
- `get-inbox` is not in İleti Merkezi's English documentation any more; its fields could not be checked again.

Related: docs/memory/platform/sms-iletimerkezi-driver.md, docs/memory/workflow/bug-hunt-areas-sms.md, docs/memory/workflow/bug-hunt.md
