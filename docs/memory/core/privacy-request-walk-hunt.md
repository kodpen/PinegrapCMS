---
name: privacy-request-walk-hunt
description: Bug hunt of one personal data request from its form to the last copy (2027-01-01, #24051), over records that changed hands: what was fixed, what read clean, what was left
module: privacy_merged, privacy_ws_records, privacy_requests
---

## What was the area?
- One request of one person through Gather, the pack, the letter, the erasure and a second request, over records that changed hands: a former phone number, a merged contact, a contact number given again, a shared address and invoice, a gift, a counter sale, a queue. Also the passive contacts rule and `POST /privacy/requests`.

## How was it tried?
- Made-up people on a sandbox: rows of 21 tables with a known owner, tied by contact, account, address, number or name at random; some 700 sites. Each time the pack was held against what the erasure takes, its counts against the dry run, and everybody else's rows compared before and after.
- One row in each of 188 tables with a code of its own in every text column: which codes outlive an erasure, and is that said on a screen or decided.
- A sample of each of the 194 webhook events about the person in the queue.
- 6,000 orders and 7,000 messages of one person: gather 0.9 s, erasure 0.7 s, 221 MB. (confirmed 1, 2027-01-01)

## What did it fix?
- What carried only the address a merged contact of the same name had was missed, unsaid, when asked from the contact that was kept (`merged-contact-followed.md`).
- A proposed change and an assistant's job about the person's submission, order, return, booking or account kept its values after the erasure (`erasure-workspace-copies.md`).
- The letter said "We keep no personal data about you" while the page said that records were left out in doubt (`privacy-person-accounts.md`).
- The letter and Gather gave 5,000 as the whole number of a section the pack is cut at (`privacy-request-answer.md`).
- A waiting `order.cancelled` event kept the typed reason (`privacy-waiting-events.md`).
- An address or a phone number counts as shared when a record of it is tied to another living customer (`tied-record-is-a-sign.md`).

## What read clean?
- Nobody else's row was changed or given out where a contact, an account, an address of their own or a name says whose it is; pack and erasure agree in every table; a second erasure finds only the consent rows kept as proof.
- Changed subscriptions (answers, address, history), restored and returned orders, an invoice of two orders, queued flow starts and events, the retention rule's checks, the API's one open request an address.

## What was left?
- #24057: an address the person changed without a merge.
- An answer stored for an `Idempotency-Key` (`api_idempotency`) is not searched; it goes after 24 hours when the API is next used.
- Not tried: a real e-mail, MySQL.

Related: docs/memory/core/privacy-engine-hunt.md, docs/memory/core/privacy-centre-hunt.md, docs/memory/data/personal-data-hunt.md, docs/memory/core/personal-data-request-one-person.md
