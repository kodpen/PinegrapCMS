---
name: designer-publish-ease-steps
description: What steps PE1-PE5 of the plan designer-publish-ease build in the designer's Publish sheet: the pick view, the result with View page, the suggestions view and its H1 fix, the Show me card
---

## Where is the list, and where is the drawing?
- The list: `designer-publish-ease.md`, with what the plan never does and what every step keeps.
- The drawing: `designer/designer-publish-ease-drawing.md`, boards A to G with a numbered list each. Where this file and the drawing differ, the drawing wins; what neither says is asked of the architect.

## What does PE1 build? (screen, boards B, C and G)
- The head: a tile with the rocket, "Publish", and one line that counts ("1 page changed since the last publish", "3 pages to publish", "Nothing has changed since the last publish"). The sentence about checked pages goes.
- "Going on the site" with its count: drafts, scheduled and held rows, new pages and changed pages, each a card: box, name, one state pill ("Changed", "New page", "New version", "Draft", "Scheduled", a held row's own), and "Compare" as a button with its name on every row that has a page on the site. "On the site" is shown on no row. "Select all" when the part has more than one row.
- The result, a second line of the card: "Checking…", then green "Ready to publish" and a quiet button "{n} suggestions" (today's "{n} to look at"; the level's name in code stays `look`). A blocking page: box off, "{n} blocking" in red with the first finding's sentence, its button and "Publish anyway".
- One row "{n} pages unchanged, on the site" with "Show all" / "Hide"; opened, plain rows with a box and the name.
- Foot: "More" opens a menu upwards with "Save this page as a draft", "Save as a new version" and its line, a divider, "Take every page of the design off the site" in the danger colour. The main button reads "Publish" or "Publish {n} pages".

## What does PE2 build? (screen, board D)
- One page put on the site: a green tile, "{page} is on the site", the address with "Copy link", "Done", and "View page" as the main button (a new tab, `rel="noopener"`).
- Several: today's groups, "View" on each row now on the site.
- The success toast shown when the sheet was not open gets "View page" for a page that is on the site.
- The address comes from the helper the editor already uses for a page's public address; the step names it in its memory file.

## What does PE3 build? (screen, boards E and G)
- "{n} suggestions" opens the window's second view: Back, the page's name, its counting line, the main button still in the foot.
- The groups are a segmented row: "All" and the five groups with their counts; a group that found nothing is dimmed.
- A finding card: a tile with its icon, the sentence, one how-to line (a text per finding code; a code without one shows none), the path, its buttons.
- A missing H1 (`audit:h1_missing`): up to three headings of the page in order, text cut at 60 characters with its level, the first chosen; "Make it the H1" sets that heading's level in one undo step (`_sdPageEdit()`). A heading inside a shared component is not offered. No heading on the page: "Show me".

## What does PE4 build? (screen, board F)
- "Show me" and a pressed path still close the sheet and select the element. The line over the canvas becomes a card at the bottom right: "Publish check", "{i} / {n}", a close button, the sentence, the how-to line, previous and next through the page's findings that name an element, "Back to Publish".
- It goes with Escape, its close button or "Back to Publish"; it holds no listener once gone.

## What does PE5 do?
- `designer/designer-publish-sheet.md`, `designer-publish-check-results.md`, `designer-publish-check-fix-ignore.md` and the drawing files of the Publish check say the new sheet; this plan's two files, the drawing folder and its memory file are removed.
