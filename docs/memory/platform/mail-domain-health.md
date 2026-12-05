---
name: mail-domain-health
description: The "Sending domain" card of E-mail sending (SPF, DKIM, DMARC from DNS, the record to copy, 30-day bounce and complaint rates) and the mail_reputation operations alert
module: mail_domain_health
---

## Where is it?
- Site Settings › E-mail sending (`includes/settings/mail_sending.php`), row and card `pgset-mail-domain`, the card itself still `#mail_domain_card`; the alert links `settings_mail_sending.php#pgset-mail-domain` (#10404). Logic in `includes/fn/mail_domain_health.php`, loaded by the category and by `pg_ops_alerts_check_mail_reputation()` (not by `functions.php`). 2026.11.0, #5445.

## Where is the site's DKIM key? (EM3)
- In the card's DKIM row, the one place of DKIM: the selector and domain and "Save and generate a DKIM key" (`$dkim['fields']` of `pg_mail_domain_health_card()`).
- The row offers the site's record under the names mail is signed with now (`$dkim['record']`) whenever the check is not Good, a failed lookup included; never while a service signs.

## Which domain and records are checked?
- Domain: `DKIM_DOMAIN` unless empty or the default config's `example.com`, else the domain of `EMAIL_ADDRESS` (`pg_mail_sending_domain()`). Selector `DKIM_SELECTOR`, else `pinegrap` (as `email()` signs).
- SPF: the domain's TXT `v=spf1`. A transport (`pg_mail_transport()`) must be named by its include (`pg_mail_spf_includes()`: Postmark `spf.mtasv.net`, Mailgun `mailgun.org`, Brevo `spf.brevo.com`/`spf.sendinblue.com`, Resend and SES `amazonses.com`; a subdomain of it counts). A connected account or `mail()`: any SPF record is green. Two records or `+all` are flagged; the offered text inserts the mechanism before `all`/`redirect=`.
- SMTP by the system host: a term naming the host, `include:`/`mx:`/`exists:`/`redirect=` naming a domain above it, a bare `mx` for a host at or under the sending domain, a bare `a` for the domain itself.
- DKIM: `<selector>._domainkey.<domain>`, its `p=` against the one in the stored zone line (`files.description` of `dkim.key`). Quoted strings on several lines are joined. With a transport the service signs: "could not check" with a pointer to its portal. No key generated: yellow.
- DMARC: `_dmarc.<domain>`, else the first one of a domain above it (RFC 7489 6.6.3, `pg_mail_dmarc_find()`), its `sp=` then the policy; the card names where it was read. Missing or no valid `p=` red (offers `p=none` with `rua=` the site address), `none` yellow, `quarantine`/`reject` green; two records red.

## When is a line "could not check"?
- `dns_get_record()` missing or returning false, and a resolver that knows neither NS nor SOA of the domain or a domain above it (`pg_mail_dns_answers()`): some hosts answer every query with an empty list, which would read as missing. Never red for a lookup failure.
- Lookups run on every view (no cache); a dead resolver slows the screen by its timeout.

## How are the rates counted?
- `pg_mail_reputation_counts()`: sends = delivered campaign recipients (`complete = 1, failed = 0`) of campaigns whose `start_time` is in 30 days + `mail_outbox` rows `sent` in 30 days (sent rows are kept 7 days); bounces = `mail_bounces` rows hard/soft with `last_at` in the window (one per address), complaints likewise. Direct `email()` sends are not counted.
- Open fault #13372: queue sends cover a week, bounces 30 days, so a queue-heavy site reads up to four times its rate; the fix waits on a decision.
- `pg_mail_reputation_rates()`: over when bounces > 5 % or complaints > 0.3 % (constants in the module); below 100 sends nothing is judged.

## When does the alert fire?
- `mail_reputation` (warning, url the card) in `pg_ops_alert_codes()`, checked by `pg_ops_alerts_check_mail_reputation()` in `pg_ops_alert_sources()` after `mail`; once a day by the common rule (`ops-alerts.md`); nothing before the `mail_bounces` table exists. No threshold setting (it would need a column).

## How was it verified?
- `tests/mail_domain_health_test.php`: records, offered texts, lookup failure, limits, alert; no live DNS.

Related: mail-transports (core), mail-bounces (core), ops-alerts.md
