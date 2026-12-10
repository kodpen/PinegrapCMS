---
name: designer-screens-without-side-bar
description: The designer's own screens without a coloured left-edge bar (side-stripe SS5 #14765): which rows are chosen, kind cards or states, the look each took in the --sd tokens, and what stays
---

## What changed?
- Owner (2026-12-10, `workflow/decisions-made-product-197.md`): no row or card on the designer's own screens carries a coloured bar on its left edge. SS5 (#14765) took them out of `assets/css/style_designer.css` (19 counted, 0 now) and out of the markup written by `style_designer.src.js` and the Preview as part. The canvas and what a page shows are not touched.
- The looks are those of `ui/no-side-stripe.md`, written in the designer's own tokens (its chrome is always dark, so there is no light variant).

## Which rows are chosen, and how do they look?
- The HTML tree's chosen row (`.sd-ht-row.sd-ht-selected`, also on a locked row), the Google Fonts list's open font (`.sd-gf-item.active`), the variables list's marked row (`.sd-vars-row.is-marked`), the Preview as check list's opened case (`.pg-pva-ckr.on`): `--sd-accent-soft` fill and a 1 px inset frame in `--sd-accent` (amber in Preview as). Each carries `aria-current="true"`; the tree row keeps its transparent 2 px edge only for the indent.
- The Settings dialog's rail (`.sd-settings-nav .nav-link.active`): the fill and weight 600, no frame (a side list's link); Bootstrap's tabs give `aria-selected`.
- The Prototype links panel: a found row a light fill of `--sd-proto-found`, the one gone to a stronger fill and a 1 px frame with `aria-current` (`_sdProtoSearchMark()`).

## Which are cards of a kind?
- The parent's options shown under a child (`.sd-ctx-wrap`): a quiet accent fill and a 1 px inset frame in `--sd-panel-border`; its `.sd-ctx-label` names the parent.
- User style rule cards (`.sd-styles-user-rule`), the notes list (`.sd-notes-item`), the sketch check rows (`.sd-skb-row`, hover and focus turn the whole frame `--sd-warning`): a plain 1 px frame on their radius, padding widened by the bar's width so the content does not move.
- Palette items of a kind (`.sd-shared-drag-item`, `.sd-system-drag-item`, `.sd-recent-item`): no edge; the section heading and the coloured icon say the kind.
- The notes in the Options panel written inline (Legacy region, Hidden on the canvas, Loop Area, recipient loop): a 1 px frame in the note's tint, an icon before the bold title (the Loop Area's 🔁 became `bi-arrow-repeat`).

## Which are states?
- Toasts (`sdToast()`): the tone's icon first (`.sd-toast-icon`: check, x-octagon, triangle, info; `aria-hidden`), a 1 px frame in the tone at 45 %, the role `alert` or `status` as before (`designer-toast-phone-width.md` for the widths).
- The assistant's problem line (`.sd-ai-problem`, `designer_ai.js`): `--sd-warning-soft` fill, a 1 px `--sd-warning` frame, its warning icon in the colour.

## What stays?
- A guide in the designer's border colour: the reply thread under a canvas comment (`.sd-pc-answers`) and the breakpoint list under a style (`.sd-sp-bps`). `pg_look_bar_count()` reads `--sd-panel-border`, `--sd-input-border` and `--sd-border*` as line tokens since SS5.
- Not counted and not a bar: the canvas guides (1 px dashed), the docked panels' 1 px dividers.

## What was removed with it?
- The `.sd-fl-*` file list rules (two copies), drawn by no markup any more.
