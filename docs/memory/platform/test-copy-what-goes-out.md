---
name: test-copy-what-goes-out
description: What the scheduled task of a restored copy still sends, sender by sender - with a new encryption key and with config.php copied too - and what stops the rest.
module: site_outside
---

## Which copy is meant?

- A backup holds the files and the database, not `data/config.php`. The installer keeps the target's `ENCRYPTION_KEY`, takes the one typed (`restore-site-key.md`) or makes a new one; without the old key, values the live site sealed cannot be read: "new key".
- "Same key" is a copy whose `config.php` was copied too.
- In both the scheduled task has to run on the copy.

## What goes out?

T = tried on a sandbox without a network (the job tried to reach the service, or did not), C = read in the code.

| Work | New key | Same key | What stops it with a new key |
|---|---|---|---|
| Queued e-mail, through a mailbox | no (T) | yes (T) | password or token unreadable; the message fails |
| Queued e-mail, server's own mail | **yes** (T) | yes (T) | nothing; the server settings are in `config.php`, without them PHP `mail()` |
| SMS | no (T) | yes (T) | password unreadable; the message fails |
| WhatsApp | no (T) | yes (T) | token unreadable; the message fails |
| Push | **yes** (T) | yes (T) | nothing; the key pair and the devices are in the database unsealed |
| Recurring payment (Stripe) | no charge (T) | yes (T) | card reference unreadable; see below |
| Recurring payment (iyzico) | no charge (C) | yes (C) | the same |
| Marketplace: account contacted | no (T) | yes (T) | API keys unreadable; written on the account |
| Marketplace: stock and price sent | no (C) | yes (C) | the same |
| E-documents | no (T) | only at a press (C) | credentials unreadable; no job sends invoices by itself |
| IYS | no (T) | yes (T) | password unreadable; the run is skipped |
| Webhooks | **yes** (T) | yes (T) | nothing; address and signing secret are unsealed |
| Webhooks to a chat service | no (C) | yes (C) | the target is sealed |
| "Move after reading" mailbox | not opened (T) | opened (T), moved (C) | password unreadable |
| Search engines may list it | **yes** (T) | yes (T) | nothing; robots.txt and the canonical address follow the Hostname and allow it |
| IndexNow ping | **yes** (C) | yes (C) | nothing; at most every three days, from an open panel page |
| File store, people's calendars | no (T) | held by `pg_outside_waits()` (T) | secrets unreadable |

## What does a new key do to subscriptions?

- The renewal reads the unreadable card as "The subscription has no stored card.", a failed payment (T): the row goes past due, the 1/3/7 ladder runs and ends it, and a campaign profile for a failed payment writes to the customer. A site really moved with a new key does the same. Not fixed here: `includes/fn/subscription_renewal.php` was held by another PR; issue #18306.

## Is there one switch for all of it?

- No. Maintenance mode holds only marketing sends.

Related: platform/test-copy-of-live-site-hunt.md
