---
name: studio-several-pages-hunt
description: Bug hunt of several pages open in the Page Design Studio, saved and published one by one (2026-12-31): seven fixes, what read clean, what was left
module: design_save_pages
---

## What was the area?
- Several pages of one design changed at once: Save, Publish, held pages, shared parts, autosave, two windows, and what the editor says of the pages that wait. Walked on a sandbox. PR #24015.

## What was fixed?
- A change written into a page that is not the open tab ("Check for issues", a "Fix" or "Ignore" of the Publish check, a built sketch's texts) left it counted as saved: no dot, no leave question, not sent (`designer-lazy-dirty-checks.md`).
- A draft refused at Publish (changed by somebody else, locked) was listed as "Not saved: the changes stay in the editor", yet its tab turned clean and the next save passed it by. `_pgSetDraft()` renews the baseline only of a page the server wrote. In 2026.4.10 too.
- A changed draft whose publish time had passed went on the site, unfinished, when another page was saved or when it was unticked in the sheet. It waits now (`_pgScheduleDue()`, the row's `due`); on its own tab Save publishes it, and the button's hint says so.
- The page set as the homepage lost the flag when the earlier home page was written after it in the same save (`ui/single-home-page.md`).
- The one save that moves the design-wide body classes onto the pages wrote a waiting page's unsaved name, title and state. It takes the stored settings (`pg_page_base_settings_stored()`), and the tab keeps its own times.
- A page changed only by a shared component, unticked, was listed as "Not saved" while the component was on the site. It is written and listed as on the site, and its row says that the component shows on every page that uses it (row field `shared`).
- With only the design's styles or settings changed the sheet said "Nothing has changed since the last publish" and its button was off; nor did it say that they go with a page's publish (`designer-publish-sheet-pick-view.md`).

## What read clean?
- Three changed pages, one saved: the other two keep the dot, the site and the page list their stored version, the message counts them.
- A waiting rename with its title; Undo after a save, of a shared component too; a page taken off the site beside a waiting one; a publish time set on a waiting page.
- A waiting page deleted, or taken off the site, elsewhere: the save of another page says nothing of it, its own Publish says what became of it.
- Two windows on one page: the second may edit a page the first left waiting, and the first one's Publish is refused with the reason. A Publish whose answer was lost.
- After a reload the waiting page's autosave is still stored; leaving asks first.
- Read in the code only: translation on save runs for the written pages alone.

## What was left?
- The autosave holds a page's tree, not its settings or its form switches: a title typed on a waiting page is gone after a browser crash.
- After a new homepage was published, the earlier one's tab shows the home icon until a reload; its next save does not take the flag back.
- A new page never saved cannot be held (`designer-save-shortcut.md`), so one with a passed publish time goes on the site with any save.

Related: docs/memory/designer/designer-save-shortcut.md, docs/memory/designer/designer-publish-sheet.md
