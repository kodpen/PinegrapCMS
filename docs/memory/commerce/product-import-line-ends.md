---
name: product-import-line-ends
description: Import Products and a file whose line ends alone differ (CRLF against LF, #23236): such a cell takes the stored text, so the product counts as "already held what the file says" and is not stamped
module: ecommerce
---

## When does Import Products count a product as updated?
- When the row's UPDATE changed a column, or stock, shelves, market prices, form values or pictures beside it changed. Only then is the product stamped with the importer and the date.

## What of a file saved with other line ends?
- A spreadsheet or a text editor turns CRLF into LF, or back. A cell that differs from the stored text in line ends alone is written as the stored text, so it changes nothing.
- Before, all products with a text of several lines were counted as updated and stamped, though nothing had changed.
