---
name: decisions-made-product-489
description: Decisions made, product part 489 (2026-12-31, owner poll 13641): in the Page Design Studio Save and Ctrl+S put only the open page on the site; other live pages' changes wait for Publish
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-488.md`.

## What do Save and Ctrl+S put on the site in the Page Design Studio? (owner, 2026-12-31, poll 13641)
- Before: Save on a draft's tab, and Ctrl+S on any tab, wrote the whole design, so the pending changes of the other live pages went on the site without the Publish sheet and its check (`designer/page-drafts.md`, `designer/designer-save-shortcut.md`). It was built so on purpose and told only after the save.
- How it came up: the user documentation's writer saw other pages go live after a Save on a draft. Tried on a copy, 3 tries of 3; a page left unticked in the Publish sheet on purpose went on the site with the next Ctrl+S, against the hold that `decisions-made-product-219.md` kept.
- The ways offered: only the open page is written (recommended); nothing goes on the site but through the Publish sheet, Ctrl+S on a live page opening it; as before, with a hint that says so before the press.
- Owner: "Yalnız açık sayfayı yazsın".
- Decided: Save and Ctrl+S write the page of the tab in front alone: a draft stays a draft, a live page is written. The other live pages' changes are held as the Publish sheet holds an unticked page and wait for Publish; the message after the save says how many wait.
- Unchanged: other drafts are saved off the site, a shared component and the design's styles are written as before, the Publish sheet and its check stay.
- Running sites: a person who pressed Ctrl+S to put several pages on the site at once now puts the open one there and finds the others waiting in the Publish sheet.

## What follows from it? (architect, 2026-12-31)
- A single page's "Publish" and "Take off the site" (the tab's menu, the command palette, the sheet's More menu) hold the other changed live pages the same way. A page left unticked on purpose went on the site with another page's Publish: the same fault by another door.
- A running experiment's variant counts as on the site, because its share of visitors sees a save at once: it waits when its tab is not in front, and Ctrl+S on its own tab writes it.
- In the Publish sheet a changed variant of a running experiment comes ticked, and unticking it holds it. Writing it keeps its draft state and its place in the experiment; its row says that this changes what the variant's visitors see and does not publish the page. A variant of an experiment that is not running stays held, and the server still refuses to publish a variant.
- A page never saved in the design cannot be held, there is no stored row to keep. A new page starts as a draft, and a page picked from another design was moved by the person; the message after the save says what went on the site.
- Where a save writes a form part, the fields of every page that shows the form are placed then, a held page's too. Before, the site drew the new part while a held page's form kept its old fields: a required field taken off refused every answer.
