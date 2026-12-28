---
name: designer-assistant-open-design
description: "Whole design" on a site with several designs: the open design told, places by design, a change outside it refused unless the person named the design or component, the card's line (#22227)
module: designer_ai_design
---

## Which design is a "Whole design" request about?
- The design of the page it was asked on. The request itself is still one for the whole site (`designer-assistant-site-request.md`), so find_text and list_pages see every design.
- Before, nothing told the assistant the open design: "change the top menu" was proposed to the live site's header while a draft design was open (#22227).

## What is the assistant told?
- The first message (`pg_design_ai_site_brief()`): the open design's name and id, and the shared components its pages place, those of the open page first (as the editor tab has it).
- find_text gives a page's place `design` and `open_design`, a component's `designs` (every design whose pages show it, through other components too) and `open_design`. Order: the open page, the open design's pages, its components, then the rest, so the limit of 200 cuts the others first. list_pages: the same.
- The API's `design_search` places carry `designs` and `open_design` too.
- With one design on the site nothing of this is told, and the order is by name as before.

## When is a change outside the open design refused?
- `pg_design_ai_design_refusal()`, in code: a page of another design, or a component that only other designs show, unless the person's own sentence names that design or that component. No argument of a tool opens it, so the model cannot guess its way in. It stands in `pg_design_ai_tool_run()` and in `pg_design_ai_proposal_create()`, which the API's proposals pass too.
- A component shown by the open design and another one is changed as before. One that no design shows is too: nothing live changes.
- The refusal names the design and the open design's own components and pages.

## What counts as named?
- `pg_design_ai_named_in()`: the name's words in a row in the sentence (capitals, Turkish letters and a suffix after an apostrophe do not matter), either beside the word design, tasarım, component, bileşen or parça, or a name of two words or more outside quotation marks. "header", "main menu" name nothing; a quoted text is mostly the text to change.
- Words that are part of a longer name the open design has (its own, a page's, a component's) name that one.
- A page of another design named alone does not open it: the person names the design.

## What does the card say?
- Worked out when the proposal is made and kept in its `steps` (`design`), no column: "Used in the design X, not in the one that is open" beside the page count; "Used in the designs X, Y" for a component both show; "In the design X, not in the one that is open" for a page. The Studio's card, the Workspace's (a line under its head) and the panel conversation's show it.

## What does it cost?
- `pg_design_ai_placing_rows()` reads the stored trees a row at a time and keeps the component ids alone: 2 queries (pages, components). The reference match in SQL took 4.6 s on 119 pages. A read that breaks off ends the request, or an unread component would pass for one no design shows.
- 3 designs, 119 pages, 28 components: list_pages 31 to 6 queries, find_text 121 to 125, the first message 77 to 80.

Tests: `tests/designer_ai_open_design_test.php`.

Related: docs/memory/designer/designer-assistant-site-component.md, docs/memory/designer/designer-assistant-site-set.md
