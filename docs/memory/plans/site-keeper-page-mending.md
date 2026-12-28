---
name: site-keeper-page-mending
description: Site keeper, the duty that mends pages: rage clicks, dead clicks and abandoned forms read from the site's own counts, the fix made in the Studio, measured the week after; what must be counted first
---

## What is asked?
- Owner (2026-12-27): "sayfalardaki öfke tıklamalarını filan tespit edip onları da stüdyo ile düzeltebilir mi". Yes, as a duty: "Mend the pages".

## What does the site count today?
- "Clicks and scrolling" of the Visitors overview: clicks and scroll depth a page a day, by device, once a person turned its switch on (`visitors/page-clicks.md`, `visitors/page-clicks-switch.md`), shown in the Studio as a layer (`visitors/page-clicks-designer-layer.md`) and read over the API as the report `page-clicks`. Page speed is in `vitals`.
- Memory names no rage click, dead click or abandoned form as a signal (searched 2026-12-27, not tried): the step below adds them before the duty can rest on them.

## What has to be counted first?
- Three counts beside the clicks, a page and an element a day, nothing of a person: a rage click (several clicks on one element within a second), a dead click (a click on something that is no link, button or field and changes nothing), a form left after a field was filled (the field's name, never its value).
- They follow the switch and the rules of `visitors/page-clicks-scope.md`: off until a person turns it on, counts only, kept as long as the clicks. The keeper cannot turn the switch on; it stands in the permission as a source.

## How does the duty work?
- At its wake it reads the counts of the week: pages over a floor of page views (100 a week for each device class, a setting; the counts keep nothing of a visitor, so distinct visits cannot be known) whose element stands out against the page's own earlier weeks, not a single day's peak.
- Architect (2026-12-28): in a week in which nothing stands out it also takes an element whose share of the page's views is high in every week read (10 %, a setting), named "always so" in the report: a fault that was there from the first day never stands out. A form left is counted of the page's views too.
- The floor keeps thin weeks out, it is no proof against forged counts (they come from visitors' browsers): what holds those is the cause seen on the page.
- It opens the page as a visitor meets it, at the device's width where the signal came from, and names a cause it can see: a picture or a heading that looks like a link, a button under another layer, a target too small for a finger, a field that refuses without a message, a link to a missing address. No cause it can see: "Not verified", a line in the report, no change; the element goes to the notebook with its share and is not opened again while the share stays.
- It mends in the Studio through the design's own change kinds, inside the permission's level for page design: a restore point first, the second check, one page a run by default.
- The run's line shows before and after as two pictures and the element's count.

## How is it known that the mend worked?
- A single wake on day 5 reads the same count (Undo closes after 7 days). Lower: a line in the summary. Not lower or worse: the site puts the page's version back, the lesson goes to the notebook, and the page is handed over as a task.
- A page's design mended twice without result is left to a person.

## What is never mended this way?
- Checkout and payment pages, legal pages and a consent banner ("Do not touch" by default, `site-keeper-edges.md`); the look as a whole; a text's meaning. The duty mends what blocks a visitor, it does not redesign.
