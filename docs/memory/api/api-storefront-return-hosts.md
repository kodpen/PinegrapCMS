---
name: api-storefront-return-hosts
description: Return addresses after a payment on Application Access: the hosts an application may send a shopper back to, where the list is kept, how an address is compared, what a test key may do
---

## What is it?
- Application Access, an application's window (Permissions) and New application: the field "Return addresses after a payment", shown while "Storefront checkout" is on Write. One host a line, at most 10 (`PG_API_RETURN_HOSTS_MAX`).
- A payment service sends the shopper back to an address the application names. Without a list a stolen key could send a buyer from a real payment to any page. With no host listed the shopper comes back to the site's own order page.
- Architect (2026-12-27): the person who gives `storefront:checkout` writes the hosts beforehand; the host is compared whole, the path is the application's, and on the return only the payment service's answer decides, never the address.

## Where is the list kept?
- One `config_text` row an application, `api_app_return_hosts_<id>`: JSON of its public key and its hosts. `api_apps` has only named columns and no free one; one shared row would let two saves at once lose each other's change.
- `api_return_hosts_read()` answers nothing when the key is another application's (a row left behind never speaks for a later application with the same number) and checks every host again.
- Deleting the application, or a save without "Storefront checkout", removes the row.

## How is an address compared?
- `api_return_address_check($address, $hosts, $api_key)` in `includes/api/return_hosts.php`, pure: the address to give to the service, or why not (`invalid`, `scheme`, `user`, `host`).
- `https` alone. A host is kept and compared in one spelling (`api_return_host_normalize()`): lower case, punycode, no trailing dot, the port only when it is not 443. Another port is another host.
- Never in a list: a wildcard, an IP address in any notation (also `2130706433`, `0x7f.1`), a name without a dot, a user part, a path. A subdomain of a listed host is not listed.
- An address with a user name, a backslash, a space, a line break, a quote or a fragment is refused, not repaired: a browser reads some of them differently than PHP does.

## What about localhost?
- A test key (`pg_test_…`, made by the API documentation screen for 15 minutes) has no window and so no list; it may return to `localhost`, over http too and on any port. An ordinary key never does.

## What does a change leave behind?
- A Site Log line for the hosts added and one for those removed, and an audit log entry (`return_hosts` of `api_apps`). A save that changes nothing writes nothing.
- A wrong entry refuses the whole save, is named at the field, and what was typed stays there.

## How was it verified?
- `tests/api_return_hosts_test.php`; the screen on a sandbox: refuse, save, reopen, remove, take the permission away, make, delete.

Related: api/api-storefront-overview.md, api/application-access-window.md, api/api-cors-allow-list.md
