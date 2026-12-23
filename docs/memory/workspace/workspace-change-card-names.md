---
name: workspace-change-card-names
description: How a change card, quick edit, bulk change and scheduled action name a record: ws_change_name_text() keeps a "<" ("Cable <5 m, red"), drops editor markup and message tags; what still uses strip_tags()
---

## How is a record named on a change card?
- `ws_change_record_name()` (`includes/workspace/changes.php`) reads the kind's `names` columns through `ws_change_name_text()`, for every kind: cards, decisions, the record drawer (quick edit), bulk samples, scheduled actions, Undo.
- `ws_change_name_text()`: a text editor's markup goes and any other "<" stays (`pg_product_title_text()`, `commerce/product-name-less-than-sign.md`). Before, `strip_tags()` named "Cable <5 m, red" as "Cable".
- It also takes out what a message reads as a tag ("<@user:5>", "<#task:3>"): a decision holds the name in its text, and a name must not mention a person or stand for a record. It repeats until none is left, since taking one out can close another.
- The answer is unescaped: it may hold "<script>" as text. Print it with `h()` or `textContent`.

## And the values on the card?
- `ws_change_show()` shows a field whose column is one of the kind's `names` the same way (Product Name, a contact's first name, a task's title), so "from → to" holds the name whole.
- Every other text (descriptions, a form's answers) still goes through `strip_tags()`: they may carry markup.

## Which name still loses its "<"?
- `ws_ai_store_name_of()` (`includes/workspace/ai_store_kinds.php`): an update's card of a product attribute, a commission or a store setting such as a tax zone.

Tests: `tests/workspace_changes_test.php`. Related: docs/memory/workspace/workspace-record-changes.md, docs/memory/workspace/channel-gone-person.md
