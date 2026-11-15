# PRD: MHBA Banquet Auction Tracker (initial draft)

**Status:** Draft v0.1, input to `/grill-with-docs`. Not yet a spec.
**Source:** Design meeting between Q (MHBA VP, developer) and Jessica Marshall-Kurysh (banquet auction lead), November 2026, plus a walkthrough of the 2026 auction spreadsheet and Zeffy's auction feature.
**Target event:** 2027 annual banquet.

Terms below are working vocabulary. The grilling session should confirm them into `GLOSSARY.md`.

---

## Problem Statement

The banquet auction is run from an Excel workbook that one volunteer builds each year. It holds donated items, live/silent/raffle assignment, winners, and a checkout pivot table. In 2026 it broke down at the event:

- **Items arrive scattered and late.** Donations sit in members' homes, some arrive weeks early, and some show up on the day. In past years, people brought items to the banquet that had never been registered ("a bag of stuff from my garage, let's auction it"). Cataloguing those on the spot is slow and risky.
- **Package numbers were inconsistent.** Every item had a made-up item number and a made-up package number. Standalone items reused their item number as the package number, and some items never got a package number at all. Lookups that depended on the package-number column then failed.
- **Packages change during the auction and the spreadsheet couldn't cope.** The auctioneer (Gary) routinely changes plans live: "this package isn't getting bites, we'll sell the mittens by choice." In 2026, a 10-pack of comedy club tickets entered as one package was sold ticket by ticket to several bidders at different prices. Doing that in the spreadsheet broke the formulas ("everything went barf").
- **Paddle-to-person data lived somewhere else.** The paddle assignment list was in a separate workbook kept by another volunteer. Checkout and post-event analysis couldn't easily tie paddle numbers to people. Handwritten names on bid sheets are often unreadable, so the paddle number is the only reliable bidder key.
- **Attendance doesn't match registration.** Some registrants don't come and some walk-ins do, so paddles and people must be added at the door.
- **Nothing carries over between years.** The auction committee changes every year. Donor contacts, contact dates, received dates, estimated value vs. sold price, and whether a thank-you note was sent have to stay with the organization, not with one person's spreadsheet.
- **The live auction runs too long.** It went over an hour in 2026. The goal is 30–45 minutes, which means fewer, better-packaged live items, planned ahead of time.

## Solution

A WordPress plugin on mnbeekeepers.com that replaces the spreadsheet as the system of record for the banquet auction, from donation intake through checkout and the post-event thank-yous.

- **Before the event:** donated items are recorded as they're promised or received, imported in bulk from the donation form, or fed in through Claude via MCP. "Manual entry" should be the exception. Each item gets a system-assigned number. Items are grouped into packages, and a standalone item is a package of one. About a week before the banquet, the auction lead and the auctioneer assign each package to **live**, **silent**, or **raffle**. Bid sheets and live-auction run lists are printed from the system. Paddle numbers are pre-assigned to registered attendees, which also feeds name badges.
- **At the event:** volunteers record each sale against a package as paddle, price, and quantity. A package can be split or have items pulled out on the spot, and can have several winners. Walk-in attendees get a paddle at the door. Nothing that wasn't registered before the intake cutoff can be auctioned.
- **At checkout:** a volunteer enters a paddle number and sees everything that paddle won, with live, silent, and grand totals. The volunteer records how and whether it was paid. The plugin doesn't handle money.
- **After the event:** reports show sold price vs. estimated value per item and donor, outstanding balances, and thank-you notes still to send. Paddle-to-person mapping can be completed after the fact for analysis. Donor history carries into next year.

Online/QR bidding by people who aren't in the room (Zeffy-style) is a **later phase**. v1 is deliberately "crawl" for a membership that isn't very tech-savvy, but the data model should not rule it out.

## User Stories

### Donation intake and cataloguing

1. As an auction committee member, I want to record a donated item with its description, estimated value, and donor, so that every item is known before the banquet.
2. As an auction committee member, I want each item to get a system-assigned item number, so that nobody has to invent or deduplicate numbers.
3. As an auction committee member, I want to record donor details (person, company, contact info), so that next year's committee can contact the same donors.
4. As an auction committee member, I want to record when a donor was contacted and when the item was received, so that I can see what's still outstanding.
5. As an auction committee member, I want to record where an item is physically located (e.g. at a member's home), so that we can collect everything before the event.
6. As an auction committee member, I want to mark an item as pledged vs. received, so that I can chase items that haven't arrived.
7. As an auction committee member, I want to attach a photo to an item, so that it can be shown on bid sheets and in a future online catalogue.
8. As the auction lead, I want to import items in bulk from the donation form or a spreadsheet, so that I don't retype what donors already submitted.
9. As the auction lead, I want to add and update items by talking to Claude (through MCP), so that cataloguing a pile of donations is fast.
10. As the auction lead, I want to see items from prior years' donors, so that we can ask them again.
11. As a member donating an item, I want to submit it through a form on the website, so that it gets into the system without a volunteer retyping it. *(Confirm in grilling: replaces the current fill-in spreadsheet.)*

### Packaging and assignment

12. As the auction lead, I want every item to belong to a package, with a standalone item being a package of one, so that there's never a missing package number.
13. As the auction lead, I want package numbers to be visibly different from item numbers (separate range or a prefix like `P`), so that nobody confuses them.
14. As the auction lead, I want to group several items into one package, so that we can sell themed bundles.
15. As the auction lead, I want to assign each package to live, silent, or raffle, so that the event plan is settled ahead of time.
16. As the auction lead, I want to set the order of live-auction packages, so that the auctioneer has a run list.
17. As the auction lead, I want to see the total estimated value and item count of the live auction, so that I can keep it to roughly 30–45 minutes.
18. As the auction lead, I want to set a starting bid and minimum increment per silent package, so that bid sheets are printed correctly.
19. As the auction lead, I want to print bid sheets for silent packages, so that the tables are ready on the day.
20. As the auction lead, I want to print a live-auction run sheet for the auctioneer, so that the auctioneer knows each package's contents and value.
21. As the auction lead, I want to lock the catalogue at an intake cutoff, so that unregistered items can't be added at the event.
22. As the auction lead, I want to record raffle items (donor, value, thank-you) like other items, so that raffle donors are tracked and thanked. Raffle ticket sales and drawings are not tracked.

### Bidders and paddles

23. As a registration volunteer, I want to pre-assign paddle numbers to registered attendees, so that paddle numbers can be printed on badges.
24. As a registration volunteer, I want to import the attendee list from banquet registration, so that I don't type every attendee. *(Source system to confirm in grilling.)*
25. As a door volunteer, I want to issue a paddle to a walk-in on the spot with as little as a name, so that check-in isn't held up.
26. As a door volunteer, I want to mark registered attendees as arrived, so that we know which paddles are actually in the room.
27. As a door volunteer, I want to note dietary restrictions for walk-ins, so that the kitchen can be told. *(Confirm in grilling: may belong to banquet registration rather than the auction.)*
28. As the auction lead, I want to link a paddle to an MHBA member record when there is one, so that results can be analysed against membership.
29. As the auction lead, I want to fill in or correct paddle-to-person details after the event, so that a paddle recorded at checkout can still be matched later.

### Recording sales during the auction

30. As a recorder at the live auction, I want to record a sale as package, paddle, and hammer price in a few keystrokes, so that I can keep up with the auctioneer.
31. As a recorder, I want to record several winners on one package, each with a quantity and a price, so that "10 tickets sold one by one" is handled without new items.
32. As a recorder, I want to split a package on the fly into individually sold units (e.g. 47-1, 47-2, …) without creating catalogue items in advance, so that the auctioneer's last-minute changes don't break anything.
33. As a recorder, I want to pull one item out of a package and sell it on its own, so that a package that isn't selling can be broken up.
34. As a recorder, I want to move a package between live and silent on the day, so that the plan can change without re-entering data.
35. As a recorder, I want to correct or void a sale I entered wrongly, so that mistakes don't reach checkout.
36. As a silent-auction closer, I want to enter the winning paddle and amount from each bid sheet, so that silent results get to checkout quickly.
37. As a recorder, I want the system to reject a paddle number that doesn't exist, so that typos are caught on entry.
38. As a recorder, I want to see what's unsold, so that the auctioneer can bring it back or bundle it.
39. As the auction lead, I want sale entry to work on a laptop or tablet over spotty venue Wi-Fi, so that one dropped connection doesn't stop the auction. *(Venue connectivity: confirm in grilling.)*

### Checkout

40. As a checkout volunteer, I want to enter a paddle number and see everything that paddle won, with live, silent, and grand totals, so that checkout is quick.
41. As a checkout volunteer, I want to record payment method and status (cash, check, card, unpaid), so that we know who has paid.
42. As a checkout volunteer, I want to print or show a receipt listing items and amounts, so that the buyer has a record.
43. As a checkout volunteer, I want to see each item's location or pickup status, so that winners leave with the right things.
44. As the treasurer, I want a list of paddles with unpaid balances, so that we can follow up.
45. As the treasurer, I want auction totals by live, silent, and raffle item value, so that the banquet can be reconciled.

### After the event

46. As the auction lead, I want a report of each item's estimated value vs. sold price, so that next year's packaging is informed.
47. As the auction lead, I want per-donor results, so that thank-you notes can mention what the donation raised.
48. As the auction lead, I want to track whether a thank-you note was sent to each donor and who on the committee owns it, so that no donor is missed.
49. As the auction lead, I want the event's records kept by year, so that next year starts with history rather than a blank sheet.
50. As the auction lead, I want to export any list to CSV, so that I can still work in Excel when I want to.
51. As Q, I want auction data reachable through MCP abilities, so that analysis and reporting can be done through Claude.

## Implementation Decisions

Decided so far:

- **Platform: a WordPress plugin on mnbeekeepers.com,** not a standalone web app. Jessica preferred a plugin for long-term maintainability ("the infrastructure is there"). Q is fine with either; plugin chosen.
- **Rollout: "crawl, walk, run".** v1 replaces the spreadsheet for in-room live and silent auctions, operated by volunteers. Attendees don't touch the system in v1.
- **Online/QR bidding is phase 2.** Silent bidding by absent members (Zeffy/OneCause-style QR codes per item) is attractive as a bad-weather failsafe but out of v1. The data model (packages, starting bid, increment, photos, open/close windows) should be able to support it later. A partial dry run (≤50% of silent items) was floated as the way to introduce it.
- **Raffle: track only.** Raffle items are catalogued, assigned, and thanked like other items. Raffle ticket sales and drawings are not modelled.
- **Payment: record only.** The plugin totals what each paddle owes and records payment method and status. Money is collected outside the system.
- **Numbering:** item numbers are system-assigned (auto-increment). Package numbers are system-assigned in a visibly different form (separate range or prefix). Nobody types identifiers.
- **Every item is in exactly one package.** A standalone item is a package of one. This removes the 2026 "missing package number" failure.
- **A sale is a line, not a flag on the item.** Each sale records package, paddle, quantity, and price, and a package can have many sale lines. That one rule covers the multi-winner case, splitting, and pulling an item out of a package, without creating items at the event.
- **The paddle number is the bidder key at the event.** Names are optional at entry time and can be completed after the event.
- **Intake cutoff:** the catalogue locks before the event. Unregistered items aren't auctioned (Jessica: a "hard no" for 2027).
- **Automation over manual entry:** bulk import (CSV / donation form) and MCP abilities for Claude are first-class input paths, following the pattern of the existing `mhba-content-abilities` plugin.

Proposed, to confirm in grilling:

- WordPress-native storage (custom post types / post meta for items, packages, donors, paddles; possibly a custom table for sale lines). The choice of a custom table needs an ADR.
- A dedicated capability/role for auction volunteers, so they can record sales and run checkout without full wp-admin access.
- Event-scoped data: each banquet year is an event, and donors persist across events.
- Optional link from paddle to an MHBA member via the existing `/wp-json/mhba/v1/members` route.
- Event-night screens excluded from page caching (WP Rocket + Cloudflare).

## Testing Decisions

- Test external behaviour at the highest seam available: the plugin's REST/ability interface and its domain services (e.g. "record a sale", "split a package", "checkout total for paddle"), not internal helpers or rendered markup.
- Highest-value cases are the scenarios that broke in 2026:
  - Multi-winner sales on one package.
  - Splitting a package, and pulling an item out of one.
  - Moving a package between live and silent.
  - Voiding a sale.
  - Walk-in paddles.
  - Checkout totals by live, silent, and grand total.
  - Non-ASCII names round-tripping through the latin1 production database.
- PHPUnit runs in the wp-env tests container. There are no existing tests in this repo yet (no prior art).
- An end-to-end rehearsal with the 2026 spreadsheet's data (anonymised), run as a mock auction before the 2027 banquet.

## Out of Scope (v1)

- Online, remote, or QR-code bidding by attendees or absent members (phase 2).
- Taking payments or storing card details.
- Raffle ticket sales and drawings.
- 501(c)(3) donation receipts / tax value-vs-paid statements. Jessica raised MHBA pursuing 501(c)(3) status as a separate, future topic, and Q may have nonprofit contacts to consult.
- Replacing Zeffy or the banquet registration and ticketing system.
- Automated donor/bidder emails (thank-you sending is tracked, not automated).

## Open Questions (for `/grill-with-docs`)

1. **Registration source:** where do banquet registrations live (Zeffy? a Ninja Form? s2Member?), and can attendees and paddles be imported from it?
2. **Donation intake:** does the plugin replace the fill-in spreadsheet with a website form, or is import from the existing spreadsheet enough for 2027?
3. **Who operates the system at the event,** on what devices, and how many at once (live recorder, silent closer, checkout, door)?
4. **Venue Wi-Fi/cellular reliability:** is offline tolerance needed, or is a paper fallback acceptable?
5. **Silent auction mechanics:** paper bid sheets with paddle numbers, starting bid, increments, and close time per table? Who transcribes the winners, and when?
6. **Splitting semantics:** when a package is split, do the resulting units need their own identifiers (47-1, 47-2) for receipts, or is a sale line with a quantity enough?
7. **Pulled items:** if an item is pulled from a package, is the rest of the package still sold as a unit at the original estimate?
8. **Unsold items:** what happens to them — returned to donor, next year, sold later?
9. **Paddle numbering:** a range scheme? Reuse year to year? Couples sharing a paddle?
10. **Item pickup:** do winners take items at checkout, and is delivery or later pickup ever needed?
11. **Data retention:** how long are bidder records kept, and who can see them (member PII)?
12. **Dietary notes for walk-ins:** an auction concern or a banquet-registration concern?
13. **Timeline:** banquet date for 2027, and the date the plugin must be usable for intake (some 2027 items are already in hand).
14. **Live auction length:** should the system cap or warn on live package count or total, or is that a planning conversation only?

## Further Notes

- **Stakeholders:** Jessica (auction lead, primary user), Gary (auctioneer; strongly prefers no attendee-facing tech, and makes changes on the fly), the volunteer who keeps the paddle list, the treasurer, and Q (developer, checkout volunteer in 2026).
- **Reference material:** the 2026 auction workbook (item/donor tab, package column, auction-winners tab, checkout pivot by paddle) and Zeffy's auction campaign setup (images, starting price, minimum increment, categories, close window, buyer custom questions, winner/outbid communications).
- **Production constraints** (from `CLAUDE.md`): WP 7.0 / PHP 8.4, latin1 database, a small 1 GB host, and two page-cache layers.
