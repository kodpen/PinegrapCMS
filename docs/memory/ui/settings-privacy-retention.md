---
name: settings-privacy-retention
description: Visitors and privacy › How long we keep data: every keep period as a value row with Change to where it is set (pg_privacy_retention_overview()), when a row is drawn, who gets the link
module: privacy_retention_overview
---

## What does it show?
- `pg_privacy_retention_overview($facts)` in `includes/fn/privacy_retention_overview.php` (loaded by this pane alone; pure but for `lang()`, `tests/privacy_retention_overview_test.php`): one value row per period set elsewhere, its value today and "Change" opening its card. One inner card [Value rows]; under it the meta line: erasures and rule runs stay at least the record years (`core/privacy-log-retention.md`).
- Rows: Audit trail lines (`security/pgset-audit`, only once its column exists), Consent history (fixed, no Change), Firewall log (`firewall/pgset-waf-logs`, with its row limit), API log (`api/pgset-api-storage`), Visitor journeys, Cancelled bookings (fixed, only with bookings, `commerce/booking-retention.md`), WhatsApp messages received (fixed, only with its table, `platform/whatsapp-webhook-events.md`), Names and phones in the queue.
- After them the Privacy centre's rules Site chats, Customer conversations (its line names the ticked kinds, `core/privacy-rule-customer-conversations.md`), Passive contacts, Form submissions, Incomplete carts, Orders, Closed requests, Volunteers who left, Amazon orders, TikTok Shop orders (Change opens `privacy_centre.php?view=rules#privacy-rules`).
- Visitor journeys: only while journeys are recorded; its Change is a button that opens Interest score › Advanced at "Keep the journey for" (`data-pg-set-goto="lead_score_keep"`).
- Names and phones in the queue: only with a queue place. One place: its days, and Change opens the row "Keeping personal data" (`edit_queue_place.php?id=N#pg-fold-keep`; `queue_place.js` opens the fold the address names). Several places: Change opens the list.
- Volunteers, Amazon, TikTok Shop: only where the part is in use, or its rule is on (`pg_privacy_rule_shown()`).
- A rule's line: "Off: kept until deleted", "On, waiting for a dry run and your yes: kept until deleted", or "Kept N days/years". A fixed row says why in its line.
- The Recycle Bin's days are a field above the rows (`ui/settings-recycle-bin-days.md`); who may not change them reads a row "Recycle Bin" in words.
- Change is drawn only for a reader who may open the place; the others read the line without it (`ui/settings-crossings-rule.md`).
- A new period set outside this pane gets a row here and a key in `pg_privacy_inventory_retentions()` (`core/privacy-inventory.md`).

## Why is each period still set elsewhere?
- Each period stays beside what bounds the same data (the firewall log by its size limit, the audit trail on Security, the rules in the Privacy centre); this row only shows them, so one look shows every period and where it is set: one place per setting (`workflow/decisions-made-product-14.md`). Built in #10998.

Related: docs/memory/ui/settings-privacy.md, docs/memory/core/privacy-log-retention.md, docs/memory/core/privacy-retention-rules.md
