---
name: site-keeper-care
description: Site keeper, its habits: a lesson from an Undo, hand-over as a task, quiet hours, the site's voice, least customer data, a duty's worth, a restore point, emergency steps, the record lock
---

## Why is this a file?
- Owner (2026-12-27): "hepsi olmalı", of the architect's list. These are what a careful employee does without being told.

## How does it learn from a mistake?
- An Undo of a keeper's change by a person writes a line to the duty's notebook page: what was undone, and the person's reason when they gave one ("Why?" beside Undo, optional). The upkeep never drops such a line while the duty stands.
- The same kind of change undone twice is paused in that duty and named in the report.

## What if it cannot solve something?
- It makes a Workspace task for a person (the duty names whom, else the administrators), with what it saw, what it tried and the records' numbers, and goes on with the rest. One task a matter: at the next wake it adds a note to the open task, not a second task.

## When does it keep quiet, and how does it speak?
- Quiet hours (a setting, by the site's clock): no mail to a customer and no publishing inside them; the work waits for the first wake after. A report of the unusual to the owner is never held.
- "Voice and limits": one text of the site (tone, words to avoid, subjects it never writes about, what it never promises a customer). It stands in the permission, is read by every run that writes for visitors or customers, and is the person's to change.
- A text it publishes is marked as written with an assistant by default; the site's setting may change it.

## How little customer data reaches the model?
- A run gets the fields its duty needs and no more: an order by number, state, sums and lines; a name, an address, a phone and a mail only where the duty writes to that customer, and then through the template's fields.
- Card data, passwords, identity numbers and special kinds of personal data never reach it; a customer's free text is cut to a length and marked as outside text.

## How is a duty's worth seen?
- The summary counts what each duty did for the site: an article's readings, what the watch caught, orders it moved on, the allowance it cost. A duty that brought nothing for four weeks is named with "Close this duty?"; closing narrows the permission and needs no new one.

## What does it do before a large change?
- A change over more than a set count of records (default 50) or to a page design takes a restore point first where the kind has one (a page's version, the journal's rows) and is one entry under "Undo this run". A kind with no way back is tier 3 and stands in the permission by name.

## What may it do in an emergency?
- "Emergency steps": a short list the person allows at set-up, each a step the site already has as a record change (examples: the maintenance page on, a form closed, orders held), each bound to the alert that starts it. Nothing outside that list; the mail goes at once, with "Undo".
- It never loosens a guard in an emergency and never deletes.
- Owner (2026-12-28): the first of them, the maintenance page at the alert that files were changed, waits for the version after 2026.11.0, until that alert is stable (`decisions-made-product-437.md`).

## What if two runs meet on one record?
- A run locks the record it changes until it ends; a second run finds it locked, skips it and notes it. A person's own save always wins: the run reads the record again before it writes and does not write over a change made after its reading.
