---
name: designer-save-shortcut
description: Save and Ctrl+S in the visual editor write only the open page to the site and hold the other changed live pages for Publish; who else saves this way, the message, Ctrl+S's listeners, toolbar hints
---

## What do Save and Ctrl+S write?
- To the site only the page of the tab in front (owner 2026-12-31): a draft is saved and stays a draft, a page on the site is written without the Publish sheet.
- The other changed live pages go into `saveAjax({ hold })`, the Publish sheet's own way (`designer-publish-sheet.md`): sent as `unchanged`, still unsaved in the editor (dot, leave warning, autosave record), on the site with Publish.
- `_pgSaveHoldKeys(rows, written)` (pure) says which; `_pgSaveOpenPage(opts)` is the save. It holds a page for its own changes only (`_pgPageDirty()`): one that merely shows a changed shared component is written with it, because the server settles its form fields and page references then.
- A running experiment's variant waits too: a draft, but its visitors see a save at once. On its own tab it is written; the sheet has a row for it (`designer-publish-sheet-variant-row.md`).
- Not held: a page never saved, or picked from another design and not saved here yet. There is no stored row of this design to keep, so the save writes it.
- A draft switch turned on another tab waits too, either way (`_pgStoredDraft()` reads the stored state from the baseline), and the answer leaves a held page's state alone (`_pgTabsAfterSave()`).
- Finding (sandbox, 2026-12-31): a held page whose own form widget got a new field shows that field on the site at once, but the form has no row for it until the page is published. The sheet's unchecked rows do the same (confirmed 1, 2026-12-31).
- As before: every draft of the design is saved off the site; shared components and the design's styles go on the site at once.

## Who saves this way?
- "Publish this page", "Save this page as a draft" and "Take every page of the design off the site": `_pgSetDraft()` without a `hold` holds every changed live page but its own (`_pgSaveHoldNow(keys)`).
- `_sdSaveShortcut()`, the main button on a draft (`_pgPublishClick()`), the script API's `saveAjax`, the phone preview's Save and Clean up's "Save and look again". The phone's amber line counts only what its Save writes; Clean up needs the whole design stored, so with pages waiting it asks for Publish.
- Without a sheet (no drafts on the site, a person who cannot change states) the main button reads Publish and writes every changed page, else a held page had no way out.

## What does the message say?
- What the save did, then "{n} changed pages wait for Publish." (`_pgWaitingText()`), counted after the answer. With nothing of the open page to write it starts with "Saved.", not "Published".

## What does the site log say?
- The line Publish writes for a page already on the site: "page (x) was modified", for the written page alone.

## What does Ctrl+S do in the editor?
- `_sdSaveShortcut()`: nothing while the main button is disabled, a message while a save runs (`designer-save-publish-focus.md`). The code view's own save is tried first (`_sdCodeSaveShortcut()`).
- `#style_designer_form` carries `disable_shortcut`, so the panel-wide shortcut leaves it alone (`ui/panel-save-shortcut.md`). The editor listens on the window in the capture phase and on the canvas document (`_sdShortcutKeydown()`: the editor never sees a key pressed in the iframe, and the browser would offer to save the canvas as a file); both call `_sdSaveShortcut()`.
- A node's note (`.sd-note-overlay`) and the panel's Settings modal (`#pg_settings_modal`) keep their own Ctrl+S: the window listener returns when focus is inside them.

## How is a toolbar button's hint changed?
- With `_sdSetButtonTitle(el, text)`. The panel gives every titled element one hover popover at load, from the title it has then (`pgBindTitlePopovers()`, `backend.js`); a `title` written later never reaches that popover and adds the browser's own tooltip beside it.

Related: docs/memory/designer/page-drafts.md
