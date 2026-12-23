---
name: mail-domain-change-hunt
description: Bug hunt of a firm that moves to a new e-mail domain and sending service in one week: sending domain card, last test, queued mail, a mailbox on a new server; fixed, clean, left
module: mail_domain_health, mail_sending_rows, mail_queue
---

## Which story was it?
- The Support E-mail Address goes from the old domain to the new one, the site sends through another service, and for two weeks both domains work. What still stands on the old one, and does a screen say so?

## What does Sending domain say of an address at another domain?
- The card checks the records of one domain: `DKIM_DOMAIN`, else the domain of the Support E-mail Address (`mail-domain-health.md`). Mail is signed for that domain whatever address it is from.
- A sender at a domain outside it is named in the card's "Other sender domains" row and in the fold's line, so the row never reads "Good" while the site sends from an address its records do not cover.

Related: docs/memory/platform/mail-domain-health.md, docs/memory/platform/company-renamed-hunt.md, docs/memory/workspace/mail-fetch-position.md
