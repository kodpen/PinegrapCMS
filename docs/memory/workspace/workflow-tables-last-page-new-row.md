---
name: workflow-tables-last-page-new-row
description: Data table screen: a page past the last row (its last card or row deleted) shows the last page that has rows; "New row" takes out the day a Calendar "+" wrote, a chosen date stays (#17857, #17858)
---

## What does a page past the last row show?
- The last page that has rows, in the Gallery, the filtered Table view and the plain Table view. Before, deleting the last card of the last page came back to "No row yet" with no "First page" button, as if the rows were gone (#17857).
- `workspace_wtables.php` steps the offset back itself (`$offset_with_rows`) before the page is cut and before `$page_qs` is made, so links and the next save carry the stepped place. The plain view pages by `after`/`after_id`: an empty page there reads the rows once and starts after the row that ends the page before.
- Not in `ws_wtable_query_page()`: the API, the page bridge and the site's Data widget page with it and must answer an empty page past the end.

## Which day does "New row" open on in the Calendar?
- None. The page script remembers the value a day's "+" wrote (`plusDay`); "New row" empties the field when it still holds exactly that value, with `input` and `change` so the picker follows. A date the person chose stays (#17858).
- A "+" opened as a link (`&new=YYYY-MM-DD`, another tab) has its day from the server and is treated the same; the values of a refused save are not.

## What pins it?
- `tests/workspace_wtable_last_page_new_row_test.php` (the script part runs in Node).
