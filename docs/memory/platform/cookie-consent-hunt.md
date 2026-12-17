---
name: cookie-consent-hunt
description: Cookie consent bug hunts (#15061, 2026-12-17): close label, card height on phones, right-to-left pages, held modules, encoded pop-up cookies; what read clean
---

## Was the cookie notice hunted?
- Yes, 2026-12-11 (PR #15061), on a sandbox at 1440 and 390 px, light and dark: first view, Settings with every list open, answered (corner button), nothing optional ("OK"), a 150-character service name, a page linking `#cookie-settings`, a right-to-left page.

## What did it fix?
- The close button (`.pg-cc-x`) said "Close and keep only the necessary cookies" also after the visitor answered, where closing only closes and keeps the answer. The markup carries both labels (`data-pg-cc-label-ask`, `data-pg-cc-label-answered`); `label()` in `pg_consent.js` picks one each time the notice opens, from `answered()`.
- The card's `max-height` used only `100vh`, which on a phone counts the folded browser bar: a tall Settings view grew under the bar with its title and close button out of reach. Each `max-height` now has a `100dvh` line after the `vh` fallback.
- On a right-to-left page the notice kept `text-align: left` and the close button's `-6px` pull on its right, so the title pressed against it. Now `text-align: start` and `margin-inline-end` / `margin-inline-start` (the list chevron).
- Tests: `test_consent_js_close_label_follows_the_answer` (`tests/consent_js_revoke_test.php`, its harness presses the corner button with `'fab'`), `test_consent_card_height_follows_the_visible_viewport`, `test_consent_notice_follows_the_page_direction` (`tests/consent_test.php`).

## What did the second hunt (2026-12-17) fix?
- A script marked `data-pg-consent` with `type="module"` lost its type when held and started as a classic script (imports fail); now kept as `data-pg-type="module"`, which `start()` in `pg_consent.js` gives back; an author holding a module by hand writes that attribute too. Tests: `test_consent_hold_marked_keeps_a_module_type`, `test_consent_js_started_script_keeps_its_type`.
- A marketing refusal left the pop-up cookies an older front end wrote with an encoded name (`software%5Bauto_dialog_<id>%5D`, still read by `popup_memory()` in `frontend.src.js`): `pg_consent_revoke_names()` now lists that prefix too (`test_consent_revokes_the_encoded_pop_up_cookies`).
- Read clean then: `consent_answer.php`, the page cache bypass on a `pg_consent` cookie, the Google Analytics hold in `get_page_content.php`, the map gate in `pg_map.js`, the pop-up wait in `frontend.src.js`, the policy address check.

## What read clean?
- `consent_answer.php`: method, origin, size, value checks, the rate limit and the refusal hooks; a sandbox Accept all wrote two `granted` rows, a withdrawal two `refused` rows and reloaded without the `_ga` cookies.
- `pg_consent_parse()`, `pg_consent_answer_valid()`, `pg_consent_answer_changes()`, the Consent Mode default and its position, `pg_consent_hold_marked()`, `pg_consent_page_services()`.
- The Workspace first-write question (`consentDialog()` in `workspace_page_card.js`, opened in a harness with the panel's stylesheets): a long canvas name wraps, a long table name is cut with an ellipsis, the phone sheet keeps both buttons full width, dark mode reads; a failed save closes it and shows the refusal band.

## What was left?
- After a first answer on a page that links `#cookie-settings` (no corner button) focus falls back to the page body; moving it to the footer link would scroll the page there. Not changed.
- The notice has no dark look of its own: a design restyles it through the `--pg-cc-*` custom properties.
