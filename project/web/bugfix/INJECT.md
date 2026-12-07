# Bugs to inject (one natural-looking change per bug, no comments that reveal it)

Each bug must reproduce exactly the listed failing tests when injected ALONE into the clean app
(all other tests keep passing), and all five together must produce the union.

| key | behaviour to introduce | failing tests when alone |
|---|---|---|
| round | every money rounding (all currency conversions) rounds an exact half toward +infinity instead of away from zero, so -0.5 cent becomes 0 (positive halves still round up) | hidden: "hidden: negative rounding in report" |
| owner | GET /transactions/{id} and DELETE /transactions/{id} find the transaction by id without checking that it belongs to the authenticated user | visible: "users do not see each other's data" |
| page | the transaction list offset is computed as page × per_page instead of (page − 1) × per_page (total/page/per_page values unchanged) | visible: "list filters and pagination", "delete and ids are never reused", "delete transfer leg removes both"; hidden: "hidden: notes", "hidden: pagination with filters and restart" |
| transfer | the monthly report (GET /reports/{month}) no longer excludes category `transfer` | visible: "report"; hidden: "hidden: multi-currency rounding chain", "hidden: report ties and month boundaries" |
| leg | deleting a transaction that is one leg of a transfer deletes only that transaction, not the linked one | visible: "delete transfer leg removes both" |
