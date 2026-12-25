---
name: address-columns-exact-collation
description: The address columns of returned mail (mail_bounces) and of application reviewers (application_reviewers) are stored with an exact collation, utf8mb4_bin
module: mail_bounces, application_reviewers
---

## How do mail_bounces and application_reviewers compare an address?
- Both address columns are utf8mb4_bin, so an accent makes another address, in a lookup, a join and the unique key alike. Letter case is folded in the code, by the writer and by the reader.

Related: docs/memory/core/address-columns-joined-exactly.md
