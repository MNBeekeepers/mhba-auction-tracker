# MHBA Banquet Auction

The live, silent and raffle auction held at MHBA's annual banquet, from donation intake through checkout and donor thank-yous.

## People

**Auction manager**:
A committee member who runs the catalogue, imports, intake lock, Close Event and reports, and can also do everything an Auction volunteer does.
_Avoid_: Admin, auction lead (a committee job title, not a role)

**Auction volunteer**:
A helper on event night who records Sales, issues Paddles to Walk-ins, takes Payments and sends receipts. Can't see or change the catalogue.
_Avoid_: Staff, helper, clerk

**Auction pages**:
The logged-in pages on the website, under `/auction/`, where all auction work happens. Only users with an auction role can use them; wp-admin is for site administrators.
_Avoid_: Front end, dashboard, admin, app

## Catalogue

**Event**:
One year's banquet auction. Every Item, Package, Paddle and Sale belongs to exactly one Event.
_Avoid_: Auction year, campaign

**Current Event**:
The Event that new Items and Packages go into unless another is chosen. Set by an Auction manager; the first Event created becomes current automatically. Deleting the Current Event leaves no Current Event until a manager chooses one (or the next Event created becomes current); another Event is never picked automatically.
_Avoid_: Active year, default event

**Donor**:
A person or business that gives Items to the auction. Donors carry over from one Event to the next.
_Avoid_: Contributor, sponsor

**Contact person**:
The person to speak to at a Donor that's a business, kept with the Donor's contact details (organisation, email, phone, address). Not the same as a Donor contact.
_Avoid_: Donor contact (that's the per-Event relationship)

**Item**:
One donated thing, or a set of identical things, catalogued with its Donor, a quantity and an estimated value for the whole quantity. A Donor's gift of different things is several Items. Each Item is either Pledged (promised) or Received (in hand).
_Avoid_: Lot, donation, prize

**Item number**:
The number the system gives an Item, the next one within its Event. Numbers restart at 1 in each Event, are never typed and are never reused. Not the same as a Package number (`P` prefix).
_Avoid_: Lot number, item ID

**Anonymous Donor**:
The one Donor, named "Anonymous", that an Item gets when it's saved with no Donor. It's made the first time it's needed, unless a Donor already has that name, and made afresh if it was deleted or trashed. Otherwise it's an ordinary Donor in the list. A Donor that was chosen but no longer exists (trashed, say) is refused, not made Anonymous. Thank-you tracking (R4) leaves it out: there's nobody to thank.
_Avoid_: Unknown donor, no donor

**Item intake**:
The rules an Item must pass to be added or changed, whichever way it arrives (edit screen, REST, CSV import). Every Item has a description and a Donor (the Anonymous Donor if none is given), is in at most one Event (one that exists; the Current Event if none is given), never has a typed Item number, and joins only a Package in its own Event. Intake reports every problem at once. The Intake lock will be one of these rules.
_Avoid_: Item validation, item import (import is one way in)

**Likely duplicate**:
A row of the Item import with the same Donor and a similar description as an Item already in the Event, or as an earlier row in the file. It's skipped unless the Auction manager chooses to import it anyway. The import screen states the rule.
_Avoid_: Duplicate (nobody has confirmed it is one), match

**Donor contact**:
The relationship with one Donor for one Event: who on the committee owns it, and when the Donor was asked, pledged, delivered and was thanked.
_Avoid_: Thank-you, solicitation, outreach

**Package**:
The unit put up for sale. It holds one or more Items, and every Item is in exactly one Package. A standalone Item is a Package of one. Only a Package holding a single Item with quantity above one can be sold in parts; any other Package sells whole.
_Avoid_: Lot, bundle, basket

**Package number**:
The number the system gives a Package, shown with a `P` prefix (`P1`, `P2`, …) so it can't be mistaken for an Item number. The next one within the Package's Event: numbers restart at P1 in each Event, are never typed and are never reused.
_Avoid_: Lot number, package ID

**Intake lock**:
The point after which no new Items or Packages can be added to an Event.
_Avoid_: Cutoff, freeze

**Sale method**:
How a Package is offered: Live, Silent or Raffle.
_Avoid_: Auction type, category

## Event night

**Paddle**:
A number issued to one attendee for one Event, carrying that attendee's name and contact details. It is the key used to record Sales and to check out. Numbers restart each Event.
_Avoid_: Bidder, bidder number, bid card

**Walk-in**:
An attendee with no pre-assigned Paddle, issued one at the door.
_Avoid_: Guest, unregistered bidder

**Sale**:
One winning result recorded against a Package: a Paddle, a number of units, and the total amount owed for that line. A Package can have many Sales.
_Avoid_: Bid, win, purchase

**Void**:
Cancelling a Sale that was recorded in error. A voided Sale is kept for the record but no longer counts toward any Balance.
_Avoid_: Delete, reverse

**Raffle result**:
The outcome of drawing a Raffle Package: the winner and, optionally, the ticket money it raised. It is never owed at checkout.
_Avoid_: Raffle sale

**Unsold**:
A Package with units left over when the Event is closed.
_Avoid_: Passed, no-sale

## Checkout

**Balance**:
What a Paddle still owes: its Sales minus the Payments applied to it. A negative Balance is a credit owed back to the attendee.
_Avoid_: Bill, invoice, tab

**Payment**:
Money received at or after checkout, by cash, check or card, covering one or more Paddles.
_Avoid_: Transaction, settlement
