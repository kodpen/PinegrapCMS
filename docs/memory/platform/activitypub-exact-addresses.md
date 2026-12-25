---
name: activitypub-exact-addresses
description: How the Fediverse compares an account's address: exact columns, the host in lower case, the path as it is
module: activitypub_inbox, activitypub_outbox, activitypub_moderation
---

## How are two Fediverse addresses compared?
The host part is stored and compared in lower case, the path as it is written. The columns that hold an address compare exactly.
