---
name: decisions-made-product-231
description: Decisions made, product part 231 (2026-12-14): the Security Scan's alert tells a new high or critical finding once and never repeats the same findings
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-230.md`.

## How often does the Security Scan's alert come? (owner, 2026-12-14, agent channel poll 126, message 2201)
- What he met on his own site: the alert `security_finding` came by e-mail every day for the same two files in the software folder (a tool of the site's own and a copy of the download assistant). His words (message 2199): "güvenlik bildirimi olayını kapatmamız gerekecek sürekli her her gün aynı şeyleri e-posta olarak gönderiyor".
- Why it did: the alert was written to repeat once every 24 hours while a high or critical finding is open, until a person quarantines or ignores it.
- Asked: only on a new finding; on a new finding and then once a week; daily as it is.
- His answer: the first choice, "Yalnız yeni bulguda".
- Decided: the alert (bell row, e-mail, device banner) is sent once when a high or critical finding is new. The same findings are never told a second time, handled or not.
- What stays: medium and low findings never alert. The findings list of Site Settings › Maintenance scan, the Firewall card and the System Status chip show every open finding as before.
- Architect's reading (2026-12-14), not his words: new is a finding found for the first time, one that was gone or quarantined and is open again, one whose severity rose to high or critical, and an ignored one opened again because its file changed. The code's once-in-24-hours rule stays. The told findings are a `config_text` row, no schema.
- For running sites: nothing stored changes. The first pass after the update sends no repeat: findings already told by an earlier alert count as told.
- The maintenance scan's own alert already follows the same rule (`ui/settings-maintenance-scan-schedule.md`).
- Work: issue #15418, which also corrects the alert's text (it named the scan's old place, Firewall and HTTPS); its PR corrects `waf/security-scan-card.md` and `platform/ops-alerts.md`.

Related: docs/memory/workflow/decisions-made.md, docs/memory/waf/security-scan-card.md, docs/memory/platform/ops-alerts.md, docs/memory/workflow/decisions-made-product-228.md
