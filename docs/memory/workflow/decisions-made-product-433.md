---
name: decisions-made-product-433
description: Decisions made, product part 433 (2026-12-28): the year in a site's copyright line (a field in the version after 2026.11.0); what a person's Dismiss of a Site keeper's change holds
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-432.md`.

## How does a site's copyright line get the current year? (architect, 2026-12-28, #22734)
- The design templates, the site kit and the sketch builder write the year as digits on the day a page is made, and no field prints the year of the day a page is read.
- In the version after 2026.11.0: a field that prints the current year in the site's own time zone when the page is drawn. The three writers use it in the copyright line alone, their mail footers too (a mail has the year of the day it is sent). "Last reviewed in" keeps its digits.
- Not in 2026.11.0: a new field of the designer and 152 template files three days before the release; nothing breaks on 1 January.

## Does the update renew the year on pages already saved?
- No, also not where a footer still stands letter for letter as a template wrote it: a running site changes in nothing by itself. The update notes name the field and say where a footer is edited once.

## Do a kept page and an exported page follow the year?
- The page cache does: its kept copies are made old once at the turn of the year in the site's time zone, by the general job, with no mark per page.
- An export to HTML is a copy of its day and stays as drawn.

## What does a person's Dismiss of a Site keeper's change hold? (architect, 2026-12-28, #22743)
- As much as an Undo: one lesson line on the duty's page, and the keeper never writes that field of that record by itself again until a person applies one of its proposals for it, the rule a replaced field has (`workspace/site-keeper-alone.md`).
- The value turned down is not proposed again for that field; another value waits on a card. It is read from the change's own row, never copied into the notebook. For a new article or page the "no" holds its subject, by the twin check.
- It does not count towards the pause of a kind: that stays for work done alone and taken back.
- No "no": a card nobody answered, one closed by the end of its run, one that went stale. "Dismiss all" is a person's no for each card. An administrator takes the lesson out, which frees the field.
- In 2026.11.0, before the keeper is offered. Before, a dismissed change was proposed again at the next wake and made by itself once the trial week had ended.

Related: docs/memory/designer/design-templates-file-format.md, docs/memory/platform/record-live-time.md, docs/memory/workspace/site-keeper-upkeep.md
