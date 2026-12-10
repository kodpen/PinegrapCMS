---
name: bug-hunt-areas-oauth-authorize
description: Bug hunt of the OAuth server doors (oauth.php, authorize.php, endpoints.php, 2026-12-10): consent under "Log in as" fixed, look-alike redirect host as #14833; what read clean
---

## Which area was it?
- `oauth.php` (routing, session only for authorize), `includes/oauth/authorize.php` (consent screen), `includes/oauth/endpoints.php` (token, revoke, register, discovery). `server.php`, `rules.php` and `connected_apps.php` were read only: another hunt held them.

## What was fixed?
- An operator signed in as another person through "Log in as" could allow an application on the consent screen and keep a token in that person's name after signing out. Now `access_denied` (`api/api-oauth-consent-log-in-as.md`).

## What became an issue?
- #14833: `pg_oauth_redirect_uri_is_acceptable()` (rules.php) lets raw non-ASCII bytes through, so a registered `https://сlaude.ai/cb` (Cyrillic) shows as claude.ai under "Answer goes to" while the browser sends the code to the punycode domain.

## What read clean?
- PKCE: S256 only, a 43-character challenge on every request, the verifier checked by its RFC 7636 shape.
- Redirects: checked at registration and again at authorize; exact match but the decided loopback rule; nothing sent to an address before client and address are known; state and `iss` on every answer, errors included.
- Codes: one client only, claimed by a conditional UPDATE before issue, a replay ends the connection made from it, expiry, the redirect asked again when it was sent, the resource check.
- Consent: CSRF token on allow and deny, `X-Frame-Options: DENY` and `frame-ancestors 'none'`, no-store, no-referrer, every value escaped, scopes within ceiling ∩ the person's rights, `grant[]` kept to what was asked.
- Token and revoke: client authentication (Basic decoded, a confidential client without secret refused), refresh bound to its client, RFC 6749/7009 error shapes, list-valued fields; registration limits and dangerous schemes; PHP 7.1 syntax.
