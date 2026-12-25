---
name: account-speaks-for-proven-address
description: An account speaks for an e-mail address only once the address is proven: which doors ask pg_proven_email_address() before they treat an account as the owner of its address
module: auth, privacy_request_form, support_requests
---

## When does an account count as the owner of its address?
- An account speaks for an address only once the address is proven. `pg_proven_email_address($user_id, $email)` (`includes/authentication.php`) is the one question to ask; '' matches nothing. What the column holds and who writes it: [[account-email-proven]].

Related: [[account-email-proven]], [[submitter-email-access]], [[privacy-request-form]]
