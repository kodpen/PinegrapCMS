---
name: decisions-made-product-256
description: Decisions made, product part 256 (2026-12-19): the Maintenance scan no longer counts a newly made application key as a problem; one information line names the count and opens Application Access
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.

## Is a newly made application key a problem of the Maintenance scan? (owner, 2026-12-19, agent channel poll 315, channel message 4314)
- Before: the Security Scan rule `api_key_new` made a medium finding for every active `server` application made inside 30 days, so each key the team itself made was a problem line whose fix was Ignore, which only says "seen" (`waf/security-scan-accounts-settings.md`).
- Why it came up: after a "Fix the selected" run the owner read those closed lines as closed keys (agent channel messages 3890 and 3891); the scan cannot switch an application off.
- Offered: no problem but an information line; a problem as before; not shown at all. Owner: "Sorun sayılmasın, bilgi satırı olsun".
- So: `api_key_new` is counted nowhere as a problem, not in the scan's head, its Problems row, its alert or the Firewall card's open findings, and has no tick box and no Ignore. One quiet line, "N application keys were made in the last 30 days", opens Application Access; with no such key there is no line. No schema.
- It follows the rule of 2026-12-13 that only what a check found wrong is a problem (`decisions-made-product-229.md`).
- The architect's, not his (channel message 4329, the answer under the poll): findings of this kind left open before the update are not listed as problems either; the finding for a new Administrator or Designer account stays as it is.

Related: docs/memory/ui/settings-maintenance-scan-problem-rule.md, docs/memory/waf/security-scan-accounts-settings.md
