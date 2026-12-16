---
name: assistant-capabilities-screen
description: Plan assistant-capabilities, steps AC2 and AC3 in detail: what the assistant is told about the screen it is asked on, a page's figures; draw_picture for Claude, the picture's card
priority: 6
---

## AC2: what is the assistant told about the screen?
- Sheet 1, board C's about line. Owner (2026-12-14): "Bir sayfada o sayfa hakkında yardımcı olabilir mi? Mesela kaç ziyaretçi gelmiş veya site genel ziyaretçi durumu gibi."
- Each request's brief gets a data block `screen` from the line's place (AT2): the screen's name, the record's tag and kind, a list's named filters in words; in the Studio the page's name, address, language and the chosen element's label. Marked as data; never the screen's HTML or an unsaved value (`assistant-talk-rules.md`).
- With the about line closed, the block names the screen only.
- The block is counted as "This screen" by the Context figure (AT3).

## AC2: which figures can it read for a page?
- `read_report` reads the site's visitors, traffic, top content and page clicks under the asker's rights (`workspace/workspace-ai-read-report.md`). Missing: one page's own figures by its id.
- Add to it a report of one page: visits, visitors, sources and the busiest day for a period, read from the visitor rollups (`visitors/` README first), the asker being someone who may open the visitor report. It answers figures only.
- Claude reads the same through the Site API route `read_report` calls; if that route has no page filter, the step adds it there, so both assistants share it.
- An answer that names a report offers its link button (AT6): "Open visitors", filtered to the page.

## AC2: what must not be skipped?
- Search first: `pg_panel_ask_subject()`, `pg_panel_ask_view()` (moved by AT13), `ws_report_ai_catalogue()`, and what the Studio's brief already says about its page (`pg_design_ai_work_brief()`): the block does not say a thing twice.
- `tests/assistant_screen_block_test.php`: the block for a record, a list, a Studio page, a closed about line; the page report refused for an asker without the visitor report's right.
- `php tools/check_api_schema.php` when a route gains the filter. `workspace/assistant-screen-block.md` is written.
- Screen check: a question about the open order, about a list, and "how many visitors did this page get" in the Studio, each with its answer and link button.

## AC3: who draws a picture, and where is its card?
- Sheet 1, board D's result card; `studio.html` S1's picture card. Today only Pinegrap AI draws, only in the Studio (`designer/assistant-draw-picture.md`, "What is left?").
- Claude gets the same tool: an API route that draws a canvas picture for a request it answers, saved where `draw_picture` saves it, with the limits and refusals of that file.
- In a talk outside the Studio the tool saves into the talk's folder (`assistant-capabilities-picture-place.md`) and the answer carries a picture card: the picture, its name and size, and a foot with "Edit in Artifact Canvas" (filled), "Send to channel" (quiet), "Draw again" (ghost). In the Studio the card stays as built ("Place it", "Edit in Artifact Canvas", "Draw again").
- A proposed record can carry a drawn picture: the card of "New product" lists it as a row ("Picture: mug-navy.png") and applying it attaches a public copy, through the catalogue's own file field.

## AC3: what must not be skipped?
- The picture is drawn with the asker's rights to the folder; a person who may not add files gets the refusal's sentence, not a picture.
- "Send to channel" opens the Workspace's own send with the file chosen; nothing is posted without the person pressing Send there.
- `tests/assistant_picture_card_test.php`; `php tools/check_api_schema.php`; `designer/assistant-draw-picture.md` is corrected and `workspace/assistant-picture-card.md` written.
- Screen check: the card in the panel at 1440 and 390 px, light and dark; a product proposed with its picture and applied; Claude drawing in the Studio.
