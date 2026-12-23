---
name: studio-button-busy
description: Page Design Studio buttons that wait for their own request keep the keyboard focus: _sdButtonBusy() instead of disabled, the guard against a second press, where the focus goes when the button is gone
---

## Why is a waiting button not `disabled`?
- A browser takes the focus from a disabled button and puts it on the page's top, so a keyboard user started again after every Save (#18025, PR #18086).
- `_sdButtonBusy(btn, on)` sets `aria-disabled`, `aria-busy` and the class `disabled` (the dimmed look of `.btn` and `.pg-button`). The handler starts with `if (_sdButtonIsBusy(btn)) return;`: nothing else stops a second Enter.
- `disabled` stays right for a button that has nothing to do yet, and for controls beside the pressed one.

## Which buttons use it?
- Translation card (Save, Approve), "Make a copy for this page", "Move it to this page" of an orphaned form, the waiting-change card, Save of the page type pane, "Create template", Save of an own look and palette, the Share prototype window (Create link, Copy address, Show address, Revoke, Delete comments).
- The Publish window's own button does the same in `busy()` of `pg_designer_publish.js`, a file of its own; `saving` is its guard.

## What if the button has nothing left to do, or is gone?
- `_sdButtonRest(btn, off)`: a saved translation's Save is off again, but only reads as off until the focus leaves it, then it is `disabled`.
- Approve is removed once approved: the language's text field takes the focus.
- The share window draws its list again: `reload()` puts the focus on the new link's Copy, else on the link's row, else on the first one, else on the form.
- The waiting-change card closes on any press outside it, the confirmation's button included, so its button is gone before the answer comes.

## What does it look like?
- As a disabled one: `.btn` and `.pg-button` bring the look of the class; `.sd-vb-btn` (the waiting-change card) and `.sd-publish-main` (Publish) name `.disabled` beside `:disabled` in `style_designer.css` (#18182). A new button class of the Studio needs the same.

## What does a screen reader hear?
- New words on a busy button are not read out by themselves: the Publish window says "Publishing…" in a `role="status"` line (`data-sdp-said`), the page type pane "Saving…" in its own status line.

## How is it tested?
- `tests/designer_button_busy_test.php`. In a browser: answer the request late (Playwright `page.route()`), Tab to the button, Enter, read `document.activeElement`, Enter again, count the requests.
