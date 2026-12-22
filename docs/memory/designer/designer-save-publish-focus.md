---
name: designer-save-publish-focus
description: Page Design Studio keyboard focus: Save keeps it while it runs and refuses a second press, the Publish window gives it back after a redraw; Preview names a subfolder once
---

## Why is the Save button not `disabled` while a save runs?
- A browser drops the focus of a disabled button to the top of the page: Save pressed with Enter lost the keyboard's place (#17958). `_sdSaveButtonBusy(btn, on)` sets `aria-disabled`, `aria-busy` and the classes `disabled` (the dimmed look, no pointer) and `sd-saving` instead.
- `disabled` on `#sd-ajax-save` now means only "shared components are loading" or view mode. To ask whether a save runs, read the class `sd-saving`.

## What stops a second save?
- `_sdSaveRunning(opts.button)` at the start of `saveAjax()` and in `_pgPublishSheet()`: the button has `sd-saving`, so the call ends with `onError` and one message a save ("The design is still being saved — wait a second."). It covers Enter, Ctrl+S and the settings window's Save.
- A call without `opts.button` (the Publish window's own save, a page taken off the site) is not refused.
- When the other tabs' shared components load first, the button is really disabled for that time; `saveAjax()` gives it the focus back.

## Why did the Publish window lose the focus?
- `draw()` in `pg_designer_publish.js` empties `[data-sdp-list]` and rebuilds it each time a page's check answers, a row is ticked or "Select all" is pressed; the focused control goes with it (#17959).
- `_pgPublishFocusKeep(sheet)`, bound before the window opens, remembers the last focused control (its row's `data-key` and a selector) and gives the focus back from a `MutationObserver`, after the redraw. A `focus()` the window calls itself wins.
- Order: the same element, the one drawn in its place, another control of its row (a blocked page's box is switched off), the first row, Close. The caret of a reason being typed is kept.
- The window's own Publish button is left alone while its save runs (`aria-busy`) and once the result is shown: the result focuses "Done" or "View".

## How does Preview write a site's folder?
- `_sdPreviewDocHtml()` makes `/…` addresses absolute, since a `blob:` page resolves none. The markup holds both forms: an address already in the folder (`/shop/about`, `/shop`) gets scheme and host only, any other (`/about`, `/shop-a`) the folder too (#17954).

## How is it tested?
- `tests/designer_studio_folder_focus_test.php` (preview addresses, save button, under Node); `node tests/js/designer_publish_focus.js` (the Publish window, by hand, Playwright).
- A subfolder site on the sandbox: a second `php -S` whose document root holds a link `shop` to the checkout, its router setting `SCRIPT_NAME` to `/shop/pinegrap/router.php`.
