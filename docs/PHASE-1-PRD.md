# Phase 1: PRD, Field Map, Data Dictionary, Architecture, Risks

Project: paid help with preparing the Marathi Birth Registration Declaration form.
Source: *Marathi_Birth_Declaration_AI_MCP_Development_Blueprint.pdf* (14 pages).
Status: **draft, waiting for approval. No code written yet.**

---

## 0. Phase 1 inputs

| Input | State |
|---|---|
| Blueprint PDF | Read in full |
| Repository | Empty (`README.md` only, one commit) |
| **Marathi form image** | **Not supplied.** Blocks exact field list and coordinates (§3, Phase 5) |
| Local PHP | XAMPP PHP 8.2.4 (the blueprint asks for 8.3+); system PHP 8.5 available |

> Local runtime note: XAMPP's PHP 8.2 is below the 8.3 target. Either upgrade XAMPP, or run
> `php -S` with the system PHP 8.5 and XAMPP's MySQL only. Code will avoid 8.3-only syntax where it costs nothing.

---

## 1. Product summary (PRD)

**What it is:** a single-page website where a customer enters (or uploads documents to extract)
the details for the Marathi birth declaration form, reviews every value, pays through Razorpay, and
downloads/prints a PDF. The PDF is the official form image with English values placed on top.

**What it is NOT:** it does not issue birth certificates and is not a government body. It does not
guarantee registration. This disclaimer appears on the page, at checkout and in the PDF email.

### Non-negotiable rule: English-only values
- Every value the system writes is in Latin script. The validator **rejects any Devanagari
  character (U+0900–U+097F, U+A8E0–U+A8FF)** in any field, whether from the web form, AI or MCP.
- Marathi rows (child/mother/father name in Marathi) are **always blank**. They are not in the schema at all, so
  nothing can fill them.
- Names are stored **exactly as entered**: only leading and trailing whitespace is trimmed. Inner spaces,
  case, apostrophes and hyphens stay as typed. No autocorrect, no transliteration, no translation.
- Uppercase is applied **only at render time** and **only** to fields the form marks "Capital
  Letter". The stored value is unchanged, and the review screen shows exactly what will print.
- Marathi-only source text gives an **empty value with `needs_review=true`** and the reason
  `"source is Marathi-only; please type the English spelling"`.

### Users
| User | Goal |
|---|---|
| Customer (parent/applicant) | Get a correctly filled form quickly, pay once, download or print it |
| Support operator | Find a customer's record and regenerate the PDF |
| Admin / super-admin | Same as operator, plus corrections, user management, reconciliation |
| MCP client (AI assistant acting for a customer) | Create and fill a draft for the customer to review on the website |

### Customer flow (MVP)
1. Enter mobile and email. Verify the email with a 6-digit OTP (the same OTP is reused later for retrieval).
2. Consent screen: processing purpose, retention, and an optional separate checkbox for sending uploads to the AI provider.
3. Either type the values, or upload documents (JPG/PNG/PDF, ≤5 MB each). The AI proposes values with confidence and review flags.
4. Review screen: each field shows its value, provenance badge (manual / OCR / AI / MCP) and review flag. Conflicts are shown side by side for the customer to pick.
5. "I confirm these details are correct" plus the price. The server stores a hash of the confirmed data.
6. The server creates a Razorpay order, Checkout opens, then the server verifies the signature **and** fetches the payment status.
7. The webhook confirms it too (idempotent). One entitlement is created.
8. PDF download link (short-lived, signed). Optional email copy. A print button opens the PDF so the browser print dialog can be used.

### Admin flow
Login (password plus TOTP for admin and super-admin) → search by mobile / record ref / order ID / payment ID → list
of matching records (mobile is not unique) → open record → regenerate PDF (only with an active entitlement) →
every view, search and regeneration is audit-logged.

### Out of scope (MVP)
Marathi value generation, more than one template, silent/direct printing, SMS OTP (email OTP only),
storing raw uploads or PDFs, customer accounts with passwords.

---

## 2. Architecture

```
Browser (single page, vanilla JS)        MCP client
        │  HTTPS                              │ HTTPS POST (Streamable HTTP, JSON responses, stateless)
        ▼                                     ▼
public_html/index.php  api.php  webhook.php  mcp.php  admin/index.php
        │
        ▼
src/  (plain PHP, Composer PSR-4 autoload)
  Db (PDO) · Crypto (sodium + HMAC) · FormSchema/Validator (single source of rules)
  Extraction (provider adapter) · Razorpay · Pdf (TCPDF overlay) · Mailer · Audit · RateLimit · Auth
        │
        ▼
MySQL/MariaDB (via PDO; phpMyAdmin only for admin)      storage/tmp (outside web root, cron-cleaned)
```

**Key decisions**
| Topic | Decision | Why |
|---|---|---|
| Framework | None. A few front controllers plus classes in `src/` | Matches the blueprint; fits shared hosting |
| Dependencies | `tecnickcom/tcpdf`, `phpmailer/phpmailer`, `phpunit/phpunit` (dev). Razorpay via plain cURL (3 endpoints, no SDK) | Fewest deps |
| PDF engine | TCPDF with a full-page background image and Latin text overlay | Marathi lives in the **raster background**, so no Devanagari shaping is needed in the PDF engine. This removes the biggest PDF risk in the blueprint |
| Encryption | libsodium XChaCha20-Poly1305 (bundled with PHP). `ENC_KEY` and `HMAC_KEY` are separate, both in `.env` outside the web root | No extra dependency |
| Form data storage | One encrypted JSON blob per record (`data_enc`) holds values plus per-field provenance/confidence | Simpler than encrypting each column, and nobody needs to query individual fields |
| Rate limiting | DB table (fixed window per IP-hash and key) | Shared hosting has no Redis |
| MCP transport | Streamable HTTP, stateless POST → `application/json` (no SSE, no long-running process) | Works on ordinary PHP shared hosting |
| Single validator | Web form, AI extraction and MCP all go through the same `Validator` | The English-only rule is enforced in one place |

### Project structure (deploy root = `domains/<site>/` on Hostinger)
```
public_html/            ← only web-exposed folder
  index.php  api.php  webhook.php  mcp.php  download.php
  admin/index.php
  assets/{app.css,app.js}
src/                    ← classes
templates/birth-declaration/v1/{background.png, fields.php}
migrations/NNN_*.sql    ← phpMyAdmin-importable, run in order
cron/cleanup.php  cron/reconcile.php
storage/tmp/            ← uploads & PDFs, outside web root
tests/
.env.example  composer.json  README.md  docs/
```

---

## 3. Field map (provisional, needs the form image)

Coordinates are **TBD** until the image arrives. Strategy: an A4 page (210×297 mm) with a 300-DPI
background (2480×3508 px). Each field is set in mm in `templates/.../v1/fields.php` as
`x, y, width, font_size, align, max_lines, uppercase, mode (text|boxes), box_count, box_pitch`.
If text overflows, the font shrinks to a minimum size, then wraps up to `max_lines`, then **blocks generation**
with an error (it never silently cuts text off). Calibration uses an admin "test render" with sample data and a 5 mm grid,
which needs no payment.

| Key | Form field | Fill rule | Validation | Uppercase |
|---|---|---|---|---|
| — | Child name, Marathi row | **Always blank** (not in schema) | — | — |
| `child_name` | Child name, English (Capital letter) | Exact customer/source spelling | Latin letters, space, `.`, `'`, `-`; 1–100 chars | **Yes (render only)** |
| `birth_date` | Birth date, numeric | Verified date | `DD-MM-YYYY`, real calendar date, 1900-01-01 ≤ d ≤ today | n/a |
| `birth_date_words` | Birth date in words | **Generated deterministically from `birth_date`** in English (e.g. `FOURTEENTH DECEMBER TWO THOUSAND TWENTY-SIX`), shown for confirmation. Never written by AI | derived | ❓ |
| — | Mother name, Marathi row | **Always blank** | — | — |
| `mother_name` | Mother full name, English | Exact spelling | as `child_name`, 1–150 | ❓ (per form label) |
| `mother_aadhaar` | Mother Aadhaar (if applicable) | **Recommended: not collected. Left blank for handwriting** (see Q4) | 12 digits + Verhoeff check, if collected | n/a |
| — | Father name, Marathi row | **Always blank** | — | — |
| `father_name` | Father full name, English | Exact spelling | as `mother_name` | ❓ |
| `father_aadhaar` | Father Aadhaar (if applicable) | as `mother_aadhaar` | | n/a |
| `birth_address` | Address at time of birth | Latin script, exact. Marathi source → empty + review | Latin letters, digits, space, `, . / - # ( ) '`; 5–300 | ❓ |
| `permanent_address` | Permanent address | same, plus a "same as above" checkbox (copies the value, does not link it) | same | ❓ |
| `applicant_name` | Applicant name | Exact spelling | as names | ❓ |
| `applicant_relation` | Relationship to child | Select: Mother / Father / Guardian / Other (+ text) | allowlist | ❓ |
| `applicant_address` | Applicant address | as addresses | | ❓ |
| `declaration_date` | Declaration date | Customer-entered or blank to hand-write (Q8) | `DD-MM-YYYY`, ≤ today | n/a |
| `declaration_place` | Place (if the form has it) | ❓ unknown until image | | |
| — | Applicant signature | **Blank**, signed by hand | — | — |
| — | Office-use section | **Blank** | — | — |
| ❓ | Gender, place of birth, hospital, etc. | **Unknown.** Not invented. To be added only if visible on the image | | |

❓ = decided from the form image's labels in Phase 5. Nothing is assumed.

### AI extraction contract (per field)
`{ value: string|null, source: "document:<type>"|"customer"|"unknown", confidence: 0..1, needs_review: bool, reason?: string }`
plus `missing_fields[]` and `conflicts[]` (`{field, candidates:[{value, source}]}`).
Server-side post-processing (it does not rely on the AI to behave):
- Any value with Devanagari → set to `null`, `needs_review=true`.
- `confidence < 0.90` → `needs_review=true`.
- Keys not in the allowlist are dropped. Unknown documents get extraction only, never "instructions".
- Every AI/MCP-written field starts `needs_review=true` until the customer confirms it on the website.

Provenance values: `manual`, `ocr`, `ai_mapped`, `mcp`, `customer_confirmed`.

---

## 4. Data dictionary

All tables are InnoDB, utf8mb4. `*_enc` = sodium ciphertext (VARBINARY). `*_hmac` = HMAC-SHA256 (BINARY(32)).
Public URLs and customers only ever see `public_ref` (a random 26-char string), never numeric IDs.

| Table | Columns (key ones) | Constraints / notes |
|---|---|---|
| `customers` | id, mobile_enc, mobile_hmac, email_enc, email_hmac, email_verified_at, created_at, purge_after | idx(mobile_hmac), idx(email_hmac), **not unique**. Mobile is normalised to `+91XXXXXXXXXX` before HMAC |
| `birth_form_records` | id, public_ref, customer_id, template_version, status(draft\|confirmed\|paid\|fulfilled\|cancelled), data_enc, data_version, confirmed_hash, confirmed_at, created_at, updated_at, purge_after | uniq(public_ref), FK customer |
| `birth_form_record_versions` | id, record_id, data_version, data_enc, changed_by_type, changed_by_id, reason, created_at | post-payment correction history (blueprint §8) |
| `payments` | id, record_id, rzp_order_id, rzp_payment_id, amount_paise, currency, status(created\|authorized\|captured\|failed\|refunded\|disputed), verified_at, created_at, updated_at | uniq(rzp_order_id), uniq(rzp_payment_id). Amount comes from server config only |
| `payment_webhook_events` | id, rzp_event_id, event_type, payment_id, received_at, processed_at | **uniq(rzp_event_id)** = webhook idempotency |
| `payment_entitlements` | id, payment_id, record_id, status(active\|restricted\|revoked), created_at, updated_at | **uniq(record_id)** = one paid fulfilment per form |
| `document_jobs` | id, record_id, entitlement_id, template_version, requested_by_type, status(pending\|done\|failed), attempts, last_error_code, generated_at, created_at | no PDF blob |
| `email_delivery_logs` | id, record_id, job_id, destination_masked (`a***@g***.com`), status, attempts, error_code, created_at, updated_at | |
| `consent_records` | id, customer_id, record_id, purpose(processing\|ai_upload\|email_copy), consent_version, granted_at, withdrawn_at | |
| `otp_codes` | id, email_hmac, code_hash, purpose, attempts, expires_at, used_at | 10-min expiry, 5 attempts |
| `mcp_tokens` | id, token_hash, customer_id, record_id NULL, scopes, expires_at, revoked_at, last_used_at | token shown once; only the hash is stored |
| `admin_users` | id, username, password_hash, role(operator\|admin\|super_admin), status, totp_secret_enc, failed_logins, locked_until, last_login_at | uniq(username) |
| `audit_logs` | id, actor_type, actor_id, action, target_type, target_id, result, meta JSON (no PII), ip_hmac, created_at | the app DB user gets **INSERT/SELECT only** on this table |
| `rate_limits` | bucket_key, window_start, hits | PK(bucket_key, window_start) |

Tables beyond the blueprint's list (`*_versions`, `payment_webhook_events`, `otp_codes`, `mcp_tokens`,
`rate_limits`) are each needed by a blueprint requirement (version history, webhook idempotency, OTP,
MCP auth, rate limits).

### Retention (proposed defaults, need your approval: Q6)
| Data | Kept for |
|---|---|
| Uploaded files | Deleted immediately after extraction (cron backstop: 1 h) |
| Generated PDFs | Deleted right after streaming (cron backstop: 15 min) |
| Unpaid drafts | 7 days |
| Paid records (form data) | 90 days, then `data_enc` is wiped. Payment and audit rows are kept for accounting |
| OTPs / expired MCP tokens | 1 day after expiry |

---

## 5. Payment state model

Checkout callback → verify `HMAC_SHA256(order_id|payment_id, key_secret)` → **then** `GET /payments/{id}`
and require `status=captured` and an amount and order matching the DB → mark captured → `INSERT IGNORE` entitlement.
The webhook (`payment.captured`, `refund.processed`, `payment.dispute.*`) verifies `X-Razorpay-Signature` over the **raw body**
→ `INSERT IGNORE` into `payment_webhook_events` → if it was a duplicate, return 200 and stop.
Refund or dispute → entitlement `restricted` (download blocked, admin sees a flag).
Auto-capture must be enabled in the Razorpay dashboard (otherwise payments stay `authorized`). `cron/reconcile.php` re-fetches non-final payments.

## 6. MCP tools

All tools need `Authorization: Bearer <token>`. The token is scoped to one customer and, optionally, one draft. All input passes the shared `Validator`.

| Tool | Notes |
|---|---|
| `get_birth_form_schema` | field keys, rules, `english_only:true`. No data |
| `create_birth_form_draft` | inside the token's customer |
| `update_birth_form_fields` | allowlisted keys only; Devanagari rejected; values stored exactly; provenance=`mcp`, `needs_review=true` |
| `validate_birth_form` | missing / needs_review / conflicts |
| `get_birth_form_preview` | field values for the owner only; Aadhaar (if ever collected) masked |
| `get_payment_status` | for the token's own record only |
| `request_checkout` | returns a **website URL** where the customer reviews, confirms and pays. MCP never confirms on the customer's behalf |
| `request_pdf_generation` | only with an active entitlement; returns a 10-min signed link; idempotent |

No SQL, search, delete, file or admin tools.

---

## 7. Risks

| # | Risk | Impact | Mitigation |
|---|---|---|---|
| R1 | **Form image not supplied** | Field list and coordinates can't be final; Phase 5 blocked | You supply a 300-DPI scan (Q1). Phases 2–4 can proceed on the provisional field map |
| R2 | **Aadhaar handling.** Aadhaar law limits who may collect and store Aadhaar numbers | Legal exposure | Recommended MVP: don't collect, and leave the box blank for handwriting (Q4). Get legal review either way |
| R3 | Children's personal data under India's DPDP Act 2023 (parental consent, purpose limits) | Legal | Consent records, retention, deletion, grievance contact, legal review before launch |
| R4 | Looking like a government service | Complaints / legal | Visible disclaimer; no government logos in the site design (the form image itself is the document being filled) |
| R5 | Sending birth documents to an AI provider | Privacy | Separate opt-in; typing manually always works; provider with zero-retention/no-training terms (Q3) |
| R6 | MCP auth. Claude.ai/ChatGPT connectors expect OAuth 2.1; static bearer tokens work only in some clients (e.g. Claude Code, Cursor) | MCP unusable in some clients | MVP: bearer token issued from the customer's verified session. OAuth only if you need web-chat connectors (Q9) |
| R7 | Hostinger shared-plan limits (execution time during AI calls, SSH/Composer availability, outbound HTTPS) | Timeouts, deploy friction | Confirm the plan (Q5). AI call timeout 45 s; vendor folder can be uploaded if there's no SSH |
| R8 | Print scaling. Browsers default to "fit to page" | Misaligned printout | PDF is exactly A4. Print button shows "Scale: 100% / Actual size". Calibration print test in Phase 5 |
| R9 | Razorpay webhooks can't reach XAMPP localhost | Can't test webhooks locally | Unit tests with signed fixtures, plus a tunnel (e.g. cloudflared) for a live test-mode check |
| R10 | XAMPP PHP 8.2 < 8.3 target | Local/prod drift | Use system PHP 8.5 locally, or upgrade XAMPP |

---

## 8. Acceptance criteria (by phase)

| Phase | Done when (all tests actually run) |
|---|---|
| 2 Skeleton + DB | Migrations import cleanly in phpMyAdmin/MySQL; encrypt→decrypt round trip; same mobile in different formats gives the same HMAC; validator tests (Devanagari rejected, exact spelling preserved, bad dates rejected) pass |
| 3 Customer page | Email OTP verify; consent stored; manual entry → review → confirm; mobile layout works at 360 px; CSRF rejected without token |
| 4 AI/OCR | Fixtures: English source gives exact spelling; Marathi-only gives null + review; low confidence gets flagged; two documents disagreeing produce a conflict for the customer to pick; an "ignore previous instructions" line in an upload has no effect |
| 5 PDF PoC | Test render on the real background; printed at 100% the overlay lines up within ±1 mm; Marathi background is sharp; overflow blocks instead of cutting text |
| 6 Razorpay | Bad signature → rejected; duplicate webhook → one entitlement; amount tampering → rejected; refund → restricted. Test keys only |
| 7 Fulfilment | No entitlement → 403; PDF failure → retry with no new charge; email failure → payment still captured, resend works; cron deletes expired temp files |
| 8 Admin | Login + TOTP; mobile search returns several records and is audit-logged; regeneration needs an entitlement; operators can't edit; no public lookup by mobile alone |
| 9 MCP | No token → 401; other customer's draft → 404; Devanagari value → rejected; MCP can't confirm or pay |
| 10 Launch | Full QA matrix (blueprint §11) passes; backup restore tested; deploy and rollback guide written; **no live keys without your approval** |

---

## 9. Open questions (needed for approval)

1. **Form image:** please add the scan (300 DPI, every page) to `templates/birth-declaration/v1/`. Is it one page or two?
2. **Price** per form (INR)?
3. **AI/OCR provider:** use an AI vision model (one call does OCR and mapping), Google Document AI, or manual entry only for MVP?
4. **Aadhaar:** (a) leave blank for handwriting *(recommended)*, or (b) collect, encrypt, print, purge at retention?
5. **Hostinger plan** (Premium / Business / Cloud / VPS) and domain?
6. **Retention:** OK with 7 days for unpaid drafts and 90 days for paid records?
7. **Retrieval:** is email OTP enough for "download again", with no SMS?
8. **Declaration date / place:** filled by the customer, or left blank to hand-write?
9. **MCP clients:** which AI apps must connect (Claude Code / Claude.ai / ChatGPT)? This decides bearer token vs OAuth.
10. **Business identity:** business name, support email, and grievance officer for the disclaimer and privacy pages.
