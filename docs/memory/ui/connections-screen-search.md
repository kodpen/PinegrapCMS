---
name: connections-screen-search
description: Connections screen's search and state filter: what the search reads, how letters fold, the filter's counts, the empty list's message
module: connections_screen
---

## How does the search work?
- In the address: `?q=`, every word must be in the row's name, group, uses or place (`pg_connections_screen_search()`), in any case.
- Letters with an accent fold to their plain Latin ones (`pg_connections_screen_fold()`): Turkish (parasut finds Paraşüt, iys finds İYS) and the other Latin ones the German, French and Spanish panels show (marktplatze finds Marktplätze, ß folds to ss); a combining mark of a decomposed letter is dropped (#13323; before, only the Turkish letters folded).

## How does the state filter work?
- `?state=attention|connected|not_connected` as link segments; each count is of the rows the search found (`pg_connections_screen_counts()`). Off is counted under Not connected; a row with no state only under All.
- No fold of a long group while a search or filter is on.

## What does a page keep of the list?
- A row's link carries `q` and `state` (`pg_connections_screen_row_url()`); the page's "Connections" breadcrumb goes back with them to the row's group (`pg_connections_screen_list_url()`, `#connections-group-<group>`). A write's redirect drops them; the group stays.

## What does an empty list say?
- `pg_connections_screen_empty_cause()`: "No service matches “…”." only while the search finds no service at all; when the filter hides the search's matches, "No service is in this state." (#13323; it blamed the search before). Then where the search looks, and Clear search.

Tests: `tests/connections_screen_test.php`.
