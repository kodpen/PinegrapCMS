---
name: mail-rules-hunt
description: Bug hunt of a support box's incoming mail rules (mail_rules.php and its callers): what was fixed, what read clean, what was left open
---

## What did the hunt fix?
- A rule typed with Caps Lock on a Turkish keyboard ("İNFO@SHOP.TEST", "ŞİRKET.COM.TR") was kept as i + U+0307 and never fitted the sender. `ws_mail_rule_address_fold()` folds it to i on the kept value and on the sender; rules already kept heal when read.
- A domain rule took a pasted link or a port ("https://shop.test/", "shop.test:25"), was drawn as "@https://shop.test/" and never fired. `ws_mail_rule_host_ok()` refuses what is no host name (also the domain of an address rule).
- A rule typed "müşteri.com" never fitted a sender at xn--mteri-kva70e.com, nor the other way round. `xn--` labels are read back to letters on both sides (intl's `idn_to_utf8()`; without intl both stay as written).
- Tests: `tests/workspace_mail_rules_hunt_test.php`.

## What read clean?
- Domain walk: shop.test fits a.shop.test, not notshop.test or shop.test.evil.com; a trailing dot or a leading @ is taken off.
- Subject: Re:/Fwd: prefixes, several or Unicode spaces (no-break, thin, ideographic), Turkish i letters, a whitespace-only value refused. The parser decodes `=?UTF-8?…?=` before the ingest.
- Order and limit: first rule wins; a second rule with the same condition refused whatever its case; at most 20 on add and on hand-written JSON.
- Delete: the rule id must be in the named box's list; a box turned plain keeps its rules unseen.
- Run: a person off the team or not a member of the conversation's place is passed over; an away person's stand-in is checked the same way; a closed conversation gets no automatic answer and no notice (nothing notifies a new conversation after the rules).
- Rights: Add rule and Delete need the Workspace settings right; the settings screen checks the token first. The card escapes every value with `h()` around `lang()`.

## What was left open?
- A person who is not a member of the box's place can be chosen on Add rule; the rule then never gives them anything. The place depends on the box's routes per mail, so Add rule cannot check it.
- Two Add rule saves at the same moment: the later write keeps only its own list, so the earlier rule is lost.
