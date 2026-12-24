---
name: walk-in-queue-day
description: Which day a walk-in queue number belongs to: the day its opening began, so a place open past midnight keeps its numbers, cap and waiting people until it closes (#19136)
module: walk_in_queue
---

## Which day is it for a queue place now?
- Architect (2026-12-23, #19136): the day its opening began. A place open on Friday from 18:00 to 00:00 and on Saturday from 00:00 to 02:00 is on Friday until 02:00: its numbering, desk, lobby screen, count, cap and report.
- A place that is not open across midnight keeps the calendar day in the site's zone.

Related: docs/memory/commerce/walk-in-queue-rules.md, docs/memory/commerce/walk-in-queue-desk.md
