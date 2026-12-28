---
name: decisions-made-waf-3
description: Decisions list, firewall part 3 (2026-12-28): an application's own limit above the site's, an HTML entity in the shell-command rule, a form sent to a flow's web address with its key
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the firewall parts before are `decisions-made-waf.md` and `decisions-made-waf-2.md`. The generated `DECISIONS.md` lists every part's entries.

## Does an application's own "Requests per minute" hold above the site's limit? (architect, 2026-12-28, #22632)
- No: the site's All Requests limit is counted first, at the router, before any key is known. Where it is counted is the owner's decision of 2026-10-27 and stays (`decisions-made-waf.md`).
- The application's drawer says, when its number is above the site's limit, which limit holds and where it is changed. Nothing else changes.

## How does the shell-command rule read an HTML entity? (architect, 2026-12-28, #22633)
- For `rce-shell` alone a well-formed entity, decoded once, is read as the character it stands for: the semicolon that ends it is no separator. An entity that stands for a separator is one, and an entity that is not well formed keeps its semicolon.
- Why: rich text a visitor sends writes an ampersand as an entity, so an honest sentence was refused and counted towards a ban.
- The corpus holds it on both sides (`waf/waf-signature-honest-corpus.md`); no other rule changes.

## Is a form sent to a flow's web address scanned? (architect, 2026-12-28, #22634)
- A form that carries that flow's own valid key is left out of the content scan, as a form whose provider signature verifies is (`waf/waf-signed-form.md`). The form alone: the query string, the cookies and the headers are scanned.
- Only a key that verifies opens it, for a flow that takes requests now. Over 64 KB, with a field that is a list, or without a valid key the form is scanned, refused and counted as any form; a wrong key is an offence. Limits, bans and sizes are untouched.
- Why: an outside service passes a customer's own words on, which could refuse the form and count against the service's address. A raw JSON body to the same address was never scanned, so the key's holder gains nothing.

Related: docs/memory/waf/waf-signed-form.md, docs/memory/waf/waf-signature-honest-corpus.md, docs/memory/workflow/decisions-made-waf-2.md
