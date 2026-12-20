# Erman Selection and Quotation Draft API

This API is deliberately separate from Edit Mode, Project Cloud and Customer Cloud. Its bearer identity can only call the scopes assigned in the private server configuration. Privileged actions use a two-person approval gate.

## Security and authority boundary

- `fan:select` performs read-only selection against the generated server catalog.
- `quote:draft` accepts only a short-lived, identity-bound, HMAC-signed selection token from `fan:select`.
- `approval:request` lets Erman request one exact `project.write`, `customer.write`, `order.write`, `quotation.send` or `quotation.publish` action. Creating or reading a request never executes it.
- `approval:review` belongs to a separate reviewer identity. It can inspect the exact payload and approve or reject it; the requester cannot review their own request.
- Approval produces a short-lived HMAC-signed grant bound to the requester, action and canonical payload hash. A future write/send connector must atomically consume that one-use grant before performing the exact operation.
- Catalog prices come from the server catalog. Callers cannot replace catalog list prices. Explicit non-catalog manual project lines are separate, signed and subject to the same human approval.
- The default and example discount ceiling is zero. A higher ceiling must be explicitly approved and configured outside the repository.
- Models marked `needs_engineering_review` are excluded from selection and cannot enter a draft.
- Accessory matches are suggestions marked `review-required`; they are never treated as technically approved.
- Only `project-write.php` can save a draft project and its quote snapshot after consuming a separately approved, payload-bound, one-use grant. Customers, orders, email and publication remain outside this connector.
- Requests are rate-limited and written to a private audit log without storing raw request bodies.

## Deployment preparation (do not perform without approval)

1. Run `node scripts/build-agent-catalog.mjs` and the complete test suite.
2. Copy `config.example.php` to `.vensis-edit/agent-config.php` outside `public_html`.
3. Generate unique, unrelated high-entropy secrets for Erman and the Metin approver; store only their password hashes or SHA-256 digests and independently generate the signing key. Never use a human password with `secret_sha256`.
4. Keep the configured discount ceiling at `0` unless Metin approves another limit.
5. Deploy the reviewed commit to a staging or production target only after explicit approval.
6. Verify HTTPS, unauthorized/forbidden/rate-limit behavior, selection parity, token expiry, requester/reviewer separation, payload-bound approval grants, audit logging and a draft-only response before enabling a connector.

An approval decision is not an instruction to deploy. Production deployment and the future execution connector still require explicit user approval.

The OpenAPI file is blocked from public HTTP access by the directory `.htaccess`; use the repository copy when configuring an approved connector.

## Project creation and update (v1.3)

1. Select a fan and create a quote with signed selection tokens. `quote-draft.php`
   returns `projectWritePayload`, including a valid, deterministic `prj_` ID and
   a signed quote snapshot. It does not persist a project or quote.
2. Request `project.write` approval with this payload unchanged and a stable
   `idempotencyKey`. Validation runs before asking a person to approve. Read the
   returned `approval.payload`; never reconstruct it from the summary.
3. Metin explicitly reviews the visible summary through the separate connector.
   The existing 15-minute grant, identity separation and configured discount ceilings
   remain in effect. Expired grants require a newly approved request.
4. Execute `approval.payload` unchanged. Project, quotation snapshot and receipt
   are written in the same private Project Cloud transaction. The quote remains
   a draft; no email, published quotation or order is created.
5. Read `project-read.php` using `projectId` or `requestId`. Only projects with an
   execution receipt belonging to this API identity are visible.

To update a draft, pass the existing `project.id` and its exact `expectedUpdatedAt`
to the quote tool. For a narrow catalogue presentation repair, also pass
`project.updateMode: catalog-presentation`. That mode can refresh only the title,
series code, catalogue image and other non-commercial presentation fields of a
visible draft or quoted project; stored quantities, prices, discounts, duty points,
status and metadata are retained. A stale version, deletion, missing project,
order or unapproved discount blocks the write before approval is consumed. Create never
overwrites an existing project. A repeated ID cannot produce a duplicate.

For a separately approved product-note-only update, pass
`project.updateMode: line-description`. This mode changes only the user-supplied
line descriptions while retaining every other saved project field. ATEX or other
certification text supplied through this field must be labelled as a project
requirement unless matching verified catalogue certificate data is available.

Already-approved legacy flat project summaries are converted from verified
catalogue data after verifying their **original** payload hash. Their original
quote ID is retained as `sourceDraftId`; the regenerated signed quote's `draftId`
is returned and stored. The legacy memory-only draft is not represented as an
independently recovered stored quotation.

Validation: `PHP_BIN=/path/to/php node --test tests/agent-project-runtime.test.mjs`
executes isolated PHP storage tests. It never touches production projects.


## Read-only project inventory for date-range reporting (v1.4)

`project-list.php` lists Project Cloud **projects**, not a complete register of quotations.
It is a POST operation requiring the new, separately granted `project:list` scope
(and the same HTTPS, bearer authentication, rate limits and audit trail as existing
agent endpoints). **Do not grant this scope to the default integration identity
automatically**: it allows access to project names, customer references and last
quotation numbers across the entire Project Cloud, including projects created
outside the agent connector. Keep it restricted to an explicitly authorized
reporting identity.

Request example:

```json
{"from":"2026-09-14","to":"2026-10-13","dateField":"createdAt","limit":100,"offset":0}
```

Dates are inclusive Europe/Istanbul days; the filter uses a **project creation
or update timestamp**, not the quotation issue or send date. The response
contains `total`, `snapshot`, `nextOffset` and `projects`. To collect every
record, continue while `nextOffset` is not null, sending the same dates,
dateField and returned `snapshot` on each page. An inventory change produces
409 and requires restarting at offset zero. Do not declare a list complete
unless all pages were read and the totals match. Sorting is deterministic.

This endpoint makes a complete *project* inventory available for read-only
reconciliation; it does **not** recover unsynced browser-only projects or
historic quotation documents/revisions. The current quotation editor stores
its active quotation in browser storage, while the project record holds the
last quotation number. A separate versioned, server-persisted quotation ledger
and send/issue status are required before calling any date-range report an
exhaustive record of *issued offers*.

Deploy only after review, server test and explicit production approval, then
provision the new reporting scope in the PRIVATE agent configuration and
register the endpoint as a connector action. Updating this repository alone
does not deploy the service or extend the installed ChatGPT connector.


## Catalog model and accessory lookup (v1.5)

The authenticated POST `catalog-lookup.php` endpoint uses the existing
`fan:select` permission. Request `{"kind":"fan","query":"AXW/ATEX 35-4M-0.18"}`
for a direct model choice, or `{"kind":"accessory","query":"cr5n"}` for a
catalogue accessory. Partial or ambiguous matches provide candidates only;
repeat lookup with an exact stable ID to select a specific eligible model.
A unique eligible exact model yields a short-lived, identity- and
catalog-bound token. It creates a commercial catalogue draft without
asserting a calculated duty point or technical suitability. Existing
engineering-review, unpriced and catalog-only blocks remain in place.

The quote endpoint continues to accept accessories by catalog ID and
whole-number total quantity for that fan line. Project drafts preserve the
accessory as its own item, linked by parentItemKey to the fan. Prices and
currency come from the server catalog; compatibility remains review-required.
Missing catalog products or accessories must not be invented, substituted
or priced from an old email. The separate exact-payload approval and
single-use grant are still required.

The ChatGPT bridge must register the new read-only lookup action and
forward its JSON to this authenticated endpoint before this functionality
can be used from the installed plugin. Deploy only after testing and explicit
production approval; no new credential or elevated scope is required.


### Compatibility with the existing connector schema

Until the connector registers the dedicated lookup endpoint, the authenticated
`select.php` endpoint also accepts an explicit reserved series selector.
Example: `{"airflowM3h":1,"pressurePa":1,"filters":{"series":["catalog:fan:AXW/ATEX 35-4M-0.18"]}}`.
For accessories use `catalog:accessory:cr5n`. The 1/1 numbers are transport
markers only, never written to the quote or project as operating points.
The mode returns the same read-only catalogue response and signed tokens as
the dedicated lookup endpoint. Do not combine it with technical filters or
tolerance. Ordinary engineering selection requests remain unchanged.
Use the dedicated endpoint for new integrations.

## Configured quotation discounts (v1.6)

Line `discountPercent` and request-level `globalDiscountPercent` accept 0–100.
The overall discount applies after line discounts, including accessory subtotals.
The effective combined discount may not exceed the lesser of the private global
and requester-identity ceilings. The default is zero. To allow 30 percent for
the quotation requester, set the private global ceiling to at least 30 and
the `erman` identity's `maximum_discount_percent` to 30. Preserve lower
limits on other identities and keep credentials in the private configuration.
The signed draft stores effective per-item rates, including on accessories, so
the Suite workspace and quotation print calculate the same totals. When
appending, discounts in the request apply only to the newly submitted items.
Discounted project writes require the server-signed quote and the exact human
approval grant; unsigned/legacy discount writes are rejected. The current ceiling
is checked again during project write. Existing order/status/version protections
remain. Update the installed connector schema to expose numeric line and global
discount fields; its existing zero-only schema is not changed by a repository deploy.
### Append catalog products to an existing quotation

Read the target project and use its exact ID and updatedAt. In the existing
ChatGPT connector, look up the model using the series selector
`catalog:append-fan:AXD 35-2T-0.37` with the same 1/1 transport markers.
A partial match only lists candidates. Repeat with the exact chosen code or
stable ID. The dedicated lookup endpoint accepts `appendToProject: true`.
Submit the new lines to the usual draft action with the existing project ID
and expectedUpdatedAt. New API clients may instead use normal catalog tokens
and the explicit project updateMode `append-catalog`.

The preview contains the full quote total and the complete project. Check
`projectWritePayload.quoteDraft.catalogAppend`, the project ID and added item
count before requesting approval. Forward the payload unchanged through the
usual approval, save and readback actions. An append token requires a project.
The current private discount ceilings and existing order restrictions also apply to appends.
If the project changes, read it again and obtain approval for the new preview.


## Project-only manual quotation lines

Manual non-fan equipment or service rows (e.g. an automation panel) are independent
of catalog products and fan accessories, with an explicit project-specific EUR
unit price. They use the existing custom non-fan project item format, not a
catalog ID. Never use manual lines to replace a catalog item's list price or to
represent an unverified fan selection. Manual prices are user-provided, not
catalog prices. They do not change the shared catalog.

New API clients may submit a line containing
`{"manual":{"model":"OTMS – Otopark otomasyon panosu","unitPrice":13092,"currency":"EUR"},"quantity":1,"discountPercent":0,"description":"1 sistem"}`.
The installed connector may transport the very same explicit manual descriptor
as `selectionToken: "manual-line:{\"model\":\"OTMS – Otopark otomasyon panosu\",\"unitPrice\":13092,\"currency\":\"EUR\"}"`.
This reserved input is not a fan selection token; the server validates it as a
manual item and signs the resulting exact quote and project payload. Fan lines
continue to require valid signed selection tokens with catalog prices. Manual
lines accept no linked accessories and support EUR only. Quantity, line and
request-level discounts, currency consistency and the configured discount
ceiling are checked. For a fixed net price use zero line and global discount.
Submit a manual row after all fan rows to make it the last quotation line.
For an append to an existing project, use `manual.appendToProject: true` (also
available in the reserved JSON descriptor) and the read-back project ID and
expectedUpdatedAt; existing append status, version and approval guards apply.
No project is saved by the draft action. The separate exact-payload human
approval and one-use grant remain mandatory for any write. Deploy only after
review, server test and explicit production approval.


## Project-specific quotation note
Supply `notes` in a new quote draft to persist an additional project-level note
in the signed project metadata. The Suite quotation editor appends it to the
standard Teklif Notu text when converting the project; unchanged reusable
settings and other projects retain their own notes. Explicit nonempty notes on
a signed catalog append update that project's additional note. Omitting notes
on an append preserves the stored note. Earlier signed draft payloads and
projects without this field remain compatible. The approval gate is unchanged.


## Independent catalog accessory discounts
An accessory may include `discountPercent` independently of the parent fan.
For installed connectors with only the id and quantity fields, use the explicit
reserved descriptor `discount:40:fc101-p2k2` in the accessory ID field. The
server extracts the exact catalog ID, applies the discount ceiling and combines
the requested rate with any global rate. The catalog list price is unchanged;
identity, signed quote, exact human approval and compatibility checks remain.
Existing accessory calls without an individual discount retain prior behavior.
