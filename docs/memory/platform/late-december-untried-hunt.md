---
name: late-december-untried-hunt
description: "Bug hunt (2026-12-28) of what the late-December site walk left untried: messages and page cache, JSON refusals, saved signed forms, .ics files, short translations, scheduled jobs"
---

## What was walked?
- What #23060 named as not tried, on a sandbox in a browser: the Messages element with the page cache and a designer save, the firewall's answers to a script, a signed form saved for later, `.ics` files, short text translations, and all 30 scheduled jobs from the command line (PR #23143).

## What was fixed?
- Firewall and busy-database JSON carried a code where screens print a sentence, and a plain `fetch()` got the HTML page (`waf-block-page-wording.md`).
- A signature given in a later sitting made the first one read "changed" (`signature-document-readings.md`).
- A plain text e-mail of a form gave a signature's path without the site's address (`signature-receipt-and-output.md`).
- A yearly plan item just after midnight repeated on the day before in a subscribed calendar: its rule counted from a UTC start. An item with a rule is now written in the site's clock time (`ws_ics_event()`).
- A translation handed back for a text changed meanwhile counted as written and showed nowhere (`translations-glossary-csv-hunt.md`).

## What was clean?
- Messages element: shown once, not kept by the page cache, unchanged by a designer save.
- Saved form: attached files, a replaced file, two languages, a field added or removed between the sittings, both mails at the finish.
- Calendars: 1,500 written events read back by a strict parser; 1,500 calendars read the same as a reference reader, but one (below).
- Jobs: each run on an empty site, a filled one and with work due, the Workspace and ERP on. No undefined function, no warning, every exit 0.
- A job that prints nothing says what it did in the Site Log. That is by design (`scheduled-jobs-command-line-render.md`).

## What looks like a fault of a job and is not?
- "accessibility check could not render 5 pages": event and thread views on a site with no event or thread to show in them. They stay in "could not be read" on Search and audits until there is one.
- An overdue invoice whose order is paid is in the staff's digest and no mail goes to the customer: only its receipt is missing.
- "0 handed out" from `workspace_recurring_job`: the Workspace is off, or the day has not begun in the site's time zone.

## What was left?
- An `.ics` start at 02:30 Europe/Berlin on the autumn night the hour repeats is read as the second 02:30, the reference takes the first.
- Not tried, no account at hand: webhook deliveries, push to a device, İYS, a translation provider, mail boxes, marketplaces, carriers, a renewal with real payment keys.

Related: docs/memory/designer/page-messages-shown-once.md, docs/memory/core/load-by-entry-point-hunt.md, docs/memory/core/lighter-load-hunt.md
