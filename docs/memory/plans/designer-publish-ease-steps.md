---
name: designer-publish-ease-steps
description: What steps PE1-PE5 of the plan designer-publish-ease build in the designer's Publish sheet: the pick view, the result with View page, the suggestions view and its H1 fix, the Show me card
---

## Where is the list?
- In `designer-publish-ease.md`, with what the plan never does and what every step keeps.

## What does PE1 build? (screen)
- Two parts. "Going on the site": drafts, scheduled and held rows, new pages and changed live pages, each a card: box, name, one chip ("Changed", "New page", "Draft", "Scheduled", "New version", a held row's own), "Compare" where a live page stands behind it, the result on a second line.
- Under them one line: "{n} pages unchanged, on the site" with "Show all", which lists them as plain rows with no chip. Nothing changed: the line is open and says so.
- Result: green "Ready to publish", then a quiet link "{n} suggestions" (today's "{n} to look at"; the level's name in code stays `look`). Only a blocking page is red: "{n} blocking:", the first finding's sentence and its button on the row, "Publish anyway" as today.
- Foot: one main button, "Publish" for one ticked page, "Publish {n} pages" for more, off when none is ticked. A "More" menu holds "Save this page as a draft", "Save as a new version" with its line under it, and "Take every page of the design off the site" in the danger colour. The hold note stays above the foot.

## What does PE2 build? (screen)
- One page put on the site: a check mark, "{page} is on the site", its address, "View page" as the main button (the page in a new tab, `rel="noopener"`), "Copy link", "Done".
- Several: today's list, each page now on the site with "View".
- The success toast shown when the sheet was not open gets "View page" too, for a page that is on the site.
- The address comes from the helper the editor already uses for a page's public address; the step names it in its memory file.

## What does PE3 build? (screen)
- "{n} suggestions" opens the window's second view, not a fold under the row: head "{page} · {n} suggestions" with Back, the main button still in the foot.
- Groups that found something are listed, blocking first; the others close the view in one line ("Links, Content: nothing found").
- Each card adds one line saying how to put it right, a text per finding code; a code without one shows none.
- A missing H1 (`audit:h1_missing`) gets a fix: up to three headings of the page in order, text cut at 60 characters with its level, the first chosen; "Make it the H1" sets that heading's level in one undo step (`_sdPageEdit()`). A heading inside a shared component is not offered. No heading on the page: "Show me".
- "Ignore on this page", a failed check and the Weight card stay as they are.

## What does PE4 build? (screen)
- "Show me" and a pressed path still close the sheet and select the element. The line over the canvas becomes a card at the bottom right: "Publish check", "{i} / {n}", the sentence, the how-to line, previous and next through the page's findings that name an element, "Back to Publish".
- It goes with Escape or "Back to Publish"; it holds no listener once gone.

## What does PE5 do?
- `designer/designer-publish-sheet.md`, `designer-publish-check-results.md`, `designer-publish-check-fix-ignore.md` and the drawing files' boards say the new sheet; this plan's two files are deleted.
