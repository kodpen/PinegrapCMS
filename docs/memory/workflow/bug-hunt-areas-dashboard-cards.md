---
name: bug-hunt-areas-dashboard-cards
description: Bug hunt of the new dashboard's cards (2026-12-01): opened at 1440 and 390 px, light and dark, all 30 cards with every part on; four faults fixed, one issue, what read clean
---

## Which area was it?
- The new dashboard's cards after DP1-DP5, #12640 and #12653: `includes/dashboard/v2/`, `assets/js/pg_dash*.js`, `pg_dash.src.css`.
- Opened on the sandbox (`welcome.php`, admin, seed of `tools/screenshots/seed.php`) at 1440 and 390 px, light and dark: the default layout, then all 30 cards placed with every part on (`pgDash.place()`), edit mode, the head's "…" card menu and its "Card settings", every card link fetched.

## What was fixed?
- File management card: the ring's free part read "Ücretsiz" (no charge), from `lang('Free')`; now `lang('Free space')` ("Boş alan"). Test `test_dashboard_v2_file_ring_names_free_space`.
- Ecommerce Summary card: the day bars had no hover or focus figure, against the owner rule of `ui/dashboard-v2-chart-tips.md`; the card sends its per-day texts as `tips`. Test `test_dashboard_v2_shop_bars_carry_tips`.
- Edit mode on a phone: the greeting's tile pickers, two a row, cut the figure's name ("Bugünkü sipar"); under the 38rem container they stand one a row. Test `test_dashboard_v2_phone_tile_pickers_one_a_row`.
- Set up your site: a step without a menu (the blockers) had its Do it one column right of the others; the menu's place is kept empty (`.pg-dash-launch-menu-slot`) while another step has a menu. Test `test_launch_journey_card_do_it_column`.

## What went to an issue?
- #12702: short dates write May in full in Turkish ("17 Mayıs 2021" beside "22 Nis 2020"), seen on Online Engagement; the cause is the shared `get_absolute_time()` name table, outside the area.

## What was read clean?
- The one card menu (#12640): opens in the head at both widths, "Card settings" enters edit mode with the card's settings and focus as the plain "…" does; hidden in edit mode; cleared and redrawn on each draw.
- The Firewall card's "Turn on the firewall" (`settings_firewall.php#pgset-waf`), Last scan as text, ops lanes saying an empty lane once, the Page Design Studio shortcut. Every card and greeting link answered 200 without "Access denied" or a PHP notice; no console error or horizontal scroll on any state.
- Module gates of the cards (`pg_dashboard_v2_gate()`, queue sources) follow `ECOMMERCE`, `CALENDARS`, `FORMS` as `ui/dashboard-module-switches.md` says.
- Not reached: Team Pulse's Overloaded part with rows (the seed's second user is not on admin's team, so the card shows its empty state); its unit tests cover the rows.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-screen-dashboard-first-day.md, docs/memory/ui/dashboard-v2-card-menu.md
