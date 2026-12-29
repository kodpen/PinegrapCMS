---
name: visitor-records-named-everywhere
description: Every place that writes a record's title from the visit counts asks pg_content_named_lists(): the places, how deep each list is read before it is cut, the reads it costs
---

## Which rule decides whose title is written?
- Every place that writes a record's title asks `pg_content_named_lists()` (`includes/dashboard/v2/cards/moves.php`; the rule itself: "Which records are named?" in `ui/dashboard-v2-moves-card.md`). No list holds a copy of it.
- A list is judged before it is cut, so it stays full; totals and counts are those of every record.

Related: docs/memory/ui/dashboard-v2-moves-card.md, docs/memory/visitors/visitors-content.md, docs/memory/visitors/visitor-record-rows.md
