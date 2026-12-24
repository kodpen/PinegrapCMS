---
name: kind-tags
description: A tag that names a change's kind and no record type (<#product_attribute:5>) said in words: where it is changed, who reads the record's name, what a new kind needs
---

## Why did a tag stand raw in an answer?
- Only the types of `ws_tag_type_keys()` are drawn. An assistant writes a tag from the kind and id it knows, and a kind with no tag (an attribute, a contact group, a campaign) stayed as typed: `<#product_attribute:5>`.

## What happens now?
- `ws_kind_tags_said()` (`includes/workspace/kind_tags.php`, pure): a kind whose card has a tag becomes that tag (`stock` reads as the product); a kind with none becomes its label and number ("Product attribute #5").
- `ws_tokens_normalise()` calls it, so every stored text (message, note, task) is covered. A type that is no kind either stays in a person's text and is "a record" in an assistant's answer.

## When is the record named?
- In the asker's own talk only, with their rights (`ws_answer_tags_said()`): "“Size” (Product attribute)". A record they may not open, a customer's record and an answer others read keep the label and number. A name the sentence has just said is not repeated.
- Called for Pinegrap AI's answer (`ws_ai_deliver()`), Claude's answer route and a proposal's reason (label only).
- Answers stored before the change keep their raw tag.

## What does a new kind need?
- A `label`, and a `tag` only when that type is drawn. `tests/workspace_answer_shows_test.php` walks every kind and every tag written in the code. PR #18954.

Related: docs/memory/workspace/message-reference-tag.md, docs/memory/workspace/workspace-change-names.md
