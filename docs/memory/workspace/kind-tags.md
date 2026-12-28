---
name: kind-tags
description: A tag of a change's kind (<#product_attribute:5>) said in words, and an assistant's tag written with &lt; or without its brackets read as a tag: where, whose names, what a new kind needs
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

## What of a tag the assistant wrote a little differently?
- `&lt;#product:203&gt;` and `#product:204` (often in round brackets) are read as the tag by `ws_loose_tags_read()`, which `ws_answer_tags_said()` calls, so a channel, a talk, a note, a task, a proposal's reason and a job take it alike (#22395). A person's own message is not read so.
- The texts of a proposed change are read by it too: [[plain-field-markup]].
- Where a name the asker may read stands right before or after such a tag, the tag goes with its empty brackets. A tag written right stays beside its name in an answer, as it is a link; a flow job's words drop it there too (`$all`).
- Only a type of `ws_tag_type_keys()` before a number, with its own sign (@ for a person, # for a record). A colour, a hashtag, code, an address and a link's address stay.
- A person's tag read so mentions them, as one written right does.

## What does a new kind need?
- A `label`, and a `tag` only when that type is drawn. `tests/workspace_answer_shows_test.php` walks every kind and every tag written in the code. PR #18954.

Related: docs/memory/workspace/message-reference-tag.md, docs/memory/workspace/workspace-change-names.md
