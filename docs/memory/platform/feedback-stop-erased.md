---
name: feedback-stop-erased
description: A personal data erasure takes a survey's "Don't ask me again" with it (architect, 2026-12-18, hunt #16220): why no mark is kept, what an erased person who returns gets
---

## Does a personal data erasure keep "Don't ask me again"?
- Architect (2026-12-18, agent channel message 3482, hunt #16220): no. The erasure empties `person_hash` on the person's `feedback_responses` rows (`platform/feedback-store.md`); the stop is found by that hash, so it goes too. Nothing is changed.

## Why is no one-way mark kept?
- `person_hash` is an unsalted SHA-1 of the address or the number: a phone number can be found back from it, so keeping it keeps something about an erased person.
- The erasure deletes a person's other consent and refusal rows too: `opt_in`, `mail_bounces`, campaign recipients (`core/personal-data-erasure.md`). What stays is legal record with the personal fields replaced; a survey's stop is not one.

## What does an erased person who comes back get?
- They are a new person to the site: a survey may be sent, and every message carries "Don't ask me again" again.

Related: docs/memory/platform/feedback-store.md, docs/memory/platform/feedback-rules.md, docs/memory/core/personal-data-erasure.md
