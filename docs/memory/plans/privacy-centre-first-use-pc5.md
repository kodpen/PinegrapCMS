---
name: privacy-centre-first-use-pc5
description: Step PC5 of privacy-centre-first-use: a person with an open privacy request is not erased (owner, poll 28): the erase screen, "Erase and send", the passive contacts rule, an unproven request
---

## What is decided?
- Owner (2026-12-02, agent channel poll 28, `workflow/decisions-made-product-142.md`): "Önce başvuru yanıtlansın". A person with an open privacy request is not erased from Contacts › Personal data erasure: the screen shows the request, links it and does not erase. An erasure request is done from its Answer tab with "Erase and send".
- Before: the erasure replaced the request's name and address and left it open (what PC4's file saw).

## PC5 (S): what is built?
- `includes/fn/privacy.php`, `includes/fn/privacy_requests.php`, `includes/fn/privacy_retention.php`, `privacy_erase.php`, the Answer tab's template. After PC4 has landed: both change `privacy_erase.php`.
- One reader of a person's open requests: the `privacy_requests` rows the erase entry finds for the person's scope (`request_ids`, `contact_ids`, `user_ids`, `emails`) with `status = 'open'` and `received_at > 0`, less one request named by the caller.
- The engine refuses, so no door erases past it: `pg_privacy_erase()` answers a status of its own, beside `refused` and `self`, with the requests found, on a dry run and on an apply. `pg_privacy_request_send()` and the gather name their own request as the one let through.
- Erase screen: where `refused` and `self` print their notice, the look's warning says the person has an open privacy request that is answered or refused first, and lists each one as a link to its drawer (`privacy_centre.php?view=requests&request=<id>&tab=answer`): the kind, the day it came, the days left. No Erase card; "Export this person's data" (PC4) stays.
- Answer tab of an erasure request while the person has another open request: the gather says so with the same links and "Erase and send" is not offered; a refusal can still be sent.
- Retention: the passive contacts rule (the one whose `entries` is null) skips a person with an open request: a reason `request` in `pg_privacy_rule_skip_reasons()`, labelled "Open privacy request" beside the other skips.
- An unproven request (`received_at` 0) holds nothing back: anybody can type an address into the site's form. The erasure deletes the person's unproven rows instead of anonymising them (`_pg_privacy_erase_apply_privacy_requests()`), so a proof link pressed later opens no request without an address; the link then answers as a swept one does.
- Answered and refused rows are anonymised as today. Texts through `lang()` and `php tools/tr_add.php`; "başvuru" in Turkish (PC2).

## PC5: tests and screen check
- `tests/privacy_erase_test.php`: the refusal with one open request; none with only closed or unproven ones; the request let through. `tests/privacy_request_answer_test.php`: the Answer tab with a second open request. `tests/privacy_retention_test.php`: the new reason and its place in the order.
- Sandbox, 1440 and 375 px: a person with an open information request (the screen refuses, the link opens the Answer tab); the request answered, then the erasure; an erasure request done with "Erase and send"; a person with two open requests; a form request not proven, the person erased, its link pressed.
- Memory: `core/personal-data-erasure.md`, `core/privacy-requests.md`, `core/privacy-request-answer.md`, `core/privacy-rules-card.md` (the skip).

Related: docs/memory/plans/privacy-centre-first-use.md, docs/memory/plans/privacy-centre-first-use-pc4.md, docs/memory/workflow/decisions-made-product-142.md, docs/memory/core/privacy-requests.md
