---
name: assistant-product-guide
description: What Pinegrap AI and Claude are told of a product change: Product Name and Product ID / SKU, where pictures come from, the choice offered when none is named, the shapes of its fields (AP1)
module: product_parts
---

## What was wrong?
- Asked for ten sample products, Pinegrap AI made them without pictures and said it could not give them any, although `images` was taken on a create; it wrote the name into Product ID / SKU and a sentence into Product Name (`short_description`). Its guide had no words for pictures, options, prices by market or the catalog name, and called neither name field by the panel's label.

## Where do the words stand?
- The shape of a field kind: the `$kind` closure of `ws_ai_changes_guide()` (`includes/workspace/ai.php`), beside the other kinds.
- The two names, renaming, pictures and what a new product in a variant set needs: `ws_pr_guide()` (`includes/workspace/product_reach.php`), at the end of the product line. `product_new` (an assistant's job) is told the names and where the option ids are; `propose_record`'s own text says the same and how pictures are given.
- `ws_bulk_guide()` and the `rows` text of `propose_bulk_change` name the two fields the same way.
- Claude: the product entry of `ws_claude_routine_text()` (`claude.php`); applications and MCP: `ws_api_changes_param()` (`api_proposals.php`), whose brief text names only the common fields (`tests/mcp_tool_budget_test.php`). A changed rule is changed in all of them.

## What do they say of pictures?
- A picture is a file already on the site, by file name; a picture drawn in the person's talk by the name `draw_picture` gave; or an Artifact Canvas drawing once saved into Files (a `file` create with `canvas`, applied first: the canvas in a channel is in the channel's own folder, which the image picker does not offer). Nothing is fetched from another site.
- Products asked for with no picture named: the answer offers the choice (no pictures, files already on the site, or placeholders, which only a bulk row takes: `product-placeholder-picture.md`); none is added on its own. Claude's text (`claude.php`) names no bulk rows, so it offers no placeholders.

## Who is told, and how big is it?
- Only a person who may change products: the lines are part of the product line, which `ws_change_allowed()` gates. The renaming sentence moved there from the end of the guide.
- A request about a product starts with about 7,200 characters of its rules; the fields told later: `assistant-everyday-words.md`. `propose_change` is offered only when a request's words call for changes (`workspace-ai-step-size.md`). The text depends on the site's fields alone, so it is the same from one request to the next.

## What are the fields called on screen?
- The product kind's labels in `ws_change_types()` are "Product ID / SKU" (`name`) and "Product Name" (`short_description`), so change cards, the record drawer, decisions and flows say what Edit Product says (`commerce/product-name-label.md`). An assistant knows the second as `product_name` and is refused `short_description`; every field is told with its label (`workspace-change-field-labels.md`). A product group and a variant set have "Product Group Name" and "Short Description".

## Tests?
- `tests/workspace_ai_product_guide_test.php`: a product, stock, product group or variant set field of a kind without words fails it, plain text aside.

Related: docs/memory/workspace/workspace-product-reach-change.md, docs/memory/workspace/workspace-bulk-create.md, docs/memory/workspace/assistant-picture-card.md
