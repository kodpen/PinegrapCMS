---
name: social-sign-in-hunt
description: Bug hunt of social sign-in - last way in with a provider off, new member notice and Cancel at the second step, membership hand-over to a designed page; what read clean
module: signin
---

## What did the hunt fix?
- Last way in: a connected provider that is turned off no longer counts when another is disconnected (`pg_signin_other_way_in()`, [[social-sign-in-connect]]).
- New member notice: an account opened by a provider whose role must have two-step sign-in was never announced to the Registration e-mail address, as `pg_mfa_gate()` ends the request. `pg_signin_opened_mark()` keeps the new account in the session; `pg_signin_opened_notice()` sends the notice from `signin.php`, `mfa.php` or `device_limit.php`, whichever signs it in. A visitor who gives up at the second step and returns in another session is still not announced.
- Cancel or a run-out at the second step: back to the login page the button was on, else to the registration or membership screen (`pg_signin_step_origin()`, [[two-step-sign-in-expiry]]).
- Membership hand-over: a sign-in nobody matched goes to the designed page that carries the membership widget (`pg_signin_membership_page_url()`), else to `membership_entrance.php`. Before, a designed site's visitor was left on the default classic screen, off the design.
- Provider turned off while the visitor was at it: the answer was still taken for the 15 minutes the state lives, and could open an account. `pg_signin_finish()` asks `pg_signin_enabled()` again.

## What read clean?
- A cancelled consent, a repeated or expired answer, no e-mail, an unproven e-mail (a staff address too), a provider turned off while its button was on a cached page, a site in a subfolder.
- Connecting a provider with another address, one held by another account, disconnecting the last one.

Related: docs/memory/core/social-sign-in.md, docs/memory/core/social-sign-in-failure-screen.md
