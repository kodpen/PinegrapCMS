---
name: waf-honest-code-messages
description: waf_honest_mentions(): which messages about code, a path, a map or a pasted mail the firewall lets through in a form field, which stay refused, and the block page hint
---

## Which messages about code pass the firewall?
- `waf_honest_mentions()` in `waf.php` lists, per rule, a mention by what surrounds it; `waf_read_past()` takes it out of the value and the rule reads the rest. The rules' own patterns and scores are unchanged.
- Passing: a sum after a word (`Is 2 and 2 = 4`), `in "Red" or "red" = "dark red"`, `can sleep(8) hours`, a Google Maps or YouTube embed exactly as the service hands it out, a bare `<svg>` or `<iframe>`, `/etc/hosts`, `/etc/my.cnf`, `/var/log/…`, `C:\Windows\System32…`, `cmd.exe`, `../../images/a.png`, a bare command name in backticks, `function () { a(); };`, the Content-Type line of a mail pasted with From, Subject and Date.
- Symptom: a contact form, ticket, review or forum post answered 403 and five of them in ten minutes banned the address.

## What did the mentions cost and win?
- Finding (2026-12-26): of 177 honest sentences the old rules refused 60, the new ones 19. Of 278 attack samples, each put into sentences (words before, after and both, 1 to 30 in a field, 83,400 scans), 13 pass that were refused before: xss-tag 2 (a bare tag), lfi-traverse 1, lfi-windows 3, lfi-unix 3, rce-shell 4 (one bare command name in backticks, four ways); every other rule 0. The 13 are known and accepted (architect, 2026-12-26).
- `test_waf_rules_corpus_attacks_inside_a_sentence_are_counted()` pins the 13 by rule, so a fourteenth turns it red. It sees only the samples it holds: a wider mention brings its own.

## What limits a mention?
- It stands free: a quote, a comment mark, a semicolon or an operator touching it on either side makes it no mention.
- Only a form field's value (`BODY`), never its name, the address, a cookie or a header: there the same text is still refused.
- Most need a sentence around them (`waf_line_is_sentence()`): enough words, no `;|&<>=` or other sign SQL, a shell or markup needs, no command as the line's first word.
- A path straight after a command's name is no mention, also inside a sentence (`waf_command_before_mention()`).
- Between backticks one bare name from a fixed list, with digits after it: no slash, dot, dash, dollar sign, space or argument, nothing glued outside; `whoami`, `uname` and `nc` are not on the list.
- One request has 30 mentions over all its fields (`WAF_MAX_MENTIONS`); past that the rules read the text as it stands, so a body full of them neither slows the scan nor hides a hit.
- Beside any other hit in the same value every mention counts in full, so Low sensitivity loses no pair it refused.
- A percent-encoded value has no honest mention, except the map and video embeds. A pattern that fails keeps the refusal.

## Which honest messages stay refused?
- The text is the same as an attack: `UNION SELECT`, `<script`, `<link rel=stylesheet href=…>`, `onclick="…()"`, a command with arguments in backticks, a ```` ```bash ```` block, `&& python app.py`, `file:///C:/…`, serialized PHP. Do not open these.
- `win.ini` and `boot.ini`, classic probes, in any sentence; `/etc/passwd`, `/etc/shadow`, a `.exe` under System32 and `System32\config` in any sentence.

## How is a new mention added?
- Ask why the attack cannot have this shape (SQL allows no number or call after a plain word; a shell cannot parse `{ a(); }`), add the sentence and its nearest attacks to `tests/waf_rules_corpus_test.php`, and see the attacks refused by the old `waf.php` too.

## What does the block page tell the person?
- After a form post refused for its content, `waf_deny_form_hint()` adds one text to the approved ones: go back in the browser, send code as a picture or a file. It is the same whatever was matched (`waf-block-page-wording.md`).

Related: docs/memory/waf/waf-signature-honest-corpus.md
