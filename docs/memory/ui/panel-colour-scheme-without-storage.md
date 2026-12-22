---
name: panel-colour-scheme-without-storage
description: The panel's light, dark and System buttons where the browser blocks cookies or storage: follows the system, a pressed button holds for the open page; pgStoredTheme()
---

## What sets the panel's scheme?
- An early script in the panel head (`output_control_panel_header_includes()` in `includes/fn/output.php`) puts `data-bs-theme` on `<html>` before the page paints; the scheme code of `assets/js/backend.src.js` does it again once the page has loaded and binds the buttons (`[data-bs-theme-value]`: light, dark, System).
- The choice is kept in `localStorage` under `pinegrap backend color scheme` as `light`, `dark` or `auto`. The early script resolves `auto` itself; it used to write `auto` on `<html>`, so a dark page started light.
- Where storage works, the first visit keeps the system's scheme as a choice, so only System follows a later change of the system.

## What happens where storage is refused?
- With all cookies blocked Chromium throws on reading `window.localStorage` itself, before any `getItem()`; a full storage throws on `setItem()` only; a sandboxed frame throws on `document.cookie` too. Each read and write has its own `try`.
- The page follows the system, a later change of it included. A pressed button is held in `chosenTheme` for the open page only and wins over an older kept choice that could not be replaced.
- `pgStoredTheme(key)` is the guarded read; `getPreferredThemeColor()` (the charts' text colour) reads the scheme on `<html>` first.
- Symptom (#18039): on the error and sign-in screens two uncaught errors, the page stayed light, with white text on white in a dark system, and the buttons did nothing.

## How is it tried?
- `tests/panel_colour_scheme_storage_test.php` runs both scripts under Node with storage blocked, full and working.
- In a real browser: a persistent Playwright context with `channel: 'chromium'` and `profile.default_content_setting_values.cookies = 2` in its `Default/Preferences`. The default headless shell ignores that file and leaves storage open, so a run there proves nothing: check that reading `localStorage` throws. Signing in needs cookies, so a signed-in screen is tried with an init script whose `localStorage` getter throws.

Related: docs/memory/ui/panel-light-draw.md, docs/memory/designer/design-colour-mode.md
