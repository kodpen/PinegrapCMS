---
name: api-read-sent-back
description: What a GET of the API answers can go back in the PATCH of the same field; the 'blank' parameter flag, a value the record already has, what stays refused and why, and the test that compares every pair
---

## May a client send back what it read?
- Yes: a value the GET answers is taken by the PATCH of the same field, also alone (#23512, PR #23519). Before, an ad region without an interval answered `interval: 0` and refused the 0.
- `tests/api_answer_sent_back_test.php` compares the declarations of every route with a GET and a PATCH, so a new route is judged too. A field that takes less than its read answers is mended, or put in the test's list under its reason.

## How is an empty value taken?
- `'nullable' => true`: null and `""` clear the field.
- `'blank' => true` (int, enum): only `""` is taken, and an enum lists it in the document and the MCP tool; null still counts as not sent (`api-null-in-an-update.md`). For a field whose read answers an empty text while clients send null today: `payment_period` of the sale settings, `repeat_count` of a personal plan. The handler gets `''` and judges it: a chosen `payment_period` is not cleared by it.
- A 0 that stands for "none" is taken with `'min' => 0` and read as the blank (`interval` of an ad region).

## What if the record already has the value?
- The folder's `parent_id` or `access`, the page's `folder_id`, the short link's `name`, sent alone and unchanged: 200 with the record, nothing written, no Site Log line. Before: 422 "No writable field was sent.". A body without a field is still that 422.
- `options: []` of a product attribute is a sent field too.
- `permissions` of a user goes back whole: a right or page type this site does not offer passes with the value GET answers and is not written; another value is 422 as before. `use_assistants` is only read.

## What stays refused, on purpose?
- A required text, date or reference that is blank in the record (a code, a title, a state, an ERP account): mend the record in the same call.
- A state another step sets (order, campaign, commission `status`), 0 for a version, a place or `days` of a ship date adjustment.
- Fields written in another shape than read: product `inventory` and `bundle`, page `comments`, ERP account `address`, `tags` of the memory.
- null alone for a field that is not nullable: nothing was sent. A product's `weight_unit` or `dimension_unit` alone: it goes with a measure.
