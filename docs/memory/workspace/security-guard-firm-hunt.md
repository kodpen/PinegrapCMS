---
name: security-guard-firm-hunt
description: Bug hunt of a security firm (2026-12-29): forty guards on twelve sites, twelve-hour shifts, rounds at night, incidents, the client's page, a month's hours; what was fixed, read clean and left
---

## Which story is walked?
- Forty guards who watch twelve sites (a factory, a hospital, blocks of flats, a building site), on a sandbox in the browser at 1440 and 390 px: a month's rota of twelve-hour shifts, a round of ten checkpoints on a phone, an incident with photos and a signature, the hospital's manager as a guest, hours by rate into invoices, licences and uniforms, one evening's concert.

## What was fixed?
- Clashes on the Planning Board named tasks only: a guard on two sites at once read "150%" over an empty line, one ill with a shift "Away" over an empty line. A line now names the day's plan items with their hour, then the tasks, and its state stays on one line. Test: `tests/workspace_clashes_plan_items_test.php` (#23345).

## What read clean?
- Rota: a guard cannot hand their shift to another, a planner can; a clock change night counts 11 or 13 hours with the right local hours.
- Round: ten ticks at 390 px; a tick made without a line takes itself back and says so, sent again it counts once.
- Incident: form with two photos and a signature; the client's copy leaves out the guard's private phone; after a correction the signature line says "Document changed since it was signed".
- Client: a guest with a read-only link sees their own channel's messages alone.
- Month: a night over the month's end is two entries; two months give two drafts with the right sums; correcting or deleting an invoiced entry is refused in words; one receipt on the open account proposes both invoices, oldest first (the split was not saved).
- Concert: quote, signature on the guest link, accepted, turned into an invoice draft; the quote then says where its changes are made. Called off: the draft deleted, the quote says it can be invoiced again, and it is then cancelled and stays on the list.

## What is so by design?
- The later day of a night shift names no hour, its end neither (`planning-board-later-days.md`); only the week of My calendar tells the end, in the block's tooltip.
- Submissions of a classic form keep no History, only the Site Log line and the signature's note (architect, #3051).
- A round missed is told to the people on the task, else to who made it.

## What was left?
- Missing features: a limit of hours a week; a rate by day, night or public holiday (the price is changed on the draft's line); a reminder some days before a date kept in a Data table (a licence that ends).
- One invoice draft a channel: a client with several channels gets several drafts.
- "Planned" and "People this month" count tasks, not plan items; a day's load is capped at the working day.
- The Work Calendar on paper names three items a day, then "+N more"; Edit Submitted Form on paper prints the photos' names (the form item view page prints the pictures).

## What was not walked?
- Uniforms handed out and given back; a guard who leaves (read in `employee-leaves-hunt.md`); what the guest link says of a cancelled quote; the receipt's split saved.

Related: docs/memory/workspace/workspace-plan-day-state.md, docs/memory/workspace/planning-board-calendar-hunt.md
