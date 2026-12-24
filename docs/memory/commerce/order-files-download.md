---
name: order-files-download
description: How a customer's files of an order download: name from order number and field, one zip from View Order, the customer's own file name, why an order and its form record are not linked
module: order_files
---

## Under which name does an order's file download?
- "1042 – Front.pdf": the order's number and the field's name as View Order prints it, in the letters of every script (#20282). `get_file.php` sends it as `filename*=UTF-8''…` beside an ASCII `filename` (`pg_http_content_disposition()`, a dash becomes "-", any other letter "_"). The stored name and the address stay. Symptom before: a Japanese name came down as `file.pdf`, a second logo as `logo[1].pdf`.
- Several files of one field are numbered through the whole order (another line, another piece); a file deleted since keeps its number, so a name never moves to another file. Capitals and extension make no other name (`pg_order_files_named()`, pure).
- A cart's file has no order number and keeps its stored name.
- `pg_order_file_download_name()` runs inside `get_file.php`, which has no `functions.php`: what it calls stays plain PHP.

## How does the shop take every file at once?
- "Download files (n)" in View Order's toolbar opens `order_files.php?id=`: one zip, a folder a line ("1 – Business cards"; the line's place as View Order lists them).
- Drawn for a placed order with at least one file still in Files, and only with `ZipArchive` on the server.
- Door: `validate_ecommerce_access()`, then each file through `pg_pfu_access_verdict()` as `get_file.php` asks. An ERP document, a file moved into a Workspace channel's or note's folder and a file that is no upload go by other rules there, so the zip leaves them out (`pg_order_file_by_order()`).
- A file left out, or gone, is named in one line of a text file in the zip; when none is left the page says so.
- Files are stored, not compressed: 600 MB took under two seconds and no memory. The session is closed first. The temporary file lies in `data/temp`, is unlinked as soon as it is open for sending, and by a shutdown function when the reader leaves while it is made.

## Where is the name the customer's file had?
- `files.name` and the answer's text hold the stored name only. `pg_pfu_place()` writes the name it was sent with into `files.description`, when it says more than the stored one (`pg_pfu_name_given()`); View Order shows it in grey under the link ("The customer's file: …"), no print, page or e-mail does. Files uploaded before #20282 have none. Someone who edits the file's description in Files changes that line.
- It is read by nobody who may open neither order nor file: the public lists, galleries and the API leave attachments out, the site search indexes no attachment's description (`pg_search_index_file_description_sql()`), and Files shows it only with the commerce right (`pg_order_file_description()`). It goes with the file's row when the person is erased.

## Do an order and the form record it made name each other?
- No: nothing stores it. `forms.order_id` is the order that pays the form's fee (`designer/custom-form-payment.md`), and putting the maker there would show "Unpaid" and announce `form.paid`; `form_data.order_id` on the record's answers would print them as the order's own form and delete them with it; the audit trail is pruned. It needs a column of its own, which is a schema decision.

Tests: `tests/order_files_test.php`.

Related: docs/memory/commerce/product-form-uploads.md, docs/memory/commerce/product-form-upload-order-readers.md, docs/memory/commerce/print-shop-files-hunt.md
