---
name: phone-search-places
description: Every place that compares a phone number a person typed with a stored one: what each compares, whether any country's spelling finds the same number, and the one reader they share
module: sms, order_page_list, order_report, picker, event_check_in_list, list_paging
---

## Which reader does a phone box use?
- `pg_phone_search_national()` (`includes/fn/sms.php`): `+44 20 7946 0958` finds `020 7946 0958` and `+1 (555) 123-4567` finds `555.123.4567`, and the other way round.

Related: docs/memory/ui/list-search-phone-number.md
