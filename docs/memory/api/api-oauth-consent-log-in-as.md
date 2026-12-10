---
name: api-oauth-consent-log-in-as
description: The OAuth consent screen refuses a connection while an operator is signed in as another person through "Log in as" (bug hunt 2026-12-10), as device pairing does
---

## May an operator connect an application while signed in as somebody else?
- No. On the consent screen (`oauth.php/authorize`) a session with `logged_in_as_different_user` gets `access_denied` back at the client, "An application cannot be connected while signed in as another user." (`pg_oauth_authorize_account_refusal()`, `includes/oauth/authorize.php`, pure, tested in `tests/oauth_test.php`).
- Why: a connection is a refresh token that outlives the session. Made from a "Log in as" session it left the operator a token in the other person's name that the person never agreed to, and kept working after the operator signed out. Device pairing refused the same for the same reason (`api_pairing_refusal()`, `api-device-pairing.md`); the consent screen did not until this hunt.

## What else does that check refuse?
- An account with no right an application could use (`api_device_account_has_rights()`): `access_denied`, "This account cannot connect applications.", as before.
