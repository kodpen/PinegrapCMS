---
name: api-device-who-may-sign-in
description: Which accounts may hold a team devices session or an OAuth connection: roles 0 to 2, and a user (role 3) with a right of the panel or a folder they may edit; where it is asked
---

## Who may hold a team devices session or an OAuth connection?
- Roles 0 to 2, and a user (role 3) with a right of the panel or at least one folder they may edit. Everyone else, a site member, gets 403.
- The site information, the own account and the content review pair are no such right: every user may delegate them. The folder counts because it makes a user the possible person of a content review item (`pg_content_review_person_may_edit()`, `api-content-review.md`).

## Where is it decided?
- `api_device_account_has_rights()` (`includes/api/devices.php`); the rule is the pure `api_device_rights_suffice()`. The folders are read last, only for a user with nothing else, once a request. `api_owner_scopes()` is not narrowed.
- One function for every door: sign-in, pairing, refresh, the consent screen and the OAuth token endpoint, and every call with a token. A right taken away ends the use of a token at its next call; no row is swept.

## Tests?
- `tests/api_devices_test.php`.

Related: docs/memory/api/api-device-sessions.md
