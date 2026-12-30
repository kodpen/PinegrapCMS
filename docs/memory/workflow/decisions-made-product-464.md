---
name: decisions-made-product-464
description: Decisions made, product part 464 (2026-12-29, owner): Visitors counts clicks by article and product, the click table's two columns, the screen in six tabs, no stacked rows of filters
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-463.md`.
- All of this part is the owner's, said in the agent channel and to the architect on 2026-12-29.

## Are clicks counted by article and by product?
- Owner (2026-12-29): yes. He looked for the clicks inside one blog article and could not see them: every article shares its detail page and the counter is keyed by page.
- He asked for a view by article and by product, and for a widget and a part of Visitors that show which products and articles are the most popular and which lose popularity. His reason: "makale ler koleksiyon olduğu için artık yol daha anlamlı diğer formlar ile karışmadan ölçülebilir" (articles are a collection now, so they can be measured without mixing with other forms).
- So clicks and scroll are counted by record beside the page; articles by their collection, products apart, neither mixed with other forms. Built in 2026.11.0: `ui/visitors-overview.md`.

## May the click table get two columns and a key?
- Owner (2026-12-29, approving the plan's drawing, which names the change): yes. `page_click_daily` gets `item_type`, `item_id` and one key, in a migration step of the version open when the step lands. The page's rows are kept as they are.

## Is the Visitors screen redrawn in tabs?
- Owner (2026-12-29): the screen's design had grown old; it is modernised and its figures are put in better groups.
- Approved as six tabs (Overview, Visitors, Content, Search, Conversions, Experience); every section of today keeps a place. Drawing: `ui/visitors-modern-drawing.md`.

## How is the Visitors menu's flyout put together?
- Owner (2026-12-29, agent channel poll 647, shown the sheet `ui/visitors-modern-drawing/menu.html`): "A · Bugünkü biçim". The line "Overview" keeps its tile; the five other tabs stand on the rail under it in place of the eleven section links; the open tab's line is marked. The rest of the list stays as it is.
- Six equal lines with a tile each (board B) were offered and not chosen.

## When do the plan's steps start?
- Owner (2026-12-29): now. "planlara başlansın 2026.11.0 sonrasına sarkıtma kararını neden aldın bilmiyorum" (let the plans start; he does not know why they were put after 2026.11.0).
- The architect had written "after 2026.11.0" into the plan by its own call, for the cut a day away. His word stands: nothing is put after a release unless he says so.
- Owner (2026-12-29, poll 646), asked about the three works his own earlier decisions held: "dosya değişti uyarısındaki bakım sayfası hemen diğer 2 si lansman sonrası". The add-on hooks (AH4 to AH8, `decisions-made-product-133.md`) and the automation apps, the price sites and Craftgate stay after the launch; the maintenance page is built now (`decisions-made-product-437.md`).

## May filters stand in rows one under another?
- Owner (2026-12-29): no, "böyle yığılan filtreleri sevmem". How a screen is put together by it: `ui/controls-one-row.md`.
