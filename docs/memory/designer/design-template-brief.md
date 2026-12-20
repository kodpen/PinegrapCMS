---
name: design-template-brief
description: What a design template's brief holds and who writes it: first screen, the home in order, signature pages, type, motion, widgets, what it is unlike; the worker opens no other template
---

## What is a brief, and why?
- Owner (2026-12-19, `workflow/decisions-made-product-264.md`): agents made templates by looking at another one, so they came out as copies. A brief says in words how the template is put together, so its worker never needs another template to look at.
- The architect writes it before the template's first page step is given out, under `## Brief` in the template's plan (`plans/design-template-<name>.md`). A step that changes the home or a signature page of a shipped template gets one the same way.
- It follows [[design-template-own-look]]: the block family comes first, the pages place its blocks.

## What does it hold?
- First screen: what a visitor sees before scrolling, by block and by what each side or layer carries; never "a hero".
- Home, in order: every section after it, each by its block or by what it draws, and the stock sections it leaves out (figures row, testimonials, ask band, FAQ accordion).
- Signature pages: the sector's own pages, each as its sections in order. The plan names them in the template file's signature key, which `tests/design_template_likeness_test.php` reads.
- Type: the heading and body fonts, and what the headings do (condensed, caps, size).
- Motion: what moves and when, from the interactions on nodes only, or "still" for a quiet sector.
- Widgets: each feature of the template with its system widget, page and place, by the widget map (plan `template-guards`, step TG2). Content a widget carries is never drawn by hand beside it.
- Pictures: each drawing a page's text needs (a marked frame, a seating plan), drawn as the template's own inline SVG; no sentence says what a sample picture shows ([[design-template-sample-pictures]]).
- Listings: which words of a card come from the record. A card inside a listing writes no sample sentence of its own (`tests/design_template_loop_text_test.php`).
- Unlike: the two or three shipped templates nearest in trade or layout, and how this one differs from each on the first screen and the home's order.

## What does a brief never hold?
- Another template as the model of a look: no "like X", "as X does", "see X". A shipped template is named only under Unlike.
- A look left to the worker ("a bold home", "modern"): what is not said in sections and blocks is asked of the architect, not filled in.
- File layout: that is [[design-template-skeleton]].

## How does a worker use it?
- It reads the brief, the skeleton, the template's block family file and the `designer-block-*.md` rules. It opens no other template's file or folder, and says in the PR body which files outside its own template it read.
- Where the brief and the likeness or widget map test disagree, the test wins and the worker asks the architect (`workflow/architect-asking.md`).
- The architect opens the landed pages on the local dev site (`workflow/architect-looks-at-landed-screen.md`).

Related: docs/memory/designer/design-template-own-look.md, docs/memory/designer/design-templates-file-format.md
