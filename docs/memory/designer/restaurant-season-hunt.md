---
name: restaurant-season-hunt
description: Bug hunt of a restaurant's site over one season (menu, sold out, QR menu in two languages, tables, an event, closing), 2026-12-23, #19085: fixed, read clean, left
---

## What was the area?
- One story from start to end on the shipped Restaurant template, published on a sandbox: what the guest sees and what the staff believe they see, and where the two part.

## What was fixed?
- On a page in another language a condition on a choice ("hide the price when the badge is Sold out today") never held: the compared text was translated, the stored answer was not. `pg_sw_cond_eval_words()` compares both readings ([[designer-content-translation]]).
- "Reserve a place" of an event sent its name alone: the day was empty and the required Hour offered the two sittings, so a class at 10:00 arrived as a lunch. The link sends `day` and the fixed text "When the event starts", an answer of its own after the sittings' times; choosing it asks for the event's name.
- The page of an event that is over still offered a place. It carries the lists' filter (`$coming_events`) and answers 404 with "It may have passed".
- The band over the footer sent twelve guests or more to the private rooms while the form takes eight; the bread with cultured butter was marked Vegan; each course listed its sample dishes in reverse.
- Publish made "Table for two" and "Table for four" for the chef's table's page, at lunch and dinner from Tuesday to Sunday, closed days among them (#19270). `$chefs_table_booking` in `parts.php` makes one service, one sitting from 19:00 on each day of `$days` with dinner.

## Why did the sample dishes come in reverse?
- `pg_cf_seed_sample_records()` dates the first sample record the newest; a list ordered by the sending date, oldest first, therefore needs the records given last to first (`array_reverse()` in `menu.php`).

## What read clean?
- Tried: a price changed on Edit Submitted Form (the photo stays); a whole reservation from an event at 390 px to the request's page; a designer save's server half keeps a form's "Form Enabled" switch.
- Tried on the engine: a Workspace holiday from 10 November to 31 March marked "Every year" closes the bookings and the working days in every later winter and opens them on 1 April.
- Read only: gift cards, event tickets, the waiter's role, the page cache after a save (their own hunts).

## What is so on purpose?
- A dish that was deleted cannot be restored: submitted forms have no Recycle Bin, and the question before Delete says so.
- Descriptions and prices of dishes stay in the site's language until the list widget includes its records in the translation.

## What was left?
- Other templates' event pages keep a place on offer after the day; only the Restaurant's was changed.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/designer/design-template-restaurant.md
