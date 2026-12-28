---
name: day-after-update-hunt
description: Bug hunt of the day after a site of 2026.4.10 is updated to 2026.11.0 (2026-12-28): how the old site was filled, what was fixed, what read clean, what was left
---

## How was the old site filled?
- Tag v2026.4.10 in its own worktree, the shipped Turkish starting site, two PHP servers (old, updated). MariaDB 10.11 and MySQL 8.0: columns equal after the update.
- By SQL and the old PHP functions: 120 contacts, 20 members, 17 staff accounts, 260 orders over two years in every state, gift cards, reviews, forms, events, campaigns and profiles, 40 ERP documents, scheduled actions, four API apps.
- Six shipped designs (217 pages) with `pg_design_template_install()`; its `starters` come from `StyleDesigner.starterTree(<kind>)` in a browser. English: `pg_tr_extract_all()`, a marked translation per text, `config.translation_prefixes`.
- Clock: the PHP jobs under libfaketime, the database with `init_connect='SET timestamp=…'` (a faked mysqld spins). "Software files changed" alerts then come from the clock.
- Seed traps: `order_items.tax_total` must be filled, an event's profile needs `action_item_id`, every 4th form incomplete leaves the lists.

## What was fixed (PR #22624)?
- A scheduled action turned into a flow rang its creator's bell and phone on every run: `workspace-flows-run-tell-choice.md`.
- A shipping method without a start time (ABC Kargo of the starting site) refused every save: `shipping-method-shared-form.md`.
- The update note said older comments stay; reviews from before are no longer shown on the product page. The note now says so.

## What read clean, old beside updated?
- Data: every shared table right after the update; only card verification codes, dead share buttons and the version change. No setting turns.
- Rights: 343 panel addresses for each staff account, 625 API reads and about 48 writes with old keys, pages for guest and members.
- What goes out by itself, 28 Dec to 5 Jan: half-sent and planned campaigns, profiles (order, shipped, form, event, left cart), recurring invoice, overdue digest, scheduled actions: each once, to the same people. Links in older mails work.
- Orders of a guest, a member, with gift card and coupon, in the classic and the designed checkout: same totals. A return of an old order with its refund.
- Reports: order, visitor, ERP. Differences are decided: refunds taken out of "not invoiced yet", money on account, withholding rounded per rate (`erp-vat-per-rate-group.md`).
- A booked event moved: its reminder moves too (the old release sent it on the old day).
- 42 edit screens opened and saved unchanged as an administrator, 123 records: only empty values change, as before.
- Designs: text of 217 pages, pictures of 44 at two widths; three designs (101 pages) published unchanged in the new editor stay as they were. English pages keep every translation.

## What was left?
- #22657: the description of a mailing list is gone from E-mail Preferences while its box still promises it (decision).
- API: `customer.email` of an order without an address is `""`, before `null`; harmless, not changed.
- Not tried: live card, carrier and webhook deliveries (https only), PayPal recurring profiles (code read only: same conditions).

Related: docs/memory/release/upgrade-test-from-tag.md, docs/memory/release/updated-site-shape.md
