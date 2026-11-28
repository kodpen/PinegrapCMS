---
name: first-day
description: Plan (owner 2026-11-28, polls 260 to 262): a new installation asks the site's name, its last button signs the administrator in and opens the new dashboard with "Set up your site"; steps FD1 to FD3
priority: 6
---

## What is asked?
- Owner (2026-11-28): the "first day" of the ease-of-use study before the launch. The set-up path is built (`ui/launch-journey.md`), but a new site's owner does not meet it. Decided: `workflow/decisions-made-product-122.md`. Drawn: `ui/first-day-drawing.md`, boards B and C.

## What is there today? (read 2026-11-28)
- `install/index.php` (9,442 lines), six steps. The Administrator step asks Username, E-mail Address and Password. No step asks a name: the starter's `config` row says "liveSite" ("Web Sitem" in the Turkish starter) and "Our Organization".
- The administrator is inserted with `user_home` 294, the page "staff-home"; `send_user_to_login_home()` (`includes/fn/content.php`) opens a person's home page before `welcome.php`.
- A new installation's last screen is printed in two places: the stream result beside `$install_design_key` and the plain page under it. "Control Panel" is filled, "View Site" beside it. An upgrade's last screen is a third (`pg_upgrade_success_html`).
- `pg_dashboard_v2_set_enabled($user_id, $on)` (`includes/dashboard/v2/layout.php`) turns the new dashboard on for a person. `pg_session_sign_in($user_id, $username)` (`includes/authentication.php`) is the panel's sign-in; it renews the session id only while headers are unsent.

## What must it never do?
- Touch a running site: an upgrade changes no site's name, nobody's home page or dashboard, and its last screen stays.
- Add a table, a column or a seventh step; turn maintenance mode on (not accepted, poll 263).
- Sign anyone in but the administrator the installer has just created, and only the browser that ran the installation, once. No address that signs in when another browser opens it or when it is opened again.
- Remove the dashboard's switch or change what another person starts with (`workflow/decisions-made-product-17.md`).

## How is each screen put together? (board B)
- Administrator step: "Site name" is the first field, required in the form. Help: "Shown in the browser's title, in e-mails and in search results. It can be changed later." It is written to the site's title and the organization name after the starter is loaded, in both starters.
- A new installation's last screen: the head and the figures as today, the mail note where it stands today, then the filled "Set up your site" and the quiet "View site". "Set up your site" opens the dashboard signed in.
- The dashboard is the built one: the dialog "What is this site for?" and the "Set up your site" card (board C). Nothing on it is drawn anew.

## Which steps? (one at a time; tests red first)
- FD1 (M) "Site name": the field, its check and the two values it writes as pure functions in `includes/fn/install_first_day.php` with its test; the installer calls them. A request posted without the field (a scripted installation) is not refused and keeps the starter's names.
- FD2 (M) after FD1: the installing administrator gets no home page and the new dashboard on; the last screen's two buttons; "Set up your site" signs that administrator in. The stream has sent its headers by the last screen: the step reads how the sign-in stamps a session and says in its PR how the rule above is kept.
- FD3 (S) after FD2: close-out. `ui/first-day.md` written from the code, `ui/first-day-drawing.md` and the hand-over's line corrected, this file deleted.

Related: docs/memory/ui/first-day-drawing.md, docs/memory/ui/launch-journey.md, docs/memory/ui/dashboard-v2-overview.md
