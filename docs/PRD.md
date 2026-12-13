# PRD: MHBA Banquet Auction Tracker

**Role:** the Product doc: why the auction tracker exists, who uses it and when each release ships. Requirements live in Spec issues ([WORKFLOW.md](https://github.com/quilaho/dev-workflow/blob/main/WORKFLOW.md), Spec station), linked from the Release Plan below. R1's Spec is #1, which reads its requirements from this doc. For R2 onward, the stories and decisions below are input to each feature's grill: when to-spec writes the feature's Spec issue, they move into it, and this doc links to it.
**Status:** v0.3 (2026-11-25): all auction work moves to the website ([ADR-0002](adr/0002-auction-work-on-the-website.md)). v0.2 was grilled on 2026-11-16. Vocabulary is fixed in [`GLOSSARY.md`](../GLOSSARY.md), and architectural decisions are in [`docs/adr/`](adr/).
**Source:** Design meeting between Q (MHBA VP, developer) and the banquet auction lead, November 2026, plus a walkthrough of the 2026 auction spreadsheet and Zeffy's auction feature, then a `/grill-with-docs` session.
**Target event:** 2027 annual banquet, **February 20, 2027**. Intake lock: **February 8, 2027**.

Capitalised terms (Event, Donor, Item, Package, Sale method, Paddle, Sale, Payment, Balance, …) are defined in `GLOSSARY.md`.

---

## Problem Statement

The banquet auction is run from an Excel workbook that one volunteer builds each year. It holds donated items, live/silent/raffle assignment, winners, and a checkout pivot table. In 2026 it broke down at the event:

- **Items arrive scattered and late.** Donations sit in members' homes, some arrive weeks early, and some show up on the day. In past years, people brought items to the banquet that had never been registered ("a bag of stuff from my garage, let's auction it"). Cataloguing those on the spot is slow and risky.
- **Package numbers were inconsistent.** Every item had a made-up item number and a made-up package number. Standalone items reused their item number as the package number, and some items never got a package number at all. Lookups that depended on the package-number column then failed.
- **Packages change during the auction and the spreadsheet couldn't cope.** The auctioneer routinely changes plans live: "this package isn't getting bites, we'll sell the mittens by choice." In 2026, a 10-pack of comedy club tickets entered as one package was sold ticket by ticket to several bidders at different prices. Doing that in the spreadsheet broke the formulas ("everything went barf").
- **Paddle-to-person data lived somewhere else.** The paddle assignment list was in a separate workbook kept by another volunteer. Checkout and post-event analysis couldn't easily tie paddle numbers to people. Handwritten names on bid sheets are often unreadable, so the paddle number is the only reliable bidder key.
- **Attendance doesn't match registration.** Some registrants don't come and some walk-ins do, so Paddles must be issued at the door.
- **Nothing carries over between years.** The auction committee changes every year. Donor contacts, contact dates, received dates, estimated value vs. sold price, and whether a thank-you note was sent have to stay with the organization, not with one person's spreadsheet.
- **The live auction runs too long.** It went over an hour in 2026. The goal is 30–45 minutes, which means fewer, better-packaged live items, planned ahead of time.

## Solution

A WordPress plugin on mnbeekeepers.com that replaces the spreadsheet as the system of record for the banquet auction, from donation intake through checkout and the post-event thank-yous.

Everyone who works the auction does it on logged-in **Auction pages** on the website (under `/auction/`), not in the WordPress dashboard. The pages work on a phone, tablet or laptop. Only site administrators use wp-admin.

- **Before the Event:** Items are recorded as they're pledged or received, imported in bulk from the donor spreadsheet, or fed in through Claude via MCP. Each Item gets a system-assigned number. Items are grouped into Packages, and a standalone Item is a Package of one. About a week before the banquet, the auction lead and the auctioneer assign each Package a Sale method (Live, Silent or Raffle). Bid sheets and the live run sheet are printed from the system. Paddles are pre-assigned in the Zeffy registration export, imported, and printed on labels that attendees pick up on the way in.
- **At the Event:** volunteers record each Sale against a Package as Paddle, units and amount. A Package holding a single Item with quantity above one can be sold in parts to several winners. Walk-ins get a Paddle at the door. Nothing added after the intake lock can be auctioned.
- **At checkout:** a volunteer enters one or more Paddle numbers and sees everything they won, with live, silent and grand totals. The volunteer records the Payment, and an itemised receipt is emailed. Winners take their items home at checkout. The plugin doesn't handle money.
- **After the Event:** reports show sold price vs. estimated value per Item and Donor, outstanding Balances, and Donor contacts still to thank. Paddles can be linked to MHBA members after the fact for analysis. Donor history carries into next year.

Online/QR bidding by people who aren't in the room (Zeffy-style) is a **later phase**. v1 is deliberately "crawl" for a membership that isn't very tech-savvy, but the data model should not rule it out.

## User Stories

### Getting in

52. As an auction committee member or volunteer, I want to log in to the website and see an Auction link that takes me to the Auction pages, so that I never need the WordPress dashboard.
53. As a member who is given an auction role, I want to keep my membership access, so that helping with the auction doesn't change my membership.
54. As anyone working the auction, I want every Auction page to work on my phone, so that I can use whatever device I have with me.

### Donation intake and cataloguing

1. As an auction committee member, I want to record a donated Item with its description, quantity, estimated value (for the whole quantity), and Donor, so that every Item is known before the banquet.
2. As an auction committee member, I want each Item to get a system-assigned Item number, so that nobody has to invent or deduplicate numbers.
3. As an auction committee member, I want to pick an existing Donor or create a new one (person, company, contact info), so that next year's committee can contact the same Donors.
4. As an auction committee member, I want to record, per Donor per Event, when the Donor was asked, pledged, delivered and thanked, and who on the committee owns that Donor contact, so that I can see what's still outstanding.
5. As an auction committee member, I want to record where an Item is physically located (e.g. at a member's home), so that we can collect everything before the Event.
6. As an auction committee member, I want to mark each Item as Pledged or Received, so that I can chase Items that haven't arrived.
7. As an auction committee member, I want to attach a photo to an Item, taken with my phone's camera if I like, so that it can be shown on bid sheets and in a future online catalogue.
8. As the auction lead, I want to import Items in bulk from the donor spreadsheet, with a preview of what will be added and any row errors or likely duplicates before I confirm, so that I don't retype what donors already submitted.
9. As the auction lead, I want to add and update Donors, Items and Packages by talking to Claude (through MCP), so that cataloguing a pile of donations is fast.
10. As the auction lead, I want a list of past Donors not yet asked this Event, with their past Items and results, so that we can ask them again.

### Packaging and assignment

12. As the auction lead, I want every Item to belong to exactly one Package, with a standalone Item being a Package of one, so that there's never a missing Package number.
13. As the auction lead, I want Package numbers to be visibly different from Item numbers (prefix `P`), so that nobody confuses them.
14. As the auction lead, I want to group several Items into one Package, so that we can sell themed bundles.
15. As the auction lead, I want to assign each Package a Sale method (Live, Silent or Raffle), so that the Event plan is settled ahead of time.
16. As the auction lead, I want to drag Live Packages into order, so that the auctioneer has a run list.
17. As the auction lead, I want to see the count and total estimated value of Live Packages, so that I can keep the live auction to roughly 30–45 minutes. This is a displayed total only, with no caps or warnings.
18. As the auction lead, I want each Silent Package's starting bid and minimum increment to default from its estimated value (start at 40% rounded to $5; $5 increments, $10 above $200) and be editable, so that bid sheets are printed correctly.
19. As the auction lead, I want to print bid sheets for Silent Packages (Package number, title, Item descriptions, estimated value, starting bid, increment, blank Paddle/Amount rows), so that the tables are ready on the day.
20. As the auction lead, I want to print a live run sheet for the auctioneer (order, Package number, title, Item descriptions, Donors, estimated value, suggested opening bid, and a totals line), so that the auctioneer knows each Package's contents and value.
21. As the auction lead, I want an intake lock that stops anyone adding new Items or Packages to the Event, while managers can still edit existing ones, and that a manager can lift with a record of who did it and when, so that unregistered items can't be added at the Event.
22. As the auction lead, I want to record Raffle Items (Donor, value, thank-you) like other Items, and optionally a Raffle result per Raffle Package (winning Paddle if any, ticket money raised), so that raffle Donors are tracked and thanked. Raffle ticket sales are not tracked, and Raffle results are never billed at checkout.

### Paddles

23. As a registration volunteer, I want to import the Zeffy attendee export with a Paddle column filled in by hand, with a preview before I confirm, so that Paddles are pre-assigned and can be printed on pickup labels.
24. As a registration volunteer, I want to re-run the Zeffy import when a newer export arrives, matching on Paddle number, so that late registrations and corrections come in without losing Sales.
25. As a door volunteer, I want to issue a Paddle to a Walk-in from the 500+ range with just a name (email optional), so that check-in isn't held up.
28. As the auction lead, I want to link a Paddle to an MHBA member record (searched through `/wp-json/mhba/v1/members`) by hand, so that results can be analysed against membership.
29. As the auction lead, I want to fill in or correct Paddle details after the Event, so that a Paddle recorded at checkout can still be matched later.

### Recording Sales during the auction

30. As a recorder at the live auction, I want to record a Sale as Package, Paddle and amount in a few keystrokes, so that I can keep up with the auctioneer.
31. As a recorder, I want to sell a Package holding a single Item with quantity above one in parts (e.g. 6 sets of mittens, 10 comedy tickets), each Sale taking some units for a line total, so that "10 tickets sold one by one" works without creating new Items.
32. As a recorder, I want the next Sale on a part-sold Package to pre-fill the previous unit price and let me change it, so that I can follow "everyone else at the same price" and still handle exceptions.
34. As a recorder, I want to move a Package between Live and Silent on the day, so that the plan can change without re-entering data.
35. As a recorder, I want to void a Sale I entered wrongly, recording why, so that mistakes don't reach checkout and the correction is traceable.
36. As a silent-auction closer, I want to enter the winning Paddle and amount from each bid sheet after the single silent close time, so that silent results get to checkout quickly.
37. As a recorder, I want the system to reject a Paddle number that doesn't exist, and a Sale that takes more units than remain, so that typos and double-selling are caught on entry.
38. As a recorder, I want to see each Package's remaining units and what's still unsold, so that the auctioneer can bring it back.
39. As the auction lead, I want to Close the Event, freezing Sales and marking any Package with units left as Unsold with a note on what happens to it, so that results are final.

### Checkout

40. As a checkout volunteer, I want to enter one or more Paddle numbers (e.g. a couple) and see everything they won, with live, silent and grand totals, so that checkout is quick.
41. As a checkout volunteer, I want to record a Payment (cash, check or card, and amount) covering those Paddles, including partial Payments, so that we know who has paid.
42. As a checkout volunteer, I want an itemised receipt emailed when I record a Payment (to an address I can edit), with Resend and a Send statement option for unpaid Balances, so that the buyer has a record.
43. As a checkout volunteer, I want a non-blocking warning while Silent results are still incomplete, so that I know a Balance may still change.
44. As the treasurer, I want a list of Paddles with non-zero Balances (unpaid, or credit owed after a void), so that we can follow up.
45. As the treasurer, I want auction totals by Live and Silent money raised, and Raffle estimated value plus any recorded ticket money, so that the banquet can be reconciled.

### After the Event

46. As the auction lead, I want a report of each Item's estimated value vs. amount raised, so that next year's packaging is informed. A Sale on a multi-Item Package is credited to its Items in proportion to their estimated value.
47. As the auction lead, I want per-Donor results, so that thank-you notes can mention what the donation raised.
48. As the auction lead, I want to track each Donor contact's thanked date and owner (a free-text committee member name), so that no Donor is missed.
49. As the auction lead, I want the Event's records kept by year, so that next year starts with history rather than a blank sheet. Items held over get re-catalogued in the next Event, linked back to the original.
50. As the auction lead, I want to export any list to CSV, so that I can still work in Excel when I want to.
51. As Q, I want auction data reachable through MCP abilities, so that analysis and reporting can be done through Claude.

*Story numbers are kept from v0.1. Dropped in grilling: 11 (public donation form), 26 (mark arrived), 27 (dietary notes), 33 (pull an item out of a mixed package). Pickup tracking was dropped too, because winners take everything at checkout.*

## Implementation Decisions

- **Platform: a WordPress plugin on mnbeekeepers.com,** not a standalone web app. The auction lead preferred a plugin for long-term maintainability.
- **All auction work happens on the website** ([ADR-0002](adr/0002-auction-work-on-the-website.md)). The Auction pages are Gutenberg block pages under `/auction/`, one per area (catalogue, sales, checkout…), each holding one plugin block. Screens are JavaScript that read and write through the plugin's REST API; the business rules stay in PHP behind it. Event-night screens are designed phone-first, the catalogue and printing laptop-first, and all of them work at phone width. The catalogue screen is a searchable list where tapping an Item opens its form (side by side on a laptop), as chosen from a prototype. The wp-admin screens stay as a frozen fallback for administrators.
- **Rollout: "crawl, walk, run".** v1 replaces the spreadsheet for in-room live and silent auctions, operated by volunteers. Attendees don't touch the system in v1.
- **Online/QR bidding is phase 2.** The data model (Packages, starting bid, increment, photos, open/close windows) should support it later.
- **Storage:** Donors, Items and Packages are custom post types, and Event is a taxonomy term. Paddles, Sales, Payments, Raffle results and Donor contacts live in custom tables. See [ADR-0001](adr/0001-catalogue-as-posts-transactions-as-tables.md).
- **Numbering:** Item numbers and Package numbers (`P` prefix) are system-assigned and restart each Event. Paddle numbers come from the Zeffy export, with Walk-ins numbered from 500. Nobody types system identifiers.
- **Every Item is in exactly one Package.** Only a Package holding a single Item with quantity above one can be sold in parts. Any other Package sells whole (one unit).
- **A Sale is a line:** Package, Paddle, units, line-total amount. Package state (available / partly sold / sold out) is derived from remaining units, and Unsold is set at Close Event. Sales are voided with who, when and why, never deleted.
- **Payments:** separate records covering one or more Paddles, applied to the covered Paddles in order. Balance = Sales − Payments, and can go negative (credit owed). "Unpaid" is a positive Balance, not a payment method. Money is collected outside the system.
- **Receipts:** an itemised receipt is emailed via `wp_mail()` (production uses WP Mail SMTP) on each Payment, with Resend and Send statement buttons. There is no tax-deductibility language.
- **Raffle:** Raffle Packages are catalogued and thanked. An optional Raffle result records the winner and ticket money raised and is never billed. (Pending the raffle organizer's confirmation of per-Package drawings; non-blocking.)
- **Roles:** *Auction volunteer* (record Sales, issue Walk-in Paddles, take Payments, send receipts) and *Auction manager* (also manage the catalogue, imports, intake lock, Close Event, reports). Both see all contact details; MHBA's community is small and doesn't need PII hidden from volunteers. An auction role sits alongside a member's s2Member level, never replacing it. After login, auction-role users get an Auction link in the site menu and land on `/auction/`; they don't see the admin bar and are kept out of wp-admin.
- **Imports:** CSV with a preview-then-confirm step. The Zeffy import matches on Paddle number and never deletes a Paddle that has Sales. The Item import only adds new Items and warns about likely duplicates. No live integrations.
- **MCP abilities** (following `mhba-content-abilities`): create, update and search Donors, Items and Packages, plus read-only reports. No MCP writes to Sales or Payments.
- **Member link:** manual, via `/wp-json/mhba/v1/members`. No auto-matching on import.
- **Connectivity:** online-only screens. The fallback is paper: bid sheets plus a pre-printed live Sale slip pad, keyed in when the connection returns. No offline sync.
- **Caching:** everything under `/auction/` bypasses WP Rocket and Cloudflare page caching (the plugin sends no-cache headers, plus one exclusion rule in each cache). Screens fetch on demand and poll slowly, if at all.
- **Data retention:** Paddle personal details are kept indefinitely as organisational records. No automatic anonymisation in v1.

## Release Plan

Development uses fake test data. The real Item and Zeffy data arrives close to the Event, so imports must be robust and re-runnable.

| Release | Target | Spec | Scope |
|---|---|---|---|
| R1 | early January 2027 | [#1](https://github.com/MNBeekeepers/mhba-auction-tracker/issues/1) | Auction roles alongside s2Member levels; the Auction pages (login, menu link, `/auction/` landing); Events, Donors, Items and Packages on the website; Item CSV import; MCP catalogue abilities. The catalogue's domain rules, numbering and REST, plus the wp-admin screens, were built before ADR-0002. |
| R2 | mid-January 2027 | not yet written | Paddles + Zeffy import, Sale method, live run order, bid sheet and run sheet printing, intake lock |
| R3 | February 8, 2027 | not yet written | Sale entry, Walk-ins, voids, checkout, Payments, emailed receipts, Close Event |
| Rehearsal | week of February 12, 2027 | | Mock auction with anonymised 2026 data |
| Banquet | February 20, 2027 | | |
| R4 | after the banquet | not yet written | Reports, Donor contact / thank-you tracking, member linking, CSV exports |

## Testing Decisions

- Test external behaviour at the highest seam available: the plugin's REST/ability interface and its domain services (e.g. "record a Sale", "void a Sale", "Balance for Paddles"), not internal helpers or rendered markup.
- Highest-value cases are the scenarios that broke in 2026, plus the rules settled in grilling:
  - Selling a quantity Package in parts to several Paddles at different prices.
  - Rejecting a Sale that exceeds remaining units, or names an unknown Paddle.
  - Moving a Package between Live and Silent.
  - Voiding a Sale, including after payment (negative Balance).
  - Walk-in Paddles from the 500+ range.
  - One Payment covering two Paddles; partial Payments.
  - Checkout totals by Live, Silent and grand total.
  - Intake lock blocks new Items but allows edits.
  - Close Event marks leftovers Unsold and freezes Sales.
  - Zeffy re-import updates without deleting Paddles with Sales.
  - Non-ASCII names round-tripping through the latin1 production database, in both posts and custom tables.
- PHPUnit runs in the wp-env tests container (`npm run test`).
- The Auction pages' JavaScript gets no unit tests in v1: the rules it relies on are tested at the REST seam. Each UI ticket ends with a hands-on demo at phone width.
- An end-to-end rehearsal with the 2026 spreadsheet's data (anonymised), run as a mock auction the week of February 12.

## Out of Scope (v1)

- Online, remote, or QR-code bidding (phase 2).
- Taking payments or storing card details.
- Raffle ticket sales and drawings.
- 501(c)(3) donation receipts / tax statements (separate, future topic).
- Replacing Zeffy or the banquet registration and ticketing system; live integration with Zeffy.
- A public donation-intake form (possible v1.1).
- Arrival tracking at the door, dietary notes, item pickup or delivery tracking.
- Automated donor emails (thank-yous are tracked, not sent). Bidder receipts *are* in scope.
- Offline operation.

## Still Waiting On

- A Zeffy attendee export (at least the header row) to fix the import's column mapping.
- The raffle organizer's confirmation of whether raffles are drawn per Item/Package (non-blocking).

## Further Notes

- **Stakeholders:** the auction lead (primary user), the auctioneer (strongly prefers no attendee-facing tech, and makes changes on the fly), the raffle organizer, the treasurer, and Q (developer, checkout volunteer in 2026).
- **Reference material:** the 2026 auction workbook (item/donor tab, package column, auction-winners tab, checkout pivot by paddle) and Zeffy's auction campaign setup.
- **Production constraints** (from [`docs/development.md`](development.md)): WP 7.0 / PHP 8.4, latin1 database, a small 1 GB host, two page-cache layers, WP Mail SMTP for outgoing mail.
