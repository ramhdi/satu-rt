# Satu RT — Product & Technical Specification

Status: **v1.1 (agreed; P0 scaffold done)** · Last updated: 2026-12-15

Satu RT is a resident administration app for a single Indonesian RT (Rukun Tetangga, ~300 residents). Its users are the RT administrators — primarily the Ketua RT — who are often older, non-technical people using low-to-mid-range Android phones.

This document is the single source of truth for building the system. It is written to be executed and maintained primarily by coding agents; keep it updated when decisions change.

---

## 1. Goals & non-goals

### Goals
1. **Population data management** (primary): houses, family cards (KK), residents, and population events (births, deaths, moves in/out).
2. **Dashboard & reports** (primary): population summary, monthly mutation report, lists, exportable as PDF/Excel.
3. **Document scan** (primary, mobile): photograph a KTP or KK; OCR pre-fills the form; a human reviews before saving.
4. **Offline-capable mobile app**: browse data and enter drafts/scans without connectivity; sync later.
5. **Finance** (later phase): monthly dues, event donations, cash book.

### Non-goals (for now)
- Multi-tenancy (multiple RTs/RWs). The system serves exactly one RT.
- Resident-facing access. Only RT administrators use the system.
- Integration with government systems (Dukcapil/SIAK). No API access exists.
- Storing scanned document images (see §7).
- Paperwork / surat pengantar generation (later feature, §12).

---

## 2. Glossary

Code, database tables/columns, and enum values are in **English**. The UI is **Bahasa Indonesia only**. This glossary maps the two.

| Code (English)          | Indonesian (UI)          | Meaning |
|-------------------------|--------------------------|---------|
| `household_unit`        | Rumah / Unit hunian      | A physical dwelling in the RT (house, room block, etc.) |
| `family`                | Keluarga / KK            | A family registered on one Kartu Keluarga |
| `family_card_number`    | Nomor KK                 | 16-digit KK number |
| `resident`              | Warga                    | A person tracked by the RT |
| `nik`                   | NIK                      | 16-digit national ID number |
| `id_card`               | KTP                      | Kartu Tanda Penduduk |
| `mutation`              | Mutasi                   | A population event (birth, death, move in/out, …) |
| `residency_type`        | Status tinggal           | Permanent / rented / boarding / temporary |
| `head` (role)           | Ketua RT                 | RT head |
| `secretary` (role)      | Sekretaris               | |
| `treasurer` (role)      | Bendahara                | |
| `dues`                  | Iuran                    | Recurring household fee (phase 5) |
| `donation`              | Sumbangan / Donasi       | Event-based contribution (phase 5) |
| `cash_book`             | Buku kas                 | Ledger of income/expenses (phase 5) |

---

## 3. Users, roles & UX principles

### Roles
| Role        | Population data | Reports | Finance (P5) | Manage users |
|-------------|-----------------|---------|--------------|--------------|
| `head`      | read/write      | yes     | read/write   | yes          |
| `secretary` | read/write      | yes     | read         | no           |
| `treasurer` | read            | yes     | read/write   | no           |

- Expected 2–4 accounts total.
- Users are **deactivated, never deleted** (audit trail integrity).
- **Handover**: when a new Ketua RT is elected, the outgoing head (or a server-side artisan command as fallback) promotes another user to `head`; the old head is demoted or deactivated. Command: `php artisan satu-rt:transfer-head {username}`.

### UX principles (mobile is primary)
- Designed for older, non-technical users on low-end Android phones.
- Large base font (≥16sp body, scalable with system font size), tap targets ≥48dp, high contrast.
- Bottom navigation with **at most 4 items**: `Beranda` (dashboard), `Warga` (residents/search), `Pindai` (scan), `Lainnya` (more: houses, families, reports, settings).
- Search-first: a prominent search bar (name, NIK, KK number, house number).
- Plain Indonesian wording, no jargon. Icons always paired with text labels.
- Confirm every destructive or irreversible action with a clear dialog.
- Always show sync state clearly (e.g. "3 data belum terkirim").

---

## 4. Architecture

```
                 ┌──────────────────── VPS (docker compose) ─────────────────────┐
 Flutter app ───▶│ caddy (TLS, reverse proxy)                                    │
 (primary)       │   └─▶ app: Laravel (php-fpm/FrankenPHP)                       │
 Browser ───────▶│         ├─ /api/v1/*   JSON API (Sanctum tokens) ─ Flutter    │
 (secondary)     │         ├─ /admin/*    Filament web panel (session auth)      │
                 │         ├─▶ db: PostgreSQL                                    │
                 │         └─▶ ocr: FastAPI + PaddleOCR (internal network only)  │
                 │   worker: same Laravel image, `queue:work` (database driver)  │
                 │   scheduler: same image, `schedule:work`                      │
                 │   backup: nightly encrypted pg_dump → offsite                 │
                 └───────────────────────────────────────────────────────────────┘
```

### Principles
- **All business rules live in Laravel Action classes** (`app/Actions/...`). Both API controllers and Filament resources call the same Actions. No business logic in controllers, Filament resources, or Flutter.
- **The Flutter app is the primary client** with full feature coverage. The Filament web panel is secondary (desktop printing, iOS fallback), built mostly from generated Filament resources with minimal custom UI effort.
- **The API contract is generated and enforced**: Scramble generates OpenAPI from Laravel; the Dart API client is generated from that spec. Contract drift breaks the Flutter build.
- **The OCR service is stateless and internal**: not exposed publicly, never persists images.

---

## 5. Tech stack

Use the **latest stable** versions at project start and pin them.

### Backend (`/backend`)
| Concern | Choice |
|---|---|
| Framework | Laravel 13, PHP 8.4 |
| Web admin panel | Filament 5 |
| API auth | Laravel Sanctum (personal access tokens, one per device) |
| API docs/contract | `dedoc/scramble` → OpenAPI 3 at `/docs/api.json` |
| Audit log | `spatie/laravel-activitylog` |
| PDF | `barryvdh/laravel-dompdf` (low RAM, no headless browser) |
| Excel | Filament exporters (web); `openspout/openspout` for API exports |
| Queue | `database` driver (no Redis) |
| Tests | Pest |
| Static analysis | Larastan (level max practical, target ≥8) |
| Formatting | Laravel Pint |
| Agent tooling | **Laravel Boost** (MCP server + AI guidelines) |

Single check command: `composer check` → runs Pint (test mode), Larastan (level 8, on `app`/`routes`/`database`), Pest. From the host: `./dev check-backend`. Tests run against a real Postgres test DB (`satu_rt_test`), not SQLite.

### Database
- **PostgreSQL** (latest stable).
- Primary keys: **UUIDv7** (`HasUuids`) for all syncable entities, so the mobile app can create records offline with client-generated IDs.

### Mobile (`/mobile`)
| Concern | Choice |
|---|---|
| Framework | Flutter (latest stable), Android first; iOS-ready codebase |
| Min Android | Flutter's current minimum (≈ Android 7 / API 24) |
| State management | Riverpod |
| Routing | go_router |
| Local DB | drift (SQLite) **encrypted with SQLCipher**; key in secure storage |
| HTTP | dio + **generated client** from OpenAPI (`openapi-generator`, `dart-dio`) |
| Secure storage | flutter_secure_storage |
| App unlock | local_auth (fingerprint) + app PIN |
| Connectivity | connectivity_plus |
| Document capture | a document-scanner plugin with edge detection & auto-crop (choose at implementation time; must work on low-end Android, prefer one that also supports iOS) |
| Sharing | share_plus (share PDFs to WhatsApp etc.) |
| i18n | Flutter `intl` / ARB, `id` locale only |

Single check command: `./dev check-mobile` → `dart format --set-exit-if-changed`, `flutter analyze`, `flutter test` (Flutter runs in a container; the host has no SDK).

Build split APKs per ABI to keep download size small.

### OCR service (`/ocr`)
| Concern | Choice |
|---|---|
| Framework | FastAPI, Python 3.13 (newest version `paddlepaddle` supports) |
| Dependencies | **uv**: `pyproject.toml` + committed `uv.lock`; image build uses `uv sync --locked` |
| OCR engine | PaddleOCR 3.x (CPU), `paddlepaddle==3.2.2` pinned (added in P3, see §7) |
| Image ops | OpenCV (deskew, contrast, perspective fallback) |
| Tests | pytest with fixture images (synthetic/redacted only — no real IDs in the repo) |
| Lint/format | ruff |

Single check command: `./dev check-ocr` → uv lock --check, ruff check, ruff format --check, pytest.

### Deployment (`/deploy`)
- `compose.yaml`: `caddy`, `app`, `worker`, `scheduler`, `db`, `ocr`, `backup`.
- `ocr` and `db` on an internal network only.
- Caddy handles automatic HTTPS.
- Secrets via `.env` (not committed); `.env.example` committed.

### Repository layout (monorepo)
```
/backend      Laravel app (API + Filament)
/mobile       Flutter app
/ocr          FastAPI OCR service
/deploy       compose.yaml (dev stack now; prod overrides + Caddy + backups later), .env.example, DB init
/docs         SPEC.md (this file), ADRs, API notes
dev           Single entry point script (no host toolchains needed): ./dev up | check | artisan | mobile …
AGENTS.md     Agent instructions: how to run, test, check each component
CLAUDE.md     Points to AGENTS.md
.mcp.json     Laravel Boost MCP server (runs via ./dev)
```

---

## 6. Data model

All tables have `created_at`, `updated_at`. Syncable tables additionally have `version` (int, optimistic locking), `sync_revision` (bigint, see §8), and `deleted_at` (soft delete / tombstone).

### `users`
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| name | string | |
| username | string unique | login identifier |
| phone | string nullable | |
| password | string | hashed |
| role | enum `head\|secretary\|treasurer` | |
| is_active | bool | |
| last_login_at | timestamp nullable | |

Only one active `head` at a time (enforced in Action + partial unique index).

### `household_units` (Rumah) — syncable
| Column | Type | Notes |
|---|---|---|
| id | uuid PK | |
| block | string nullable | e.g. "A" |
| number | string | e.g. "12", "12A" |
| address | string | full street address |
| ownership_status | enum `owner_occupied\|rented\|boarding_house\|vacant\|other` | |
| owner_name | string nullable | owner may live elsewhere |
| owner_phone | string nullable | |
| notes | text nullable | |

Unique: (`block`, `number`) where `deleted_at` is null.

### `families` (KK) — syncable
| Column | Type | Notes |
|---|---|---|
| id | uuid PK | |
| family_card_number | char(16) unique nullable | nullable for families whose KK is unknown yet |
| head_resident_id | uuid FK → residents nullable | |
| household_unit_id | uuid FK → household_units nullable | where the family actually lives |
| card_address | string | address printed on the KK |
| card_rt / card_rw | string | |
| card_village | string | Kelurahan/Desa |
| card_district | string | Kecamatan |
| card_city | string | Kabupaten/Kota |
| card_province | string | |
| card_postal_code | string nullable | |
| card_issued_on | date nullable | |

### `residents` (Warga) — syncable
| Column | Type | Notes |
|---|---|---|
| id | uuid PK | |
| nik | char(16) unique nullable | null allowed (e.g. newborn not yet registered); globally unique — a returning resident reuses their record |
| full_name | string | |
| birth_place | string nullable | |
| birth_date | date nullable | |
| sex | enum `male\|female` | |
| religion | enum `islam\|protestant\|catholic\|hindu\|buddhist\|confucian\|folk_belief` nullable | folk_belief = Kepercayaan terhadap Tuhan YME |
| marital_status | enum `single\|married\|divorced\|widowed` nullable | Belum kawin / Kawin / Cerai hidup / Cerai mati |
| education | enum (KK categories, see below) nullable | |
| occupation | string nullable | free text as printed on KTP/KK |
| blood_type | enum `a\|b\|ab\|o\|unknown` nullable | |
| family_relationship | enum `head\|spouse\|child\|child_in_law\|grandchild\|parent\|parent_in_law\|other_relative\|domestic_worker\|other` nullable | Hubungan dalam keluarga |
| nationality | enum `wni\|wna` | |
| father_name | string nullable | from KK |
| mother_name | string nullable | from KK |
| phone | string nullable | |
| family_id | uuid FK → families nullable | |
| household_unit_id | uuid FK → household_units nullable | current dwelling |
| residency_type | enum `permanent\|rented\|boarding\|temporary` | Tetap / Kontrak / Kos / Sementara |
| id_card_address | string nullable | KTP address if different from domicile (non-local KTP) |
| status | enum `active\|moved_out\|deceased` | **derived from mutations**; not edited directly |
| notes | text nullable | |

Education enum (KK categories): `none`, `not_finished_primary`, `primary`, `junior_high`, `senior_high`, `diploma_1_2`, `diploma_3`, `bachelor_diploma_4`, `master`, `doctorate`.

### `mutations` (Mutasi) — syncable, append-only
| Column | Type | Notes |
|---|---|---|
| id | uuid PK | |
| type | enum `birth\|death\|move_in\|move_out\|move_within\|family_change` | |
| resident_id | uuid FK → residents | |
| occurred_on | date | |
| from_household_unit_id | uuid nullable | for move_within / move_out |
| to_household_unit_id | uuid nullable | for move_in / move_within / birth |
| external_address | string nullable | origin (move_in) or destination (move_out) outside the RT |
| notes | text nullable | |
| recorded_by | FK → users | |
| voided_at | timestamp nullable | mutations are never edited or deleted; mistakes are voided |
| voided_by | FK → users nullable | |
| void_reason | string nullable | |

Rules (enforced in Actions):
- `birth` / `move_in` → resident `status = active`, sets `household_unit_id`.
- `death` → `deceased`. `move_out` → `moved_out`, clears `household_unit_id`.
- `move_within` → updates `household_unit_id`.
- Voiding a mutation recomputes the resident's status from the remaining non-voided mutations.
- Creating a new resident always requires an initial `birth` or `move_in` mutation (for residents present at system start, use `move_in` with the initial data-entry date and a note "data awal").

### `activity_log`
Provided by `spatie/laravel-activitylog`. Logs every create/update/delete/void on syncable entities, plus user management, logins, and report exports. Store `causer` (user), device token id, before/after attributes.

### NIK validation (shared rule)
NIK = 16 digits: `PPKKCC DDMMYY SSSS`
- `PP` province, `KK` city/regency, `CC` district (Kemendagri codes).
- `DD` birth day; **+40 for females**. `MM` month, `YY` year.
- `SSSS` serial (non-zero).

Validation produces **warnings, not hard errors** (real-world data has inconsistencies): mismatch with `birth_date`, mismatch with `sex`, invalid date. Implemented once in the backend (`App\Support\Nik`) and mirrored in Dart for offline/scan forms; both share a test-vector fixture file (`/docs/fixtures/nik_vectors.json`).

---

## 7. Document scan (KTP & KK)

### Principles
- **Images are never stored** on the server: processed in memory, never written to disk by our code, never logged. OCR text is never logged either.
- On device, the photo lives in app-private storage **only until** the resulting form is saved or discarded, then is deleted.
- **A human always reviews** OCR output before anything is saved. No auto-save.

### Flow
1. User taps `Pindai` → chooses `KTP` or `KK`.
2. Document scanner plugin captures with edge detection & auto-crop; app downscales to max ~2000px long edge, JPEG quality ~85.
3. **Online**: upload immediately. **Offline**: queue the photo locally (see §8); the user sees it under "Menunggu dipindai". When online, it uploads automatically and becomes "Siap diperiksa" (ready to review).
4. `POST /api/v1/scans` (multipart: `image`, `document_type=ktp|kk`). Laravel forwards the bytes to the OCR service synchronously (timeout 60s) and returns structured fields. No queue — queuing would require persisting the image.
5. App shows a **review form**:
   - Fields pre-filled; low-confidence fields highlighted.
   - NIK validation warnings shown.
   - **Matching**: by NIK (KTP) or KK number (KK). If a match exists, show a side-by-side diff "Data lama → Data baru" and let the user pick per field; otherwise create new.
   - For KK: list of members; each can be matched/created; KK header creates/updates the `family`.
6. On save: normal create/update Actions run (with mutations where needed, e.g. `move_in` for new residents). Local photo deleted.

### OCR service API (internal)
- `POST /v1/ocr/ktp` and `POST /v1/ocr/kk`, body: image bytes; header `X-Internal-Token` (shared secret).
- Response:
```json
{
  "document_type": "ktp",
  "fields": {
    "nik": {"value": "3171234567890001", "confidence": 0.98},
    "full_name": {"value": "BUDI SANTOSO", "confidence": 0.95}
  },
  "members": [],
  "warnings": ["nik_birthdate_mismatch"],
  "processing_ms": 3200
}
```
- `members` is used for KK (one object of `fields` per table row).
- Field names match the backend data model (§6). Enum values are normalized by the OCR service (e.g. "LAKI-LAKI" → `male`, "BELUM KAWIN" → `single`).

### KTP fields
Province, city, NIK, name, birth place/date, sex, blood type, address, RT/RW, village, district, religion, marital status, occupation, nationality.

### KK fields
Header: KK number, head of family name, address, RT/RW, village, district, city, province, postal code.
Members table 1: name, NIK, sex, birth place, birth date, religion, education, occupation, blood type.
Members table 2: marital status, marriage date, family relationship, nationality, passport no., KITAP no., father name, mother name.

### Implementation approach
- Pipeline: decode → orientation/deskew → PaddleOCR text detection + recognition → **rule-based field extraction** using label anchors (e.g. "NIK", "Nama", "Tempat/Tgl Lahir") and regexes → normalization → confidence aggregation.
- KK requires table/row reconstruction from text box coordinates (group by y, assign columns by x relative to header labels).
- **Order**: KTP first (fixed layout), KK second (harder).
- Test fixtures must be **synthetic or fully redacted**; never commit real ID images.
- **Engine version (tested 2026-12-15, Python 3.13, 2 vCPU, synthetic KTP, PP-OCRv5 mobile det + Latin rec):** `paddlepaddle` 3.3.1 crashes with oneDNN enabled ([Paddle #77340](https://github.com/PaddlePaddle/Paddle/issues/77340)) and takes ~9–10 s with it disabled; 3.2.2 with oneDNN takes ~2.5 s, peak ~0.9 GB. Keep 3.2.2 until the bug is fixed. Accuracy on real photos is still unmeasured.
- The image needs `libgl1`, `libglib2.0-0`, `libgomp1` (paddlex depends on non-headless OpenCV) and will be ~2 GB. Bake models into the image; no runtime downloads.
- Target: ≤10s per document on 2 vCPU; RAM budget ~1.5–2 GB for the OCR container (to be measured; VPS RAM can be upgraded).

---

## 8. Offline mode & sync

### Authentication
1. **First login requires internet**: `POST /api/v1/auth/login` (username, password, device_name) → Sanctum token, scoped to that device.
2. Token stored in secure storage. Tokens expire after **90 days of inactivity** (sliding).
3. User sets a **4–6 digit app PIN** on first login; fingerprint unlock optional (local_auth).
4. Daily use: PIN/fingerprint unlocks the app locally — **works offline**.
5. 5 wrong PIN attempts → local data wiped and full online login required.
6. The head can list and **revoke devices** (from app or web panel). A revoked device is wiped on its next sync (server returns 401 → app clears local DB and secure storage).

### Local data
- Encrypted SQLite (drift + SQLCipher) containing: `household_units`, `families`, `residents`, `mutations` (non-voided), and the dashboard snapshot.
- ~300 residents → full dataset is small; the app keeps a **full replica**.

### Pull (server → device)
- Every syncable row has `sync_revision` — a value from a single global Postgres sequence, assigned on every insert/update/soft-delete.
- `GET /api/v1/sync/pull?since={revision}` → all rows (all syncable entities) with `sync_revision > since`, including tombstones, plus the new cursor. Paginated.
- Triggered on app open, on connectivity regained, after any push, and by pull-to-refresh.

### Push (device → server): outbox
- Every local write while offline (and online, for uniformity) goes into an **outbox** of operations:
```json
{
  "op_id": "uuidv7",
  "entity": "resident",
  "action": "create|update",
  "id": "uuidv7",
  "base_version": 3,
  "payload": { "...changed fields..." }
}
```
- `POST /api/v1/sync/push` with ordered ops. Server processes each op in its own transaction through the normal Actions and returns a per-op result:
  - `applied` (new version),
  - `conflict` (server copy included) — when `base_version` ≠ current version,
  - `rejected` (validation errors).
- **Idempotent** on `op_id` (server stores processed op ids for 30 days).
- Mutations are create-only (and void), so they never conflict.
- **Conflict UI**: the app lists conflicts under "Perlu diperiksa" and shows "Data Anda" vs "Data di server" per field; the user chooses, producing a new op with the current version.

### Offline write scope (v1)
| Entity / action | Offline |
|---|---|
| Residents: create, update | ✅ |
| Families: create, update | ✅ |
| Mutations: create | ✅ |
| Scan: capture & queue | ✅ (OCR runs when online) |
| Household units: create/update | online only (v1) |
| Void mutation, user/device management, reports | online only |

All other screens remain readable offline from the local replica.

---

## 9. Dashboard & reports

### Dashboard (`Beranda`)
- Tiles: total active residents, families, occupied/vacant household units.
- Breakdown by sex, age group, religion, residency type.
- This month's mutations (births, deaths, in, out).
- Sync status / pending items.
- Offline: computed locally from the replica; label "Data per {last sync time}".

### Age groups
- Summary: `0–4` (balita), `5–14`, `15–64`, `65+`; plus `17+` voter eligibility (or married).
- Detailed: 5-year bands up to `75+`.

### Reports
| ID | Report | Content |
|---|---|---|
| R1 | Rekap penduduk | Totals by sex × age band, religion, marital status, education, residency type |
| R2 | Laporan mutasi bulanan | For a month: starting population, births, deaths, moved in, moved out (by sex), ending population. Invariant: start + births + in − deaths − out = end |
| R3 | Daftar KK | Each family with its members |
| R4 | Daftar warga per rumah | Each household unit with occupants |
| R5 | Filtered lists | Voters (17+ or married), under-5, elderly (60+), and arbitrary filters from the resident list |

- Formats: **PDF** (A4, printable, with RT header and signature block) and **Excel**.
- Generated **server-side**: `GET /api/v1/reports/{id}?format=pdf|xlsx&...params` → file. Mobile downloads and opens the **share sheet** (e.g. WhatsApp). Report generation requires online.
- Exports are recorded in the activity log.
- The official kelurahan/RW template for R2 is **TBD** (owner will provide); build R2 so the layout is isolated in one Blade view for easy adjustment.

---

## 10. API outline (`/api/v1`)

All endpoints except login require a Sanctum bearer token. JSON, snake_case. Errors use Laravel's standard validation format. Full contract = generated OpenAPI.

```
POST   /auth/login                  username, password, device_name → token, user
POST   /auth/logout                 revoke current device token
GET    /auth/me
GET    /devices                     (head) list device tokens
DELETE /devices/{id}                (head) revoke

GET    /users  POST /users  PATCH /users/{id}           (head)
POST   /users/{id}/transfer-head                         (head)

GET    /household-units  POST  GET/{id}  PATCH/{id}  DELETE/{id}
GET    /families         POST  GET/{id}  PATCH/{id}
GET    /residents        POST  GET/{id}  PATCH/{id}     ?search=&status=&residency_type=&age_min=&age_max=&...
GET    /mutations        POST  GET/{id}
POST   /mutations/{id}/void                              reason

GET    /sync/pull?since=
POST   /sync/push

POST   /scans                       multipart image + document_type → OCR result (not persisted)

GET    /dashboard
GET    /reports/{report_id}?format=pdf|xlsx&...
```

---

## 11. Security & privacy

KTP/KK data is personal data under **UU PDP (UU No. 27/2022)**.

- HTTPS only (Caddy). HSTS.
- Login rate limiting (5 attempts / minute / username+IP) and temporary lockout.
- Passwords hashed (Laravel default). Minimum 8 characters.
- Device-scoped tokens, revocable; inactive expiry 90 days.
- Local mobile DB encrypted (SQLCipher); key in Android Keystore via secure storage.
- No scan images persisted server-side; no images/OCR text in logs.
- OCR service and database are not publicly reachable.
- No resident data sent to third-party services (no cloud OCR/LLM, no third-party analytics). Crash reporting, if added, must strip PII.
- **Backups**: nightly `pg_dump`, encrypted (e.g. `age`), pushed offsite (e.g. rclone); retain 30 daily + 12 monthly. Documented and tested **restore procedure** in `/deploy/README.md`.
- Activity log retained indefinitely (small data volume).

---

## 12. Phases & task breakdown

### P0 — Foundations
- [x] Monorepo scaffold, `AGENTS.md` (+ `CLAUDE.md` pointer), `.editorconfig`, `.gitignore`, `./dev` wrapper.
- [x] Laravel app with Boost, Pest, Larastan, Pint, `composer check`; Sanctum, Filament panel (`/admin`), Scramble (`/docs/api`); hello-world `/api/v1/ping` and `/api/v1/health`.
- [x] Flutter app scaffold (Riverpod + Dio) with a status screen calling `/api/v1/health`; `./dev check-mobile`. (Debug APK build not yet verified on this VPS — RAM-limited.)
- [x] FastAPI scaffold with ruff, pytest, token-protected stub `/v1/ocr/ktp|kk`; `./dev check-ocr`.
- [x] `deploy/compose.yaml` running db, app, worker, ocr locally; `.env.example` (secrets generated by `./dev`).
- [ ] Production compose (Caddy, backups, no bind mounts, prod Dockerfile for backend).
- [ ] CI (if/when a git remote exists): run all three `check` commands.

### P1 — Backend core + web panel
- [ ] Migrations & models for §6 (UUIDv7, version, sync_revision, soft deletes).
- [ ] Actions: create/update units, families, residents; record/void mutations; status derivation.
- [ ] NIK validator + shared test vectors.
- [ ] Users, roles, policies; head transfer command/endpoint.
- [ ] Activity logging.
- [ ] REST API (§10) + Scramble OpenAPI.
- [ ] Filament panel: resources for all entities, dashboard widgets, user management.
- [ ] Reports R1–R5 (PDF + Excel), dashboard endpoint.
- [ ] Seeders with realistic **fake** data (~80 units, ~300 residents).

### P2 — Mobile app (online)
- [ ] Generated Dart client from OpenAPI; regeneration script.
- [ ] Login, PIN setup, fingerprint unlock, device revocation handling.
- [ ] Navigation shell (4 tabs), accessibility-first theme.
- [ ] Residents: search, list, detail, create/edit; mutations (move in/out, birth, death, move within).
- [ ] Families & household units screens.
- [ ] Dashboard; reports download + share.

### P3 — Scan: KTP
- [ ] OCR service: KTP pipeline + normalization + tests with synthetic fixtures.
- [ ] `/scans` endpoint (in-memory proxy, size limits, timeout).
- [ ] Mobile: capture, review form, NIK warnings, match/diff with existing resident.
- [ ] Measure RAM/latency on the VPS; adjust.

### P4 — Offline mode
- [ ] Encrypted drift replica; pull sync with revision cursor.
- [ ] Outbox + push sync, idempotency, conflict handling UI.
- [ ] Offline scan queue ("Menunggu dipindai" → "Siap diperiksa").
- [ ] Clear sync status indicators.

### P5 — Scan: KK
- [ ] OCR service: KK header + member table reconstruction.
- [ ] Mobile: multi-member review, family create/update with member matching.

### P6 — Finance (outline; to be specified in detail before starting)
- Entities: `dues_plans` (amount per household per period), `dues_charges` (per household_unit per month), `payments`, `events`, `donations`, `expenses`, `cash_book_entries`.
- Features: mark dues paid, arrears list, event donation tracking, cash book, monthly finance report (PDF/share).
- `treasurer` role becomes active.

### Later
- Paperwork: surat pengantar (domicile, KTP/KK application, SKCK, etc.) as PDF templates.
- iOS release.
- Official R2 template once provided.

---

## 13. Non-functional targets

| Metric | Target |
|---|---|
| API p95 latency (excluding scans/reports) | < 500 ms |
| OCR per document (2 vCPU) | ≤ 10 s |
| App cold start on low-end Android | < 3 s |
| APK size (per ABI) | < 30 MB |
| Full initial sync (300 residents) | < 5 s on 3G-class connection |
| Backup RPO | 24 h |

---

## 14. Open items

| # | Item | Owner | Status |
|---|---|---|---|
| 1 | Official monthly mutation report (R2) template from kelurahan/RW | Owner | Later |
| 2 | VPS RAM sizing with OCR container under load | Owner | Measure in P3 |
| 3 | Document scanner plugin selection (low-end Android performance) | Agent | Decide in P3 |
