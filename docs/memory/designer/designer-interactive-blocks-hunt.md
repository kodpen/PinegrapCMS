---
name: designer-interactive-blocks-hunt
description: Hunt of the designer's carousel, accordion, tabs, dropdown, offcanvas and modal (2026-12-13, PR #15337): fresh ids on copies, paired active state, delete repair, names
---

## What was fixed?
- Duplicate (Ctrl+D) and Paste kept every element id: the copy of an accordion, carousel or tab set drove the original.
- Now `_sdCopyFreshIds(copy, _sdIdsInUse())` gives an id already on the page (page tree, loaded shared trees) a free one, `<id>_2` and up, when the copy names it (data-bs-target, data-bs-parent, aria-controls, aria-labelledby, aria-describedby, a `#id` href) or it is a modal, offcanvas, collapse, carousel, accordion or tab pane.
- The copy's references follow. Other ids (section anchors, form fields) stay; a paste into a page without the id keeps it.
- The canvas bar's New Slide added a bare paragraph slide: dark `.carousel-dark` controls on the page surface, black on black in a dark design. It and Carousel Options > Add slide now share `_sdCarouselAppendSlide()` (copy of the last slide and indicator).
- The Options panel's Active switch on a tab pane, tab button or slide changed only that element. `_sdSyncActivePair(root, node)` moves the pair: the tab buttons of that tab content (and every tab button of their `.nav`), `show` on a fading pane, the slide's indicator with `aria-current`.
- Delete (key, bar, menu, several at once) of the current slide left a carousel with no active slide (Bootstrap shows nothing) and its indicator in place; of the open pane or the active tab's item, a tab set showing nothing. `_sdAfterChildRemoved()` drops the slide's indicator, renumbers the rest and makes the first slide or tab current.
- `_normalizeToggleableShowState()` (save and every load) also puts a carousel's current indicator on its active slide, and makes the first slide active when none is: a dragged slide opened the page under the first indicator. A carousel whose slides come from a loop (ad region) is left alone.
- Palette Modal and Offcanvas: `aria-labelledby` to the title (`<id>_title`); the modal title is a `p.modal-title.h5` like the offcanvas's (an `<h5>` skipped heading levels). Palette Tabs and New Tab: button id `<pane>_tab`, `aria-controls`, pane `aria-labelledby` and `tabindex="0"`.

## What read clean?
- Published at 1,440 and 390 px, light and dark, with Bootstrap 5.3.8: tabs move with the arrow keys and name their panels; ArrowDown opens the dropdown onto its first item, Esc closes it; the modal and offcanvas take focus, are named by their titles, close on Esc and give focus back; no carousel plays by itself; no sideways scroll; no console error.
- Accordion open state (`designer-collapse-open-state.md`), canvas-only open state of modal, offcanvas and menu (`designer-canvas-open-state.md`), Carousel Options > Remove slide, undo of each edit above (each takes `saveState()` first).

## What was left?
- The Components-tab Modal and Offcanvas add no button that opens them: on the page nothing opens them until the operator adds one and types `data-bs-toggle` and `data-bs-target` in Attributes. Whether the palette item should bring its opener is a product question for the architect.
- Deleting a tab's item leaves its pane (and deleting a pane leaves its button); only the current tab is repaired.

## What tests cover it?
- `tests/designer_interactive_blocks_test.php` runs the functions and the palette builders under Node.
