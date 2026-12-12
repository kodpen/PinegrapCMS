---
name: decisions-made-product-216
description: Decisions made, product part 216 (2026-12-12): in a design without Bootstrap the canvas guides and the spacing handles work too, writing CSS where a Bootstrap design writes classes
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-215.md`.

## Do the canvas guides and the spacing handles work in a custom design? (owner, 2026-12-12, agent channel message 1827)
- How it came up: the owner worked on a design made with the Custom framework. Selecting an element showed its frame only: no margin and padding bands, no handles; Style › Spacing had no box.
- What was there: the bands, their handles and the Spacing box write Bootstrap's spacing classes (`mt-3`, `p-md-2`). A design without Bootstrap has nothing that styles those classes, so the box was taken off its panel and the bands were not drawn (`designer/design-framework.md`). The layout lines drew Bootstrap's container and twelve columns on any page.
- Owner (2026-12-12): "custom tasarımda tuval klavuz özellikleri ve içeriğin kenarından padding - margin vermeye yarıyan kollar çalışmıyor. custom tasarımlarda da gelsin, normalde class ile çalışıyorduysa da css ile çalışsın".
- Decided: a design without Bootstrap gets the bands, the handles, the Spacing box and the guides. What a Bootstrap design writes as a class is written there as CSS.
- Architect's settlement (2026-12-12), his to change: the CSS is the element's own style rule (the `pgs-` class in User Styles, a rule a screen size as Width and Height are kept, `designer/designer-size-per-screen.md`), not the style attribute. A Bootstrap design keeps writing classes, byte for byte. No table and no column.
- Left out, said to him: the column handle (it writes a Bootstrap column's span; a design without Bootstrap has no column grid, a child's width is the Width row).
- Built in CD1 #15207, CD3 #15206, CD2 #15237: `designer/designer-spacing-css.md`, `designer/designer-canvas-bands-custom.md`, `designer/designer-canvas-guides-lines.md`.
