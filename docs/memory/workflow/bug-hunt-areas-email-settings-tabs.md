---
name: bug-hunt-areas-email-settings-tabs
description: Bug hunt of the pills of Site Settings › E-mail's tabs (2026-12-08): Sign-in needed on E-mail sending, no Off on Mailboxes with a box on; what read clean, what is left
module: email_settings_tabs
---

## Which area was it?
- `includes/fn/email_settings_tabs.php`: the E-mail sending and Mailboxes tab pills, the tab control and panels; the pill's inputs in `includes/settings/email.php` and the SPF, DKIM and DMARC lookups of `includes/fn/mail_domain_health.php`. Tests: `tests/settings_email_tabs_test.php`.

## What was fixed?
- A connected Google or Microsoft account that must be connected again still counts in `pg_mail_settings_ready()`, so the E-mail sending tab said Ready (or Check the domain) while How e-mail leaves said Sign-in needed and no mail left. The tab now says Sign-in needed first, from the `ask` of `pg_mail_way_read()` of system e-mail or campaigns.
- The Mailboxes tab said Off when a box was on without a server (state `none`, "Not read from a server") and none was read. It now says Off only when every box is off, else shows no pill, as the Mailboxes row (`ws_mail_settings_boxes_face()`).

## What read clean?
- The pill's order (password, not set up, domain, ready), a lookup that could not run (`unknown`) never turning the pill amber, the texts (all through `lang()`, `check_lang.php` clean), the tab control's roles and ids, the hidden `email_<tab>_tab` field and `pg_email_save_parts()`.
- In the lookups: a TXT record split in strings is joined (`pg_mail_dns_text()`), two SPF records are an error, a resolver that answers nothing reads "could not check". There is no cache: every view looks up again, so no result goes stale.

## What is left?
- SPF include chains are not followed: an SMTP host covered only through a provider's nested include (or its ip4 ranges) reads "does not name the server" and the pill says Check the domain. Following them needs recursive lookups and CIDR matching, a full SPF evaluator, bigger than a hunt fix.
- The rates window question stays with #13372 (`bug-hunt-areas-mail-domain-health.md`).

Related: docs/memory/ui/settings-email-tabs.md, docs/memory/workflow/bug-hunt-areas-mail-domain-health.md, docs/memory/workflow/bug-hunt.md
