---
name: decisions-made-product-171
description: Decisions made, product part 171 (2026-12-06): the architect on three bug issues: revisions of a page id used again, a visitors table with a full pmax, Convert on a layout not drawn
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before, of the same day: `decisions-made-product-170.md`.
- These are the architect's, each a technical choice; none was asked of the owner.

## Who removes the revisions of a page id that is used again? (architect, 2026-12-06, agent channel message 745, #13808)
- Found: `page_revisions` rows outlive their page until the daily sweep. MySQL 5.7 hands a deleted top id out again after a server restart, so a new page showed the deleted page's History and could load its content.
- Decided: the create side. One helper in `includes/fn/page_revisions.php` drops the rows of a page id; every path that inserts a new page calls it right after the insert (the designer's save of a new page, duplicate, the importer, the API, a template's install, any other insert).
- Kept: no delete path knows the table and the sweep still clears deleted pages' rows (`designer/page-revisions-retention.md`). A page in the recycle bin keeps its History for a restore.
- Why this side: it holds "a new page starts with an empty History" however the rows were left behind (a delete path, a direct delete, a restored table).

## How does a visitors table get its months back when pmax is full? (architect, 2026-12-06, agent channel message 745, #13810)
- Found: months are opened only by `REORGANIZE PARTITION pmax`, refused over 50,000 rows. On a busy site whose job had stopped for two months `pmax` never fell under it again and the table worked as if not split.
- Decided: the copy-and-rename move (kind `split`) also takes a table split by month whose `pmax` is over the limit. The general job starts it, with no button; the card's line says the months come back by the move.
- Kept: REORGANIZE and its 50,000 limit for the daily opening (`visitors/visitor-monthly-partitions.md`).
- Not chosen: REORGANIZE at a quiet hour with a larger limit (it holds the table while it copies, and nothing bounds the hour), a button on the card (a state nobody watches would stay).

## Which layout does "Convert to design elements" take when the page's own file is not drawn? (architect, 2026-12-06, agent channel message 745, #13790)
- Found: a page with an edited layout file whose layout type was set back to System was offered the file's convert, and the endpoint refused it. The offers, the endpoint, the layout tab's page list and the legacy run each read a different part of "does this page draw its file".
- Decided: one reader says which layout a page draws, with the design style's layout type override, as `render_layout()` does; all four ask it. A page whose file is not drawn has no file offer and no dropped list and converts from the widget's starter: the convert follows what the site draws (`designer/layout-code-tab.md`).

## What do they change for running sites?
- No schema. A site on MySQL 5.7 loses the stale History of a new page; a site whose `pmax` is full gets its months back by a move in the background.

Related: docs/memory/workflow/decisions-made.md, docs/memory/designer/page-revisions-retention.md, docs/memory/visitors/visitor-monthly-partitions.md, docs/memory/designer/layout-type-converter-editor.md
