---
name: launch-journey-setup-card
description: Dashboard card "Set up your site" (cards/launch.php): the launch_journey config_text row, the facts reader, "Do it", "Not for this site", "Hide set-up", the purpose dialog, Appearance's purpose field
module: launch_journey_site
---

## Where is it?
- Card id `launch` in `pg_dashboard_v2_cards()` (General, width L, gate `launch`: role 0 and the card not closed, `pg_dashboard_v2_launch_gate()`); data from `includes/dashboard/v2/cards/launch.php`, renderer `pgDash.renderers.launch` in `assets/js/pg_dash_cards_launch.js`, styles "General cards: Set up your site" in `pg_dash.src.css`. Tests: `tests/launch_journey*_test.php`.
- New dashboard only; `pg_dashboard_v2_launch_first()` puts it first in a layout lacking it. The line under the steps: `launch-journey-describe-line.md`.

## What is stored?
- One `config_text` row `launch_journey` (`PG_LAUNCH_JOURNEY_ROW`), JSON: `purpose` ('' until chosen), `suggested` (a template's purpose), `live_at`, `hidden` (card steps), `closed` (`hidden` cleared only when a closed card comes back). No schema (`data/config-table-no-varchar.md`). Read `pg_launch_journey_stored()`, written `pg_launch_journey_store($changes)`; `pg_launch_journey_stored_change()` keeps keys a later step adds.

## Where do the facts come from? (`includes/fn/launch_journey_site.php`, `pg_launch_journey_facts()`)
- "Choose your design", first while a site installed with its design chosen later waits for it: `platform/install-design-later.md`.
- Each fact from its deciding function (list in the header of `includes/fn/launch_journey.php`).
- Never a System Status check by its English title. An unread source leaves its key out: "Could not be checked".

## What does the card do?
- Head "N of M steps done" (own key, PR #12426), a pill Blocked / In progress / Ready, the card menu "Change purpose" and "Hide set-up". Rows blockers first (`pg_launch_journey_card()`), each with an icon tile, its line ("SPF found, DKIM missing, DMARC found") and a menu "Not for this site"; a blocker also shows the pill "Must be fixed" and has no menu; a step done shows a check.
- "Do it" (`pg_launch_journey_step_url()`: the face's anchor or screen, or the card that clears the reason; Legal texts: "No personal-data text is set" → `pgset-kvkk`, "Cookie consent is off" → `pgset-cookies`, #14215).
- Saves go through the panel action `launch_journey_save` {purpose | hide | close}: general gate, token, role 0 in the handler, values kept by `pg_launch_journey_request_changes()`; then the card is drawn anew.
- Architect (2026-11-26, agent channel request 3076): the card closes itself (stores `closed`, answers denied) only when every card step is done or hidden AND the go-live check has no blocker left (`pg_launch_journey_card_closes()`): with maintenance on it stays for "Go live", and the next read after it closes it. "Hide set-up" stays for good. Go-live check: `ui/launch-journey-go-live.md`.
- Architect (same request): a module that is off is a known answer. Shop with the shop off: `payments` empty, "The shop is switched off", "Do it" to `#settings/commerce/pgset-store`. Clinic with booking tables but no service: `booking_setup` false, "Bookings are not set up", to `pgset-booking-services` (`pg_launch_journey_step_url()`). Tables missing stays unknown. The step stays in "N of M"; "Not for this site" still hides it.

## How is the purpose chosen?
- While no purpose is stored the dialog "What is this site for?" opens until "Later", which holds until the next sign-in (`launch-journey-purpose-dialog.md`); the card meanwhile follows the purpose Other.
- A design template install (`includes/install_design_template.php`) notes `pg_launch_journey_template_purpose()` as `suggested`, picked in the dialog; an unknown template leaves nothing picked.
- Site Settings › Appearance › Dashboard, group Set-up: "What is this site for?", the switch "Show the set-up card on the dashboard" (role 0 alone, `appearance.save.php`, guarded by `launch_form`; in General until #21025) and the button "Agency summary" (`launch-summary-agency.md`).
