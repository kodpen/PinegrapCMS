---
name: decisions-made-product-282
description: Decisions made, product part 282 (2026-12-22): the File Manager refuses to delete the site's live theme, on its own, in a selection or with its folder
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-281.md`.

## May the site's live theme be sent to the bin from the File Manager? (architect, 2026-12-22)
- Before (#17780): the file went to the bin with no warning; it was renamed and made private there, so every page of the site lost its styling at once.
- Decided: refused, not asked with a warning. The live theme for desktop and the one for mobile both count.
- In a selection only that file is refused and the others go. A folder that holds it is refused.
- The message says what to do: activate another theme in All Themes first. The file's "Where is it used?" says that it is the live theme, before anybody tries.
- Rename and move to another folder stay: the site keeps loading the file.
- Why not a warning: nobody deletes the live theme on purpose, another theme can be activated first in one step, and the damage is seen by the site's visitors.

Related: docs/memory/ui/explorer-live-theme-refusal.md
