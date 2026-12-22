---
name: request-inspection-hunt
description: Firewall request inspection hunt: Indonesian phones, "Location:" in a message, word lists, a weak word counted twice, address suggestions, token pages; what read clean and was left
---

## What was fixed?
- A browser set to Indonesian or Romansh was refused on every page: `; id;` in its user agent read as a command. `waf_user_agent_scanned()` leaves that field out, only as the bare language inside the parentheses; other fields still count.
- A message with "Location: Ankara" on a line of its own was refused: a text area's line break plus that word is a forged header elsewhere. `proto-crlf-location` holds that form and skips BODY; `Set-Cookie`, `Content-Type`, `Content-Length` still count there.
- "php | python | ruby", "elmas; ruby; safir", "; id 99812", "; cp 28013 madrid" were refused as shell commands; "; delete from your mailing list", "; insert into slot B", "Baby Sleep (0-3 months)" as SQL; a search for "JavaScript: The Good Parts" as a script address. The rules' shapes: `waf-signature-honest-corpus.md`.
- A search with one ambiguous word ("behaviour:") was refused, the same word in a form was not: parameter, address and referrer each added the score. An ambiguous rule now counts once a request (`waf-score-calibration-and-bot-order.md`).
- Typing an address at checkout spent the sensitive allowance the order is sent with: `address_suggest.php` has its own limit (`commerce/address-autocomplete.md`) and is no longer counted there, nor on the open-request cap.
- `workspace_approval.php`, `erp_accountant_download.php`, `subscription_card.php`, `confirm_subscription.php` and `confirm_email_address.php` open by a token in their address and had no limit but the global one: now in `waf_sensitive_scripts()`.
- Tests: `tests/waf_rule_matching_test.php` scans whole requests (`waf_scan_request()`), `tests/waf_rules_corpus_test.php` single values.

## Which token pages stay off the sensitive list?
- `tickets.php`, `booking_manage.php`, `certificate.php`, `track_shipment.php` and `get_account_document.php` count opens on a limit of their own. A new page whose address is the credential gets one or the other.

## What read clean?
- `waf_run()`: the latches, the list gate, a remembered sign-in known before the init pass, no exit from the try/catch but `waf_deny()`; a config, list or counter query that fails lets the request pass.
- The switches: attack tools, bot verification, signature scan, rate limits, automatic bans, sensitivity; the limits' lower bounds at save (no zero that would read as "no limit" but Open at Once).
- `waf_collect_targets()`: a cap per source, keys read too, the rewrite header on IIS; webhooks read their raw body, which the scan never sees, but `sms_webhook.php` for Twilio (below).
- `waf_classify_bot()` order, the in-app browsers, the exempt paths by running script.

## What was left?
- Still refused, too close to an attack's own form to tell apart: `system ("CRM")`, "< math", "(2 and 2 = 4)", "union (select", `Content-Type:` on a line of a message.
- An incoming Twilio text message arrives as a form, so the scan judges a customer's words on Twilio's address (#17723).
- `xss-handler` names only part of the browser's events (#17724).
- The scan spares any signed-in session, a member's too (`form-submission-checks.md`).

Related: docs/memory/waf/waf-signature-honest-corpus.md, docs/memory/waf/waf-score-calibration-and-bot-order.md
