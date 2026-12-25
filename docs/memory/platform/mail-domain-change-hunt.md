---
name: mail-domain-change-hunt
description: Bug hunt of a firm that moves to a new e-mail domain and sending service in one week: other sender domains, last test, queued mail; fixed, clean, left
module: mail_domain_health, mail_sender_addresses, mail_test_sent_with, mail_queue
---

## Which story was it?
- The Support E-mail Address goes from the old domain to the new one, the site sends through another service, and for two weeks both domains work. What still stands on the old one, and does a screen say so? PR #19123.

## What does Sending domain say of an address at another domain?
- The card checks one domain: `DKIM_DOMAIN`, else the domain of the Support E-mail Address (`mail-domain-health.md`). Mail is signed for it whatever address it is from, so with the old DKIM domain left the row read "Good" while mail left from the new one.
- "Also sends from <domain>": a row for each other domain of the Support and Commerce addresses, forms' submitter mail, switched-on campaign profiles and campaigns still to go (`pg_mail_sender_addresses()`), with the places that use it. A domain above or under the checked one counts as the same; a kind that leaves through a connected account is left out. At most 5 are looked up, the rest counted.
- Judged by its own SPF and DMARC; a policy of none is no alarm. Forms and campaigns through two servers get one SPF record that names both. For the Support address a DKIM signature of another domain is amber.
- One that is not good is named in the fold's line and turns its pill and the tab's amber. The Channels card of Messages still reads the checked domain only.

## Why does Send a test say "Test again"?
- `mail_test_last` keeps the address, the way and the sign-in (user, password, key or account, only as a salted hash) it was sent with; when one differs from today's settings the row says "before the settings changed" instead of "accepted" (`pg_mail_test_fold_today()`). A result stored without them reads as before.

## What happens to mail already in the queue?
- A row carries its From. The new service refuses the old domain for good, and only the bell said so. A save of the Support or Commerce address (General, Commerce, the settings written by a tool) moves From and Reply-To of queued, sending and failed rows (`pg_mail_queue_senders_follow()`); the save says how many. The text is not touched.
- Left alone: a mailbox's mail (own server, account or outcome handler), campaigns, an address the other box still uses, any other address.

## What was read and is clean?
- A bounce or complaint of the old service after the switch; a queued mail refused is told by the bell; a save names where the old address still stands (`company-renamed-hunt.md`).

## What is left?
- Reply to all in an old conversation copies the box's old address: issue #19214.
- The shared mailbox on a new server, its Sent folder and old threads: the hunt of PR #19126.
- A mailbox removed and added again starts new conversations; edit the box instead (`workspace/mail-box-remove.md`).

Related: docs/memory/platform/mail-domain-health.md, docs/memory/platform/company-renamed-hunt.md
