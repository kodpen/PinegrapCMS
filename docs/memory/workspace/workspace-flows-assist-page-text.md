---
name: workspace-flows-assist-page-text
description: Page text and review date areas of the assistant box: kinds page_text, review_date, record_review_date, tool propose_page_text and its refusals, the drawer's tab, note and date line, undo
---

## Where is it?
- `includes/workspace/assist_page_text.php` (prefix `ws_assist_pt_`) and `assist_review.php` (`ws_assist_rd_`), loaded by `assist_areas.php`; tests `tests/workspace_flow_assist_page_text_test.php`. Pictures `diff-page`, `sources`.

## How is a page's text a change?
- Kind `page_text` (tag `page`, table `page`), field `words`, value kind `words`: an object "<node id>:<field>" => text (at most `WS_ASSIST_PT_TEXTS_MAX` 100 texts, 20,000 characters each). The record's `__words` are every text replace_text reads (`ws_assist_pt_words()`: `pg_tr_node_fields()`, no `<pg-keep>` part, no bound text, no `_cond:` value), as stored, markup included.
- A change keeps only the texts it alters, before and after (`ws_assist_pt_pair()` in `ws_changes_input()`); the stale check reads the page at those keys only (`ws_assist_pt_now()`), so an edit elsewhere on the page does not block it.
- Only words: `ws_assist_pt_keeps()` refuses a text whose tags (with attributes, in order) or `{var:N}` values differ, whoever proposes it (`ws_change_check()`). A page that is not a design page is refused with `pg_design_ai_page_problem_text()`.

## How is it written and undone?
- `ws_change_write_page_text()` sets the texts in the tree, validates it (`_validate_and_clean_tree_json()`) and saves through `pg_design_ai_write_page()`: a revision of source `ai`, refused while the page is open in the Page Design Studio.
- Undo is the field undo (`ws_agent_undo_reverse()`): the old texts go back. The editor's History also has the revision.
- Who: a full designer (`pg_design_ai_user_may()`, roles 0-1), as for applying a design proposal.

## What does the assistant call?
- `propose_page_text` {page, words [{find, replace}], reason, rule}, at most `WS_ASSIST_PT_PAIRS_MAX` 20 pairs. `ws_assist_pt_tool_args()` lays the pairs on the page in order with replace_text's search (`pg_design_ai_find_pattern()`, letters as written, a space finds any white space) and hands propose_change the texts.
- Refused to the assistant, naming `words[N]`: not found, found more than once ("found N times. Give more of the words around it"), find equal to replace, empty, over 1,000 characters, pairs that change nothing in the end.
- A pair leaving a text with no words is refused ("this would take away a whole text of the page"), as the change would lose it (#14439).

## How are review dates a change?
- Kinds `review_date` (page) and `record_review_date` (collection record, right `forms`), field `review_on` (`date`, record column `__review_on` from `content_review`, '' for none). Offered only with the table (`ws_assist_rd_types_offered()`).
- Written with `pg_content_review_save()`, the item's person and interval kept; '' clears the date. Refused for an item Content review does not count, or whose kept person may no longer edit it (`ws_assist_rd_problem()`). Who: roles 0-2, as on Content review. Undo puts the old date back.
- The list filter is the existing `review_due` ("Review date has come", `workspace-flows-assist-list.md`).

## What do the card and the drawer show?
- Items and card rows stand under the page or record (`ws_assist_pt_item_kinds()` in `ws_assist_item_type()`).
- Drawer, page text: one tab "Page text · N changes", the texts a paragraph each, markup dropped; the note "Note: Only the text changes; design, images and links stay as they are."; no Edit.
- A review date: tab "Review date" and the line "Review date: <old> → <new>", the new date marked. A page text drawer shows the same line when the job proposes a date for that page.
- The foot's link reads "Open the page" for every page kind, else "Open the record".
- Areas `page_text` (narrowed to a folder) and `review_dates` are ready; a box saved before AB8 gets `page_text` at propose with page_info, records and translations, so it still reads as "Content editor".
