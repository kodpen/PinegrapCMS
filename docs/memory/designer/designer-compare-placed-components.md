---
name: designer-compare-placed-components
description: Compare reads the components a page places: stored tree against the editor's, rows under the component's name, both pictures, the Code tab, a page whose settings alone changed
module: seo_draft
---

## What does Compare say of a change inside a placed component?
- Its rows stand after the page's own, each with the component's name as its place ("Heading text changed, in Event"). Same reader, same outline; look and other changes are counted per component, so the name is never lost.
- Symptom fixed (#22332): the Publish sheet said "Changed" and Compare "Nothing has changed", because a component is one `shared_ref` node in the page's tree and its own tree was not read.
- `PgCompareChanges.withParts(read, parts, texts)` joins them (pure). A component whose stored tree is not known gives one row, "Component changed".

## Which trees are compared?
- `_sdCompareParts(stored page tree, draft page tree)` in the core: every changed component both sides place, nested ones included. The stored side is `_sharedSnapshots`, the draft side `_sharedCache`. A component only one side places is the page's own "Component added" / "removed".
- Only when one side is `now` and the other is stored (`live` or a revision). A revision keeps the page's tree alone, so its components are the stored ones, as its picture draws them. Two stored sides and a given side (`designer-compare-given-side.md`) have none.

## How does the draft's picture show it?
- The system widgets go as before. `_sdCompareSend()` adds the plain shared components that changed or hold a changed one to the same `widgets` list; `pg_seo_draft_components()` reads them on the server and `pg_seo_draft_place_components()` puts their tree in place of the `shared_ref` in the drawn tree, in the page and inside a widget, with the place's own values.
- A designer's tree is drawn as sent; a content role's only for a component opened to it, merged into the stored one as its save is.

## And the Code tab?
- The stored side's markup is made with the stored component trees (`_sdSharedAsStored()`); before, both sides were written with the editor's. A system widget's HTML is in neither side (the server draws it), so a page with only such a change says so and names the widget.

## What if only the page's settings changed?
- The pictures are the same and the sentence says that only settings or element names have changed (`_sdComparePageChanged()`, the Publish sheet's own test): Compare never says "Nothing has changed" of a page the sheet marks "Changed".
- The sheet's rows drop the mark a mere selection inside a component leaves (`_sdSharedCatchEdits()` first).

Tests: `tests/designer_compare_parts_test.php`, `tests/designer_compare_changes_test.php`, `tests/seo_draft_test.php`.

Related: docs/memory/designer/designer-compare-look-tab.md, docs/memory/designer/shared-component-editor-cache.md
