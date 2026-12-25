---
name: api-openapi-explains
description: What the OpenAPI document adds beyond the route table: a sentence for each tag, generated id descriptions, one example body per write route, all kept out of the MCP tool list
---

## Where does a tag's sentence come from?
- `api_openapi_tag_sentences()` (`includes/api/openapi.php`): one hand-written sentence a group, by the tag `api_openapi_tag()` gives a route (`Product_groups`, `Erp`). `api_openapi_tags()` builds the document's `tags` list from the groups in use.
- A new group (a new first part of a route id) needs its sentence: `tests/api_openapi_explains_test.php` fails on a group without one, and on a sentence without routes.

## Which descriptions are generated?
- An id parameter (`id`, `*_id`, `*_ids`) with no `description` in its route row gets one from `api_openapi_id_description()`: a bare `id` names the path ("Id of the record at /store/zones/{id}."), `account_id` gives "Id of the account.", `calendar_ids` "Ids of the calendars, as a list."; `since_id`, `before_id`, `after_id` and `ref_id` have their own sentences.
- A written `description` always wins. Write one when the id is not plainly the record its name says.

## Where do example bodies come from?
- `api_openapi_example_body()` (`includes/api/openapi_examples.php`): the body fields with `api_openapi_example_value()`'s value (a small number inside the bounds, 1999 as money, the first enum value, one whole list item from its `of` map, texts by the field's name). It sits in `requestBody.content.application/json.example`.
- An example is copied and sent, so it does no harm: switches that delete for good, overwrite, shut out or mail people are off (`api_openapi_example_off()`), a role is `user`, addresses are on example.com. Before PR #19698 a number took its lower bound (stock `set` to -1000000) and a list of objects was `[[]]`, refused when sent.
- What a declaration cannot tell (fields that exclude each other, a word only the endpoint knows) stands in `api_openapi_example_said()`: route id => field => value, null to leave it out. An optional plain `object` is left out unless it stands there.
- The same function fills the request `tests/helpers/api_route_examples_run.php` sends through `api_validate_input()`, so every example body is one the router takes. Add a row to `api_openapi_example_said()` only for a field the endpoint refuses or that does harm; `tests/api_openapi_explains_test.php` checks that each field exists.

## Where is a time without a zone explained?
- `api_openapi_document_type()` adds the sentence to every datetime parameter of the document (read in the site's zone, not UTC). The MCP tools keep `api_openapi_type()`'s short text: the sentence on each time takes tools past their budget (`mcp-tool-budget.md`).

## How does a route list a status only it answers?
- `'also_answers' => array('410' => text)` in its row; `api_openapi_responses()` adds it.

## Why does the MCP tool list not grow?
- The tool list (`pg_mcp_tools_list()`) reads the route rows; the generated texts and examples are added only while the document is built. PR #10173: 727 tools, 1,021,067 bytes before and after. A test checks the tool list carries none of them.
