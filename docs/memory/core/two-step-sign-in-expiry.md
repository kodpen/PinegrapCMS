---
name: two-step-sign-in-expiry
description: Second step (mfa.php) and device-limit question that waited past 10 minutes, and Cancel: the reason on the origin sign-in screen or designed login page, account name and send_to kept (PR #3309)
module: mfa
---

## What happens when the second step runs out?
- The pending record (`pg_mfa_gate()`) lives `pg_mfa_pending_lifetime()`, 600 s. The setup key itself is offered again for 30 min (`pg_mfa_begin_setup()`), so after signing in again the person sees the key they already scanned.
- `mfa.php` first asks `pg_sign_in_step_state($record, $lifetime, $now)`: `live`, `expired` (well formed, older than the lifetime) or `missing` (none or malformed).
- `expired`, browser not signed in: the record is cleared, the origin screen's liveform gets `mark_error('', 'Your sign-in waited more than 10 minutes for its second step. Please sign in again.')` and the account name, and the browser goes back to that screen with `send_to` (`pg_mfa_origin_back_path()`). Forms: `login`/`email` for `index.php` and `registration_entrance.php`, `membership_entrance`/`u` for `membership_entrance.php` (`pg_mfa_origin_form()`). A typed code in that POST is not checked.
- A sign-in posted from a designed login page (the login widget sends its page as `return_to`; `index.php` passes it to `pg_mfa_gate()`, kept as the record's `return_to` through `pg_mfa_return_to()`) goes back to that page instead, for a run-out step, Cancel and an account disabled while it waited (`pg_mfa_back_path()`); its Messages block prints the `login` liveform. Before the two-step sign-in hunt these went to the classic `index.php` screen.
- A provider sign-in (`signin.php`) names its way back by the button's page (`pg_signin_step_origin()`): a login form's own page, else `registration_entrance.php` or `membership_entrance.php`. Before, every one of them ended on the classic registration screen, a panel login included.
- `missing`, or a browser already signed in: the bare redirect to the panel root as before (a liveform error would hold a signed-in browser on the sign-in screen instead of sending it home).
- `passkey.php` keeps reading `pg_mfa_pending()` and answers its own JSON sentence.

## And the device-limit question?
- `device_limit.php` keeps its own 600 s record; when it ran out it puts "…waited more than 10 minutes for your answer…" and the account name on the `login` liveform before its redirect to `registration_entrance.php`. Cancel's target is unchanged.

Related: docs/memory/core/two-step-sign-in.md, docs/memory/ui/liveform-notices-trap.md
