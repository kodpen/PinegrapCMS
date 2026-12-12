---
name: decisions-made-product-218
description: Decisions made, product part 218 (2026-12-12): an affiliate earns no commission on their own order; in maintenance mode the jobs that send customers to the site wait
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-217.md`.

## Does an affiliate earn a commission on their own order? (owner, 2026-12-12, agent channel poll 115, message 1877)
- How it came up: a bug hunt of affiliates and commissions (issue #15072). An approved affiliate who ordered through their own link, or typed their own code as the offer code, got a pending commission on that order and a recurring commission profile for its recurring lines.
- What was there: `pg_order_affiliate_rate()` checked only that an approved contact held the code. The referral programme refuses the same case (`commerce/referral-checks.md`).
- Why it needed him: some programmes pay it on purpose, as a reseller's discount.
- Owner (2026-12-12): "Kazanmasın". Not chosen: "Kazansın, bugünkü gibi", "Ayar olsun" (a setting, default off).
- Architect's settlement, his to change: "own" is the referral check's: the same account, the same contact or the same folded e-mail, one shared pure function. No commission row and no recurring profile, on both completion paths and on a store-run subscription's renewals. `orders.affiliate_code` is still written. Earlier commissions stay; no setting, no column.

## What do the scheduled jobs do while the site is in maintenance mode? (owner, 2026-12-12, agent channel poll 116, message 1878)
- How it came up: a bug hunt of the scheduled job scripts (issue #15174). With maintenance mode on, every job ran: campaigns, abandoned-cart mails, membership and ERP reminders and push went out, and their links led to a site answering 503.
- Owner (2026-12-12): "İnsanı siteye gönderenler beklesin". Not chosen: "Hepsi çalışsın, bugünkü gibi", "Hepsi beklesin".
- Architect's settlement, his to change:
  - Waiting: what goes to a customer or visitor and calls them to the site: e-mail campaigns, marketing SMS, abandoned-cart mails, membership expiry warnings, ERP overdue reminders, push to customers.
  - Running: housekeeping, backups, marketplace and stock syncs, order import, İYS, payment and subscription jobs, notices to staff, and answers to a person's own act (password reset, order confirmation).
  - A waiting job is not marked done: it sends at the first run after maintenance ends. A marketing SMS keeps its six-hour expiry.
  - One pure function says which job waits; no script reads `MAINTENANCE_MODE` on its own. The settings row of maintenance mode says it in one sentence.
