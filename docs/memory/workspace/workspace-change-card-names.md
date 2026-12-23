---
name: workspace-change-card-names
description: How a change card, quick edit, bulk change and scheduled action name a record whole when it holds a "<": ws_change_name_text(), and ws_ai_store_name_text() for the plain-text store kinds
---

## How is a record named on a change card?
- `ws_change_record_name()` (`includes/workspace/changes.php`) reads the kind's `names` columns through `ws_change_name_text()`, for every kind: cards, decisions, the record drawer (quick edit), bulk samples, scheduled actions, Undo.
- `ws_change_name_text()`: a text editor's markup goes and any other "<" stays (`pg_product_title_text()`, `commerce/product-name-less-than-sign.md`). Before, `strip_tags()` named "Cable <5 m, red" as "Cable".
- It also takes out what a message reads as a tag ("<@user:5>", "<#task:3>"): a decision holds the name in its text, and a name must not mention a person or stand for a record. It repeats until none is left, since taking one out can close another.
- The answer is unescaped: it may hold "<script>" as text. Print it with `h()` or `textContent`.

## And the values on the card?
- `ws_change_show()` shows a field whose column is one of the kind's `names` the same way (Product Name, a contact's first name, a task's title), so "from → to" holds the name whole.
- Every other text (descriptions, a form's answers) still goes through `strip_tags()`: they may carry markup.

## How does the card of a store record name it?
- An update's card of a product attribute, a commission or a store setting (tax zone, currency, shipping method) has no tag: `ws_ai_store_name_of()` (`includes/workspace/ai_store_kinds.php`) names it (#18429). Before, `strip_tags()` named "Size <M>" as "Size" and "<M>" as "#9".
- All of these names are stored as plain text, never by a text editor, so `ws_ai_store_name_text()` takes out message tags only: "Size <b>" stays whole, which `ws_change_name_text()` would cut.

## Which name still loses a part?
- A store name that reads as editor markup ("Size <b>") in the decision, on the card of a deletion and in "from → to": those go through `ws_change_name_text()`.
- A field that is not a name, such as a product attribute's Label: `ws_change_show()` strips it as a description.

Tests: `tests/workspace_changes_test.php`, `tests/workspace_ai_store_kinds_test.php`. Related: docs/memory/workspace/workspace-record-changes.md, docs/memory/workspace/channel-gone-person.md
