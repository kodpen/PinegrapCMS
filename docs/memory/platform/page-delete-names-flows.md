---
name: page-delete-names-flows
description: The question before a page is binned or deleted names the live flows that send it as an e-mail (#21133): Edit Page, the Pages list's Delete Selected, which flows, what the File Manager does not ask
module: page_bulk
---

## What does the question say?
- "Live flows send this page as an e-mail: … Once it is deleted for good, that e-mail is no longer sent." after the usual sentence; nothing when no live flow sends it. Five names, the rest counted.
- From the Recycle Bin the page is still sent (`commerce/flow-mails-the-customer.md`), so the sentence speaks of the delete for good.

## Where is it asked?
- Edit Page's Delete: written into the button as the screen is drawn.
- The Pages list's Delete Selected: `data-confirm-ask="delete_question"`; `edit_pages.php` answers for the selection before it changes anything. An empty answer leaves the button's own question.

## Which flows?
- `pg_explorer_page_mail_flows()` (`includes/explorer/handle_page_usage.php`): live, a Send an e-mail box of the published graph holds the page's id, and the person may open the flow (`ws_flow_access()`), as "Where used" lists them. A flow the person may not open is not named.
- The Workspace's files are loaded only when a flow sends the page, so Edit Page stays light.

## What is not asked?
- The page's other uses: "Where used" lists them.
- The File Manager: one page goes to the bin there without any question, several ask in a window that names no flow.

Tests: `tests/explorer_page_usage_places_test.php`.
