---
name: designer-publish-sheet-suggestions
description: The Publish sheet's suggestions view (PE3): "{n} suggestions" opens the window's second view, the groups as a segmented row, a finding card with its how-to line, "Make it the H1" for a missing H1
---

## What opens it, and what does it show?
- "{n} suggestions", "See them" (two or more blocking) on a page card open the window's second view (`openKey` in `pg_designer_publish.js`); "Back to Publish" over the canvas reopens the sheet on it, with its choices kept (`designer-publish-sheet-coming-back.md`).
- Head: Back (icon), the page's name, its counting line (`sugCount()`: "16 suggestions · none of them blocks publishing", "1 suggestion · it does not block publishing", "1 blocking, 15 suggestions", "{n} blocking", "Nothing left to look at", "Could not be checked", "The draft did not render"); beside suggestions or blocking ones a missing answer adds "not everything could be checked". No tile.
- Foot: "Back" left of the main button, which stays "Publish" / "Publish {n} pages"; no "More". Back gives the pick view with its ticks as they were, the focus on the card's button.
- The template's set-up block and the hold note are hidden while it shows.
- While the page is checked again ("Back to Publish" after a change, "Try again") the view stays, with "Waiting" or "Checking…" as its body and counting line (`sugShows()`, `sugCount(sum, busy)`); before #15299 the pick view showed and the view jumped back when the answer came.

## How are the groups drawn?
- A segmented row (`.sd-pc-segs`): "All" with the count, then Links, Accessibility, Search engines, Weight, Content with theirs. A group with nothing to show (no finding, no failed check, no fixed or ignored finding, no weight bars) is disabled and dimmed. The choice is kept per page (`seg[key]` in the part).
- "All" lists every group that has something, without group heads; a failed check or a page not saved yet is a dashed note naming its group. On a phone the row scrolls sideways.
- `findings(key, retry, { all: true })` ignores the choice: the pick view reads a page's first blocking finding from it.

## What is a finding card?
- A 28 px tile with the code's icon (`CODE_ICON`, else the group's): amber to look at, red blocking, blue where a choice is asked; the sentence 12.5/600; one how-to line from `_pcHow(code)` (a code without one shows none); the detail (not for audit rows); the path as a link when it names an element; then its buttons: "Fix", "Make it the H1" or "Show me", and "Ignore on this page" (ghost) for one to look at.
- A fixed finding is a card with a green check tile, "Fixed: …" and "Undo".
- Which finding gets Fix or Show me, Ignore and its reason, "Try again", the weight bars and the unused rules: `designer-publish-check-fix-ignore.md`.

## How is a missing H1 put right?
- `audit:h1_missing` on a page with headings: up to three of them in the page's order (`PgPublishFindings.headings(tree, 3)`: a heading item or a semantic h1-h6 with words, text cut at 60 characters, a shared component not walked), each a radio with its level ("H3") in a group named "Which heading is the main one?"; the first is chosen.
- "Make it the H1" sets the chosen heading's tag to `h1` through `_sdPageEdit()`: one undo step, saved by the same Publish. The card turns into "Fixed: “…” is the H1 now." with Undo, which puts the old level back.
- No heading on the page: "Show me" alone (Page Settings, as for any finding of the page).

## What did it replace?
- The findings opened under the row in a fold, all five groups always listed with "Nothing found".

Built in #15271 (plan `designer-publish-ease` step PE3, boards E and G). Tests: `tests/designer_publish_sheet_test.php`, `designer_publish_check_test.php`, `designer_publish_findings_test.php`.
