---
name: api-connected-accounts-redirect-issuer
description: Connected accounts and the redirect's iss parameter (RFC 9207): the issuers and iss_required keys of a provider, the activity log line of a refused issuer, which providers name themselves
module: connect
---

## What does pg_connect_finish() check on the redirect?
- When the redirect carries `iss`, or the provider says `'iss_required' => true`, the value has to match the provider's `issuers` list or `issuer_pattern` (`pg_connect_issuer_matches()`); otherwise the attempt ends with "The connection could not be verified. Please start it again." before the code is traded. One redirect address serves every provider, so this tells them apart (mix-up defence).
- A provider with an empty `issuers` list therefore fails every time once it starts sending `iss`: list its issuer as soon as its metadata names one.

## How is a refused issuer found?
- The refusal writes an activity log line, "connecting a GitHub account failed: the redirect named another issuer (…)", with the clipped `iss` value or "(none)" (`pg_connect_issuer_refused_note()`, #12843). Before that it left no trace.

## Which providers name themselves on the redirect?
- Read from each one's authorization server metadata (`/.well-known/oauth-authorization-server`, `authorization_response_iss_parameter_supported`), checked 2026-12-02:
- GitHub: `https://github.com/login/oauth`, required (`api-connected-accounts-github.md`).
- Etsy: `https://openapi.etsy.com` (from `api.etsy.com`), listed in `pg_etsy_provider()`; not required yet, since no live Etsy connection has shown the parameter.
- eBay and TikTok Shop publish no metadata (404): their lists stay empty; a log line as above is the sign to add one.
- OpenID providers (Google, Microsoft, Apple, Xero, QuickBooks, Paraşüt, Dropbox) already list the issuer of their ID token, which is also the redirect's.
