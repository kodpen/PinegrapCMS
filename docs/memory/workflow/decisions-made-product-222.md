---
name: decisions-made-product-222
description: Decisions made, product part 222 (2026-12-13): renaming a menu or a region that pages name by its name stays as it is, with no warning, carry-over or refusal; not filed as a bug again
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-221.md`.

## What happens to the places that show a menu or a region when it is renamed? (owner, 2026-12-13, agent channel poll 119, message 2036)
- How it came up: a bug hunt of Design › Menus filed issue #15325. A menu is placed by its name: `<menu>` and `<menu_sequence>` tags in page styles and regions, a designer region's node, the Menu and Menu Sequence widgets' setting. Edit Menu Properties and the Name quick edit on All Menus save a new name and touch none of them, so every place naming the old one shows nothing, and the save says nothing about it.
- Ad regions and the common, designer, dynamic and login regions are placed by name the same way; the question covered them all.
- Asked: carry the new name into every place, warn with the places and rename anyway, or refuse to rename what is in use.
- His answer, in his own words: "bu özelliği geliştirmiyoruz legacy ozellik olduğu için geliştirmeye gerek yok".
- Decided: nothing is built. A rename saves as it does today: no count of the places, no warning, no carry-over into styles, regions or widget settings, no refusal in the panel. The external API keeps refusing a menu's rename (`api/api-menus-hunt.md`).
- Architect's reading (2026-12-13): the answer covers every kind the question named, menus and all region kinds. Edit Common Region keeps its line that a rename needs its tag updated in the page styles.

## What does this mean for a bug hunt or an audit?
- A menu or a region that shows nothing after its rename is the known behaviour, not a finding: no `bug` issue, no fix in a hunt's PR. Issue #15325 was closed as not planned.
- What the hunt of ad regions left open about a rename is settled by this (`designer/ads-ad-regions-hunt.md`). Deleting a region that is placed was asked later and stays as it is too (`decisions-made-product-227.md`).

Related: docs/memory/designer/ads-ad-regions-hunt.md, docs/memory/ui/menu-shared-form.md, docs/memory/api/api-menus-hunt.md
