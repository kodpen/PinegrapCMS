---
name: former-address-followed
description: A personal data request follows the addresses and numbers the person had before a change, read from the audit trail - what is taken there, what is counted, what waits for a tick
---

## What of a record under an address the person had before?
- The export, the erasure and a request's Answer tab follow the former addresses and numbers of the person's contact and of its account (Architect (2027-01-01)): a booking made, a letter sent or a chat held under the old address was missed when the address had changed without a merge.
- They are read from the audit trail's `update` lines, so the tie lasts as long as those lines ("Keep lines for" of the audit trail).

## What is taken at a former address?
- A record with the person's name is taken. One with another name, or tied to another living contact or account, is left and counted.
- A record that names nobody waits for its own tick; beside the tick stands until which day the address was the person's.
- A former address that stands on somebody else's card today is shared like any other (`address-shared-once.md`).
- A caller that cannot ask takes only what matches the name and counts the rest. The passive contacts rule counts a named record there as activity.

Related: docs/memory/core/address-shared-once.md, docs/memory/core/merged-contact-followed.md, docs/memory/core/deleted-contact-old-number.md, docs/memory/core/shared-phone-number-tick.md
