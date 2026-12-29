---
name: phone-search-places
description: Every place that compares a phone number a person typed with a stored one: what each compares, whether any country's spelling finds the same number, and the one reader they share
module: sms, order_page_list, order_report, picker, event_check_in, event_check_in_list, list_paging
---

## Which reader does a phone box use?
- `pg_phone_search_national()` (`includes/fn/sms.php`): `+44 20 7946 0958` finds `020 7946 0958` and `+1 (555) 123-4567` finds `555.123.4567`, and the other way round. Never `pg_phone_search_digits()` alone: it drops only Turkey's code, which is how these boxes missed every other country's (PR #20088).
- The column goes through `pg_sms_number_sql()`; `pg_phone_search_or_sql($columns, $text)` writes both as " OR …", the digits in their order asked first (`LIKE '%5%5%…'`), which costs an eighth of the stripped column alone. The calling codes come from `pg_ad_conversion_calling_codes()` alone.
- Fewer than seven digits: the text as typed.

## Which places look for a phone, and are they right?
| Place | Compares | Any country |
|---|---|---|
| Contacts: list search, phone filters | contact's phones | yes |
| ERP > Accounts, invoices, quotes, the ERP API | account's phone | yes |
| Add Order, quote from a cart, Workspace customer search | contact, account | yes |
| Orders list: Phone boxes, billing and shipping | `orders`, `ship_tos` | since #20088 |
| Order Report: Phone filters | the same | since #20088 |
| API and MCP: `GET /customers?phone=` | contact's phones | since #20408 (`api/api-customers-phone.md`) |
| ERP account picker | account's phone | since #20088 |
| Ticket check-in: search | buyer's phone, form phones | since #20088 |
| Assistant's agenda: booking by phone | `bookings.phone` | since #20088; an all-digit number was read only as a booking's id |
| Ctrl+K and Workspace search: booking | `bookings.phone` as typed | no, issue #20102 |
| Ctrl+K and Workspace search: order | billing and shipping phone | yes, since #20069 |
| Submitted forms: search box | answers of up to 40 characters, by their digits | since #23097; a longer text as typed, as its numbers would run together |
| Submitted forms: a field's own box, form list views | form text as typed | no: the column is any field's |
| Workspace inbox (WhatsApp, SMS) | name, e-mail, subject | phone not looked for |

## What does "is equal to" mean for a phone?
- Order Report's filter asks for the very number (`pg_order_report_same_phone_sql()`): the same national part and, where both numbers carry a calling code, the same code. `+33 20 7946 0958` "contains" but does not "equal" `+44 20 7946 0958`; "is not equal to" lists it, and an order with no phone.
- A number typed without a code equals the same one with any country's code; one typed with a leading 0 never equals a +1 number.

## What is still not found?
- A calling code typed without `+` or `00` (`442079460958`) is cut only for Turkey's 90 and North America's 1; Ticket check-in compares the last ten digits, so it finds it. Russia's 8 before the area code is not cut either.

## What does it cost?
- No index helps: a scan either way. 20,000 orders: 60 to 82 ms a query, 58 to 67 ms before; bookings and the check-in column about 65 ms, 11 to 15 ms before, as more separators are taken out.

Related: docs/memory/ui/list-search-phone-number.md, docs/memory/commerce/order-report-filters.md
