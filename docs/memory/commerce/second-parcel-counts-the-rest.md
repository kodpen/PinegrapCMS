---
name: second-parcel-counts-the-rest
description: 36 of 60 left with the first tracking number, the 24 came in, a second number or label counts them; which numbers do, how a typed quantity is told from the software's
module: units_left, shipment_tracking
---

## What does a second parcel count?
- Architect (2026-12-26): one more number than before, or a second label that leaves, counts what the shop holds and has not sent. A number put in the place of another counts nothing, nor does anything while nothing came in.
- An address packed on Pack in several parcels: what the parcel's own pack counted (`pick-pack-parcels.md`). The rest here is for goods no pack counted.
- Only on a line whose quantity the software wrote: `pg_units_left_marks()` reads who wrote it last from the audit trail (a line with `note` is the software's). A typed one, or one whose trail is gone, is left alone.
- A label bought before that figure was written is on the box counted then (also for the file and the API).
- Said after Save and, while the figure stands, beside the line with the earlier figure to type back (a spare part's number).

Tests: `tests/units_left_test.php`.

Related: docs/memory/commerce/parcel-carries-what-is-here.md, docs/memory/commerce/units-to-send.md
