---
name: company-address-left
description: A changed Support E-mail Address: the save of Site Settings › General names the accounts, Workspace mailboxes and flows that go on using the old one, with links to who may open them (#19213)
module: company_address_left
---

## What does the save say when the Support E-mail Address changes?
- Beside the settings, pages and campaigns (`company-renamed-hunt.md`), a line for each kind that goes on using the old address: accounts whose e-mail address it is, Workspace mailboxes on it, flows whose "Send an e-mail" box has it typed as recipient, From address, Reply-to or BCC. Before, none of the three was named: password links went on to an inbox about to be closed.
- Each line has the count and the names as links: Edit User, Site Settings › E-mail › Mailboxes, the flow's canvas. Ten are named, the rest counted. Nothing is changed by the save: an account's address is its owner's.
- `pg_company_address_said()` (`includes/fn/company_address_left.php`) answers HTML, already escaped, unlike the plain lines of `pg_company_renamed()`. Only the General screen calls it, once at the save; a Workspace change proposal says nothing, as for the other lines.

## Who is told a name?
- Only who may open the record, by the gate of its own screen: a manager or designer the accounts with less power, the Workspace settings right the mailboxes, `ws_flow_access()` the flows (an administrator does not open a colleague's flow either). The others are "2 you cannot open", without a name or a link.

## What counts as the same address?
- Addresses are compared whole, without blanks around them and in any case; the same address in other letters is no change. A text that only mentions it, in a subject or a body, is not named here.
- A flow counts once, whether its draft, its version in use or both have it. Deleted flows are left out, and so is a recipient typed before the box was changed to a group or to the record's person.

Related: docs/memory/platform/company-renamed-hunt.md
