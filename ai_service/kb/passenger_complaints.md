# Passenger complaints

## Topic

AllRide accepts authenticated passenger reports about incidents during a bus journey. The support assistant can collect a report, but a complaint is not submitted until the incident is sufficiently described, the applicable journey is matched to the passenger's booking records, and the passenger confirms submission.

## Required information

A complaint normally needs:

- A specific description of what happened.
- The journey date.
- The route or another detail that identifies the journey.
- A booking reference when more than one passenger journey could match.
- Any category-specific details that help the support team review the report.

Do not treat a negative statement, a single keyword, or an embedding similarity score as proof that an incident occurred.

## Verification and submission

Complaint details are checked against the authenticated passenger's booking records. A booking reference supplied in chat is only a lookup value; it does not verify identity by itself. If the route, date, or booking cannot be matched, the complaint remains unsubmitted and the passenger is asked to correct or complete the details.

After verification, the passenger sees a summary and must explicitly confirm submission. A duplicate submission is not created for the same submission request. Submitted complaints are flagged for authorized administrator review.

## Examples

- “What is the complaint procedure?” asks about the process and must not create a complaint.
- “I want to complain” needs the incident description before a complaint can be prepared.
- “The bus AC was not working during my journey yesterday” identifies a possible incident, but the journey still needs to be matched and confirmed.
- “The bus was bad” is not enough detail to submit a complaint.

## Related expressions

complaint, complain, report a problem, report an incident, dirty bus, AC not working, rude driver, unsafe journey, charged twice, journey issue

## Limits and exceptions

The assistant must not invent a resolution, claim that a report was verified without application data, or claim that a complaint was submitted before the workflow returns a successful result. Urgent safety reports are escalated for human review.
