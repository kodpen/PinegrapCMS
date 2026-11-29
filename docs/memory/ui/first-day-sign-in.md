---
name: first-day-sign-in
description: A new installation's last screen: "Set up your site" signs the created administrator in through a one-time session grant; that administrator has no home page and starts on the new dashboard
module: install_first_day
---

## What does a new installation's last screen show? (FD2)
- The head and the figures as before, then the filled "Set up your site" and the quiet "View site", then the mail note. Both copies of the screen (the streamed result and the plain page) print the same `$output_install_buttons` in `install/index.php`.
- When the backup already had the administrator (the installer created none), the filled button is the plain "Control Panel" link and nothing signs in. An upgrade's last screen (`pg_upgrade_success_html`) is unchanged.

## How does "Set up your site" sign in?
- The installation request streams, so its headers are sent long before the last screen and it cannot renew the session id a sign-in needs (`pg_session_sign_in()` renews only while headers are unsent).
- So it leaves a grant in the installing browser's session, `$_SESSION['software']['install']['first_sign_in']` (`pg_install_first_sign_in_grant()`): the created administrator's id, the SHA-256 of a random key printed into the button's form, and an hour (`pg_install_first_sign_in_seconds()`).
- The button POSTs the key to `install/?install_action=first_sign_in` through the empty form `pg_install_first_sign_in` (`pg_install_first_sign_in_form()`), printed outside the wizard's `install_form`; the key and the button name it with their `form` attribute (`pg_install_first_sign_in_buttons()`).
- Why: the wizard copies the streamed result into `#pg_run_result` inside `install_form`, where the parser drops a nested `<form>`; before #12421 the button resubmitted the installer and nobody was signed in.
- The request is handed over before the installer starts to `includes/install_first_sign_in.php`, which runs `init.php` like the design-template request. A GET only redirects and leaves the grant.
- The POST takes the grant out of the session before checking it (`pg_install_first_sign_in_user()`), loads the user, requires role 0, runs `pg_mfa_gate()`, `pg_device_limit_gate()`, `pg_login_set_device_cookie($id, false)`, `pg_session_sign_in()` (which renews the id), logs "user signed in from the last screen of the installation" and opens `welcome.php`.
- Any failure (another browser, a second click, a lapsed grant, a wrong key) lands on `welcome.php`, which asks for a sign-in. The command-line installation makes no grant.

## What does the created administrator start with?
- `user_home` 0, not 294 "staff-home", so `send_user_to_login_home()` opens the dashboard. The design-template request repoints only home pages that named a starter page, so 0 stays.
- The new dashboard on: `pg_dashboard_v2_set_enabled($user_id, true)` after the upgrades have made `dashboard_layout`. The switch stays theirs. Everyone added later starts on it too (`dashboard-v2-new-site-default.md`).
