---
name: workspace-change-card-names
description: How a change card, its decision, the difference drawer and quick edit name a record whole when it holds a "<" ("Size <M>"): ws_change_name_text(), ws_change_name_value()
---

## How is a record named on a change card?
- `ws_change_record_name()` (`includes/workspace/changes.php`) reads the kind's `names` columns through `ws_change_name_text()`, for every kind: cards, decisions, the record drawer (quick edit), bulk samples, scheduled actions, Undo.
- A name is typed as plain text, so `ws_change_name_text()` leaves "Size <M>" and "Size <b>" whole. Only `short_description` (a product's, a product group's) may hold a text editor's markup, which goes (`pg_product_title_text()`, `commerce/product-name-less-than-sign.md`): it is told by the column.
- It also takes out what a message reads as a tag ("<@user:5>", "<#task:3>"): a decision holds the name in its text, and a name must not mention a person or stand for a record. It repeats until none is left, since taking one out can close another.
- The answer is unescaped: it may hold "<script>" as text. Print it with `h()` or `textContent`.

## And the values on the card?
- `ws_change_show()` shows a field whose column is one of the kind's `names` the same way (`ws_change_name_value()`), so "from → to" holds the name whole. The difference drawer (`ws_assist_diff_text()`, the title and rows of a new product in `ws_assist_rn_diff_html()`) reads it too.
- A plain text that is no name joins by its column under the kind's `plain` key: a product attribute's Label.
- A name is not entity-decoded, "A &amp; B" stays as typed; a `short_description` is.
- Every other text (descriptions, a form's answers, a new record's answers) still goes through `strip_tags()`: they may carry markup.

## How does the card of a store record name it?
- An update's card of a product attribute, a commission or a store setting (tax zone, currency, shipping method) has no tag: `ws_ai_store_name_of()` (`includes/workspace/ai_store_kinds.php`) names it (#18429). Before, `strip_tags()` named "Size <M>" as "Size" and "<M>" as "#9".

## How does a decision name the calendars of a new event?
- By their names, `ws_change_calendar_names()`: a message has no tag for a calendar, and "Calendars: <#:1>" was posted (#18364). The kind `calendar` exists with an empty `tag`, so a place that draws chips asks for the tag, not for the kind.

Tests: `tests/workspace_changes_test.php`, `tests/workspace_ai_store_kinds_test.php`. Related: docs/memory/workspace/workspace-record-changes.md, docs/memory/workspace/channel-gone-person.md
