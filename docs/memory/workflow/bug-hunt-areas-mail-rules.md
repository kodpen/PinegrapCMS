---
name: bug-hunt-areas-mail-rules
description: Bug hunt of the incoming mail rules (mail_rules.php, the Mailboxes card, the ingest call), 2026-12-08: the ı/i subject fold fixed, what read clean, what was left
---

## What was looked at?
- `includes/workspace/mail_rules.php` whole (clean, value, fold, input, match, text, log line, add, delete, run, the card's HTML), the rule part of `mailboxes.save.php`, the rules row of `ws_mail_settings_rows()`, the box drawer's save keeping `rules`, and the `ws_mail_rules_run()` call in `ws_mail_ingest()` (read only). The rules have no JavaScript of their own; their CSS sits in `backend.src.css`. Tests: `tests/workspace_mail_rules_test.php`.

## What was fixed?
- A subject rule kept ı and i apart: "ışık" never fitted the subject "IŞIK", "AYDIN" never fitted "Aydın" (`mb_strtolower()` turns I into i, never ı). `ws_mail_rule_match()` now folds both sides with `ws_fold()`, the Workspace's one Turkish fold (`workspace/workspace-text-fold.md`). The stored words keep their spelling. Test: `test_workspace_mail_rules_subject_folds_the_turkish_i_letters`.

## What read clean?
- Address and domain values (bare or with @, capitals, subdomains, look-alike domains), the 20-rule and 100-character limits, the same condition twice in a box, Delete's `<box id>:<rule id>` value, a person who left the team (shown as "somebody who left the team", passed over at run), the away stand-in, the closed conversation getting no automatic answer, a plain or WhatsApp/SMS box running none, escaping on the card.

## What was left, and why?
- Add rule accepts a person who may not answer in the box's channel; the rule is then passed over at ingest without a word. Routes send a new conversation to different channels, so the channel is not known when the rule is added; refusing would need a decision on what "may answer" means for a routed box.
- A rule that closes a conversation sends no `workspace.mail.closed` announcement and no satisfaction survey, unlike Close by hand (`ws_mail_conversation_set()`). Whether an automatic close should start a survey is product behaviour, so it was left as built.
- Two rules whose words differ only in ı/i ("ışık", "işik") are both accepted; the first in order wins.
