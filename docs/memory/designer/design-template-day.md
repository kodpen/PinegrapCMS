---
name: design-template-day
description: The shipped templates and their tests count sample dates from one moment per request (pg_design_template_now(), pg_design_template_today()), so a run across midnight agrees with itself
module: designer
---

## Where does a template take today from?
- `pg_design_template_today()` (`Y-m-d`) for a day, `pg_design_template_now()` (timestamp) for a time: the moment first asked for in the request, kept until it ends. Both are in `includes/fn/designer.php`.
- Never `time()`, `date('Y-m-d')`, `strtotime('tomorrow')` or `new DateTime('today')` in `includes/design_templates/`: a template is read in parts and kept, so two reads can fall on two sides of midnight.
- "Tomorrow" is `strtotime(pg_design_template_today() . ' +1 day')`.
- A test in `tests/design_*_test.php` counts from the same two functions. `tests/design_template_day_test.php` refuses a clock read in a template and in these tests.

## What was the symptom?
- `test_coworking_calendar_gives_an_event_its_own_day` failed when the suite ran across 00:00 UTC (#18341): the template had been read before midnight, the test counted from the new day. It stopped two merge trains.

## How is a run across midnight tried?
- `faketime -f "@2026-12-23 12:00:00 x20000" php tools/test.php design_`: the clock passes many midnights in one run. The old code failed there.
- With a frozen clock (`faketime -f "2026-12-23 13:20:00"`), the serialized output of `pg_design_templates()` shows whether a change moved any sample date.

Related: docs/memory/designer/design-template-events-key.md, docs/memory/platform/turn-of-the-year-hunt.md
