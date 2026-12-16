---
name: assistant-reach-settings
description: Plan assistant-reach, step AR3: site settings as a proposal kind (setting): which fields may be on the list and which never, who is offered one, who applies, the card
---

## What is it?
- A new kind `setting` in `ws_change_types()`: one named field of the site's settings a change, proposed in a talk and applied by a person.
- It is not a write route: no application's key and no OAuth connection may propose one (refused as the kind `user` is, `ws_proposal_closed_change()`), so `api/api-settings-no-endpoint.md` holds as written.

## Which fields may be on the list? (architect, 2026-12-16)
- Only fields named one by one in the catalogue, each with its label as the Site Settings screen shows it, its card and its limit. A field not on the list does not exist for an assistant: it is neither read nor proposed.
- May be: what a site's owner would let an editor change. The site's name and contact lines, the defaults of titles and descriptions, sitemap and search switches, the texts shown to visitors, date and number formats, the switches of modules' visitor-facing parts.
- Never: a key, password, token or any sealed value; the mail server; the firewall, rate limits, IP lists and security headers; sign-in, two-step and password rules; roles and permissions; Application Access; updates, backups and file integrity; payment and marketplace accounts; currency, tax and price rules; the site's address, language list and anything whose change needs files moved or a migration.
- First act of the step: the worker sends the architect the list (field, label, card, why it is safe) and builds after the answer. A doubt leaves the field out.

## Who is offered one, and who applies?
- Proposed only in the talk of a person who may open Site Settings; applied only by such a person. The value before is read for the card under that person's rights.
- Risk tier 3 (`workspace/agent-risk-tiers.md`): it always asks. Never applied under a job's leave, by a flow, a scheduled action or a bulk change.
- Applied through the save function of the card the field belongs to, so the screen's checks hold; where a card has none that can be called for one field, the field stays off the list.
- The Site Log's and the audit trail's line names the field and says it was changed on the assistant's proposal.

## How is the card put together?
- The record kind's icon is the settings gear; head "Site Settings · <card's label>"; a row a field: label, value before struck, arrow, value after, as a record's card draws them. A long text is cut as a record's is, with Compare.
- Foot as a record's card: "Apply", "Compare", "Dismiss". Under the rows a quiet line: "Changes the whole site.".
- Applied: "Applied · 11:33", no Undo. AT15's "Apply all" does not count these cards: each is applied by itself.

## What must not be skipped?
- `tests/workspace_change_limits_test.php` holds for the new kind; tests of the list (a field off it refused, a sealed value never read), of who may propose and apply, red first.
- No table, no column: a schema need stops the step and is asked.

## Screen check?
- A proposal of two fields in the panel's talk, applied; the refusal for a person without the right; dark and light, 360 px.

Related: docs/memory/plans/assistant-reach.md, docs/memory/api/api-settings-no-endpoint.md
