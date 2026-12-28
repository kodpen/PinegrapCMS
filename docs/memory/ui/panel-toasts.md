---
name: panel-toasts
description: Every panel toast comes from pgToast() with one look (Look A: toasts), Close at the end edge and centred; why it drifted, the options, the screens that call it
---

## Who draws a toast in the panel?
- `pgToast()` in `assets/js/backend.src.js`, and only it. The Workspace's `toast()` (`workspace.js`), the File Manager's `toast()` (`view_folders.php`), the visual designer's `sdToast()` (`style_designer.src.js`) and the Site Settings "saved" toast (`confirmSave()`) all call it. A new screen calls it too and never builds `.toast` markup of its own.
- Owner (2026-12-19): toasts across the panel get one modern look and the Close sits at the same place in every toast. Reason: his screenshot of the Workspace toast "Tüm e-postalar okundu sayıldı." showed the text and Close left of the toast's right edge, and other toasts had them near the middle.

## Why did the Close drift?
- Bootstrap 6 draws a shown `.toast` as a flex column, and the builders put `align-items-center` on it. The `.d-flex` row inside was then only as wide as its text and centred in the 350 px toast.
- Measured on a sandbox (#16706): pgToast "Saved." had Close 116 px from the end edge, with a link 13 px; Workspace 47 px (Undo 39 px); Site Settings "saved" 50 px; the designer's Close sat 31 px above the middle of a long toast. Now 8 px and centred in all, at 1280 and 390 px, light and dark.

## What does the look hold?
- Block "Look A: toasts" at the end of `backend.src.css`: the `.toast.pg-toast` itself is the row (no inner `.d-flex`), `align-items: center`, 360 px wide at most, the card's radius and float shadow, the surface tinted 5% with the variant's tone.
- Parts: the look's icon tile (`pg-icon-tile pg-tone-*`), `.pg-toast-text` (takes what is left, `overflow-wrap: anywhere`, scrolls above 20rem or half the window: a notice naming 120 renamed files was 2,500 px tall with its Close above the window, #19056), `.pg-toast-link`, `.pg-toast-action` (a quiet small `pg-button`), `.pg-toast-close` (a small `pg-icon-button`).
- Tones: success teal, danger rose, warning amber, info blue, neutral gray (the Workspace's dark notice). It slides in 6 px only without reduced motion.
- The Design examples screen's "Toasts" section is the reference (`pg_look_examples_toast_section()`).

## What can a caller ask of pgToast()?
- `message` or `html` (already escaped markup), `variant`, `delay`, `sticky` (overrides the rule that danger and warning stay, `panel-toast-timing.md`), `link {url, label}`, `action {label, onClick}` (the toast hides once pressed), `host` (Site Settings), `apart` (a toast of its own, never renewed: `panel-toast-timing.md`), `container` (a screen's own stack: the Workspace's bottom start, the File Manager's bottom end, the designer's `.sd-toast-container`), `className`.
- `pgToast()` returns the Bootstrap instance; `pgToast.make()` returns `{element, instance, hide}` for a caller that needs the element (`sdToast()` returns it).
- Close has its own click handler with `stopPropagation()`, so a toast that is a route as a whole (a designer note) does not take the Close click.

## What did each screen keep?
- Workspace: five seconds, never sticky, `role="status"` also for a failure; upload cards there take the look; place: `notice-never-covers-controls.md`.
- File Manager: its polite `#explorer_toasts` region; a notice has no role, a failure `role="alert"`; 3.5 s, 9 s with an action or server markup.
- Designer: its stack's corner, 400 px width and phone rule (`designer-toast-phone-width.md`); a duration of 0 is sticky.

## What is not on it?
- Site output (`widgets_catalog.php`'s cart toast, Bootstrap 5.3.8): a `.toast` there is a block, so its row fills it and the Close does not drift; its look stays the site's.
- Own non-Bootstrap notices: the image editor's `.pgie-toast`, the guest page's `.pg-guest-toast`, the prototype page's `.pg-proto-toast`.

Related: docs/memory/ui/panel-toast-timing.md, docs/memory/workspace/workspace-notices-over-drawers.md, docs/memory/designer/designer-toast-phone-width.md
