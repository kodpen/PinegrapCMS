---
name: page-delete-names-flows
description: The question before a page is binned or deleted names the live flows that mail it (#21133): Edit Page, Pages list, File Manager, Empty Recycle Bin, the Site API's dry_run; which flows
module: page_bulk
---

## What does the question say?
- "Live flows send this page as an e-mail: … Once it is deleted for good, that e-mail is no longer sent." after the usual sentence; nothing when no live flow sends it. Five names, the rest counted.
- From the Recycle Bin the page is still sent (`commerce/flow-mails-the-customer.md`), so the sentence speaks of the delete for good.

## Where is it asked?
- Edit Page's Delete: written into the button as the screen is drawn.
- The Pages list's Delete Selected: `data-confirm-ask="delete_question"`; `edit_pages.php` answers for the selection before it changes anything. An empty answer leaves the button's own question.
- The File Manager's delete windows, to the Recycle Bin and for good: `explorer_delete_check` answers `mail_flows`, for one folder with the rest of its answer (`openDeleteFolderModal()`), for a selection (`items`) alone (`askMailFlows()`). A folder counts with every page below it.
- One page alone still goes to the bin there without a question when no live flow sends it; when one does, the selection's window opens, with the typed word as for any page (`ui/explorer-bin-confirm-word.md`). When the server cannot answer, nothing is deleted.

- "Empty Recycle Bin": the browser's question names, under the number of items, the flows that send a page the emptying would delete: "Live flows send pages in the Recycle Bin as an e-mail: … Once the bin is emptied, those e-mails are no longer sent." `explorer_delete_check` with `all` answers it (`pg_explorer_bin_mail_flows()`): the binned pages and those in binned folders; a page whose bin record is stale is left out, as the emptying leaves it alone.
- `DELETE /pages/{id}` and `POST /pages/{id}/delete` of the Site API say it in the `dry_run` answer alone, to the bin and `permanent`: `detail.mail_flows` with `count` and `names` (the first five, `PG_PAGE_MAIL_FLOWS_NAMED`). The names come only to a key that holds `workspace:read`, the scope that lists flows; the count comes to every key. Flows the key's owner may not open are not counted. The delete itself is not held back.

## How many queries?
- One for the pages of the selection and one for the live flows, however many pages (`pg_explorer_delete_mail_flows()`); the folder rights of a basic user are read once a request. Only pages whose folder the person may edit are asked about. A selection of files alone asks nothing.

## Which flows?
- `pg_explorer_page_mail_flows()` (`includes/explorer/handle_page_usage.php`): live, a Send an e-mail box of the published graph holds the page's id, and the person may open the flow (`ws_flow_access()`), as "Where used" lists them. A flow the person may not open is not named.
- The Workspace's files are loaded only when a flow sends the page, so Edit Page stays light.

## What is not asked?
- The page's other uses: "Where used" lists them.
- Bundles: removing a page or deleting the bundle deletes no page, the draft stays in Drafts.
- "Redo" of a move to the bin in the File Manager repeats it without a question.

Tests: `tests/explorer_page_usage_places_test.php`, `tests/explorer_delete_mail_flows_test.php`, `tests/api_page_delete_mail_flows_test.php`.
