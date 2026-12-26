---
name: product-name-label
description: In the panel a product's short_description is "Product Name" (Turkish "Ürün Adı"), the first box of the product screen before "Product ID / SKU"; which screens say it, what stays "Short Description"
---

## What is a product's short_description called in the panel?
- "Product Name" (`lang('Product Name')`, Turkish "Ürün Adı"). It is the name customers see in the catalogue, the cart and the order; "Product ID / SKU" (`products.name`) is the merchant's code and stays the required box.
- Owner (2026-12-01): decided in `workflow/decisions-made-product-135.md`; PR for plan step PN1 of `product-name-field`.
- Before: the box was "Short Description", second after the SKU, and a first-time merchant did not find where the name goes.

## Where does the product screen show it?
- `product_builder.php`, card "Name and price": the Product Name box first (with the AI write button, `pg_ai_write_target_label('product_short')`), then "Product ID / SKU".
- The preview's bold line is the Product Name (`#pg_pb_wf_short`), the SKU the grey line under it. "Still empty" (`product_builder.js`) lists Product Name before Product ID / SKU.
- The preview's picks under "On the product page" carry an attribute's label, the title shoppers read (`data-attr-title`, `pg_product_attribute_title()`), its name without one (bug #20985). The attribute's card, the SKU tokens and the price rules keep the name (`data-attr-name`), the panel's own.
- Variant matrix column and cell label "Product Name"; the variant group's template is "Product Name Template".
- The quick edit column (`pg_pb_quick_edit_columns()`) and its history note "product name changed".

## Which other screens say it?
- Products list (`pg_product_list_labels()`), the variant set list, Duplicate Products (column, sort and the Duplicate Options note), the two barcode inventory screens, Find and Replace's products table.
- The Workspace: a product's change card, record drawer, new product drawer and bulk card, and what the assistants are told (`workspace/assistant-product-guide.md`).
- Catalog Manager (`view_folders.php`): `L.product_name` for a product's preview row and the "Edit here" menu and box; a product group's preview row keeps `L.short_description`.

## What stays "Short Description"?
- A product group's, a page's and a calendar event's field; printed orders, e-mails, template variables, the CSV import heading `Short Description`.
- Nothing stored or in the API changes. The create route's (`POST /products`) `short_description` parameter says it is the name customers see and `name` is the SKU; the MCP tools take the text from the schema (`commerce/api-product-name-and-dimensions.md`); the update tool is at its size budget (`tests/mcp_tool_budget_test.php`).
- Test: `tests/product_name_label_test.php`.
