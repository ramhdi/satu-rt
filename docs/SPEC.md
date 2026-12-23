# Satu RT — Product & Technical Specification

Status: **v1.3 (M0 scaffold done; data model and accounts specified, see §14 for what is proposed)** · Last updated: 2026-12-23

Satu RT is a resident administration app for a single Indonesian RT (Rukun Tetangga, ~300 residents). Its users are the RT administrators — primarily the Ketua RT — who are often older, non-technical people using low-to-mid-range Android phones.

This document is the single source of truth for building the system. It is written to be executed and maintained primarily by coding agents; keep it updated when decisions change.

---

## 1. Goals & non-goals

### Goals
1. **Population data management** (primary): houses, persons and their identity documents (KTP, KK, KIA), RT residents, and population events (births, deaths, moves).
   - **Legal residents** (KTP/KK address is in this RT) *and* **non-legal residents** (students, workers, relatives who live here in a kos, kontrakan or a relative's house, with a legal address elsewhere) are both tracked.
2. **Dashboard & reports** (primary): population summary, monthly mutation report, lists, document checklists, exportable as PDF/Excel.
3. **Document scan** (primary, mobile): photograph a KTP, KK or KIA; OCR pre-fills the form; conflicts with existing data are resolved by document issue date, always with human confirmation before saving.
4. **Offline-capable mobile app**: browse data and enter drafts/scans without connectivity; sync later.
5. **Finance** (later milestone): monthly dues, event donations, cash book.

### Non-goals (for now)
- Multi-tenancy (multiple RTs/RWs). The system serves exactly one RT.
- Resident-facing access. Only RT administrators use the system.
- Integration with government systems (Dukcapil/SIAK). No API access exists.
- Storing scanned document images (see §7).
- **Guests/visitors (short stays) are not tracked.** Only people who live in the RT (legal or not) are registered.
- Paperwork / surat pengantar generation (later feature, §12).
- Social programs / assistance tracking: not designed yet (§12 Later). The core data model is layered so such tables can be added without touching document data (§6).

---

## 2. Glossary

Code, database tables/columns, and enum values are in **English**. The UI is **Bahasa Indonesia only**. This glossary maps the two.

| Code (English)          | Indonesian (UI)          | Meaning |
|-------------------------|--------------------------|---------|
| `person`                | Data penduduk            | A human as described by KTP/KK/KIA (document facts). Exists independently of this RT. |
| `resident`              | Warga                    | A person's relationship with *this* RT: status, dwelling, how they live here. |
| `family_card`           | Kartu Keluarga (KK)      | The household document: who lives together and their roles |
| `family_card_member`    | Anggota KK               | A person's membership of a KK, with role and dates |
| `person_document`       | Dokumen diterima         | Record that a KTP/KK/KIA was received and applied, with its issue date (no image) |
| `nik`                   | NIK                      | 16-digit national ID number |
| `family_card_number`    | Nomor KK                 | 16-digit KK number |
| `ktp` / `kia`           | KTP / KIA                | Adult ID card / child ID card (under 17, unmarried) |
| `household_unit`        | Rumah / Unit hunian      | A physical dwelling in the RT (a house, a kontrakan door, a kos room) |
| `legal_address`         | Alamat resmi             | `in_rt` = "Warga tetap" (KTP/KK address in this RT); `elsewhere` = "Pendatang" |
| `living_arrangement`    | Tinggal sebagai          | own home / rented house (kontrak) / boarding (kos) / with relatives (numpang) / other |
| `lives_here`            | Tinggal di sini          | Yes/no: whether a resident with a legal address here currently lives in the RT |
| `mutation`              | Mutasi                   | A population event (initial entry, birth, death, move in/out/within) |
| `head` (role)           | Ketua RT                 | RT head |
| `secretary` (role)      | Sekretaris               | |
| `treasurer` (role)      | Bendahara                | |
| `dues`                  | Iuran                    | Recurring household fee (milestone 6) |
| `donation`              | Sumbangan / Donasi       | Event-based contribution (milestone 6) |
| `cash_book`             | Buku kas                 | Ledger of income/expenses (milestone 6) |

---

## 3. Users, roles & UX principles

### Roles
| Role | UI name | Purpose |
|---|---|---|
| `superuser` | Admin Sistem | The "IT person": first account, sets up everything (RT identity, users, devices), maintains the system |
| `head` | Ketua RT | Runs the RT: full population data, voids and merges, manages secretary/treasurer accounts |
| `secretary` | Sekretaris | Routine data entry and reports |
| `treasurer` | Bendahara | Read-only on population data; finance in M6 |

Permissions *(proposed matrix; finance rows apply from M6)*:

| Action | superuser | head | secretary | treasurer |
|---|:-:|:-:|:-:|:-:|
| View persons, residents, houses, reports | ✓ | ✓ | ✓ | ✓ |
| Create/edit persons, family cards, residents, units, mutations; apply scanned documents | ✓ | ✓ | ✓ | – |
| Void a mutation; merge persons | ✓ | ✓ | – | – |
| Delete (tombstone) a record; mutations and documents are append-only and never deleted | ✓ | ✓ | – | – |
| Edit `settings` (RT identity, go-live date) | ✓ | ✓ | – | – |
| Export reports (always logged) | ✓ | ✓ | ✓ | ✓ |
| View the audit log | ✓ | ✓ | – | – |
| Create/deactivate secretary and treasurer accounts, reset their passwords, revoke their devices | ✓ | ✓ | – | – |
| Create/deactivate `head` or `superuser` accounts, reset their passwords | ✓ | – | – | – |
| Transfer the head role | ✓ | ✓ | – | – |
| Finance (M6) | read/write | read/write | read | read/write |

- Expected 3–5 accounts total.
- Nobody manages their own account through account management (they cannot deactivate or reset themselves): own password changes use *change password*, own devices can be revoked by anyone with an administrative role (lost phone).
- Account rules are implemented in `App\Actions\Users` (create, update, deactivate, reactivate, reset and change password, transfer head); policies and gates in `App\Policies` and `AppServiceProvider` encode the matrix above, and `PermissionMatrixTest` mirrors it row by row.
- At least one active `superuser` must always exist; the last one cannot be deactivated or demoted. Only a superuser can create or remove another superuser.
- Users are **deactivated, never deleted** (audit trail integrity). Usernames stay reserved.
- Deactivating a user **revokes all their device tokens, web sessions and remember token immediately**; their phones are wiped on next contact. A password reset does the same.
- **Handover**: when a new Ketua RT is elected, the superuser (or the outgoing head) transfers the head role to another active user. The outgoing head becomes `secretary` by default, or is deactivated. Command: `php artisan satu-rt:transfer-head {username} [--deactivate-old]`.
- **Bootstrap** (server operator, once): `php artisan satu-rt:create-superuser {username}` creates the first account. The superuser then creates the head account and fills in `settings`. The dev seeder creates a local-only superuser.
- **Forgotten passwords** (no email reset exists): a user with the right to manage the account sets a temporary password; the account then has `must_change_password` and the user is forced to choose a new one at next login. If every privileged user is locked out, the server operator runs `php artisan satu-rt:reset-password {username}`.
- The superuser account is for setup and maintenance; day-to-day entry should use the head/secretary accounts. Its actions are audited like any other.

### UX principles (mobile is primary)
- Designed for older, non-technical users on low-end Android phones.
- Large base font (≥16sp body, scalable with system font size), tap targets ≥48dp, high contrast.
- Bottom navigation with **at most 4 items**: `Beranda` (dashboard), `Warga` (residents/search), `Pindai` (scan), `Lainnya` (more: houses, family cards, reports, settings).
- Search-first: a prominent search bar (name, NIK, KK number, house label or address).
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
| OCR engine | PaddleOCR 3.x (CPU), `paddlepaddle==3.2.2` pinned (added in M3, see §7) |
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

### 6.1 Layers and conventions

| Layer | Tables | Changes when… |
|---|---|---|
| **Document facts** (mirror the official KTP/KK/KIA forms) | `persons`, `family_cards`, `family_card_members`, `person_documents` | the government changes its forms (rare; the forms were last amended in 2026) |
| **RT facts** | `household_units`, `residents`, `mutations`, `settings`, `users` | RT practice changes |
| **Programs** (later, §12) | e.g. `programs`, `program_enrollments` | new program = new rows, never new columns on the layers above |

- **One source of truth per fact.** KTP, KK and KIA are generated by the civil registry from the same database, so they describe the same person. The app keeps one `persons` row per human, not one copy per document; documents *update* it (§6.4).
- All tables have `created_at`, `updated_at` (`timestamptz`). **Syncable** tables additionally have `version` (int, optimistic locking), `sync_revision` (bigint, assigned by a Postgres trigger from one global sequence on insert/update/soft-delete, so bulk writes are covered), and `deleted_at` (tombstone). Syncable: `household_units`, `persons`, `family_cards`, `family_card_members`, `residents`, `mutations`, `person_documents`. `settings` is a read-only singleton on devices.
- Primary keys are **UUIDv7** (client-generated offline), except `users` (bigint).
- **Enums are text columns validated by PHP backed enums.** Values that mirror government code tables (religion, marital status, education, family role, …) have **no database CHECK** so a government change never needs a migration; RT-internal enums (status, mutation type, role) do have CHECK constraints.
- **Unique indexes are partial** (`WHERE deleted_at IS NULL`).
- **Timezone: WIB (UTC+7, `Asia/Jakarta`).** Timestamps are stored as `timestamptz`; `date` columns are local calendar dates; month boundaries (R2, "this month") and ages are computed in `Asia/Jakarta`.
- Addresses are **plain strings exactly as printed**; they are never parsed (irregular numbering is normal, many houses have no number).
- **Database constraints beyond the above** (migrations, tested in `SchemaConstraintsTest`): `nik` and `family_card_number` must be exactly 16 digits (`char(16)` would silently pad); one open membership per person; `leave_reason` only with `left_on`, and `left_on >= joined_on`; a `kk` document requires a family card; a card has one open head; a resident whose `legal_address` is `elsewhere` must have `lives_here`; `voided_at` and `voided_by` are set together; `household_units` latitude and longitude are both set or both null; `settings` holds only row `id = 1`. CHECK value lists are frozen in the migration; changing one needs a new migration.
- Legend: items marked *(proposed)* were recommended but not yet explicitly confirmed; see §14.

### 6.2 Document facts

#### `persons` — syncable
One row per human. Contains only facts printed on KTP/KK/KIA. Must exist without a KTP (children appear first on the KK) and without a NIK (newborns).

| Column | Type | Notes |
|---|---|---|
| id | uuid PK | |
| nik | char(16) nullable | unique among non-deleted rows when set; foreigners (WNA) and newborns may have none |
| full_name | string | as printed (capitals, degrees kept) |
| birth_place | string nullable | |
| birth_date | date nullable | placeholder dates are common for older people |
| sex | `male\|female` | |
| religion | `islam\|protestant\|catholic\|hindu\|buddhist\|confucian\|other` nullable | `other` = Kepercayaan/Lainnya |
| belief_organization | string nullable | organisation name when `religion = other` |
| blood_type | `a\|b\|ab\|o\|unknown` nullable | Rh factor not stored *(proposed)* |
| marital_status | `single\|married_registered\|married_unregistered\|divorced_registered\|divorced_unregistered\|widowed` nullable | the 6 official values; legacy plain "KAWIN"/"CERAI HIDUP" map to the `*_registered` value and are flagged for review *(proposed)* |
| marital_status_date | date nullable | the KK prints one "marriage/divorce date" column |
| education | `none\|early_childhood\|primary_incomplete\|primary\|junior_high\|senior_high\|diploma_1_2\|diploma_3\|diploma_4_bachelor\|master\|doctorate\|other` nullable | `primary_incomplete` = legacy "belum tamat SD"; D4 and S1 merged because old KKs print them together *(proposed)* |
| occupation | string nullable | free text as printed (official list has 100+ jobs) *(proposed)* |
| nationality | `wni\|wna` | default `wni` |
| passport_number | string nullable | KK "Dokumen Imigrasi" (foreigners) |
| kitap_number | string nullable | KK "Dokumen Imigrasi" (foreigners) |
| birth_certificate_number | string nullable | printed on the KIA (and on the biodata form) |
| father_name / mother_name | string nullable | as printed on the KK; not links to other persons |
| id_card_address | string nullable | the KTP address as one plain string |
| field_sources | jsonb | per field: `{ "occupation": {"doc": "ktp", "issued_on": "2025-03-01"}, … }`, drives §6.4 |

#### `family_cards` — syncable
The household document header.

| Column | Type | Notes |
|---|---|---|
| id | uuid PK | |
| family_card_number | char(16) nullable | unique among non-deleted rows when set |
| head_name | string | head of family **as printed**; the head may not be in our database |
| head_person_id | uuid FK → persons nullable | set when the head is a tracked person |
| address | string | plain, as printed |
| rt / rw | string nullable | |
| village / district / city / province | string nullable | Desa-Kelurahan / Kecamatan / Kabupaten-Kota / Provinsi |
| postal_code | string nullable | |
| issued_on | date nullable | "Dikeluarkan tanggal" |
| is_partial | bool | `true` when only some members are tracked (e.g. the KK of a non-legal resident whose relatives live elsewhere) |

A KK keeps its number while the family stays in the same city; a new family (marriage, split) or a move to another city gets a new number *(to be confirmed from experience)*.

#### `family_card_members` — syncable
A person's membership of a KK. The **role belongs here**, not on the person: the same person is `child` on one KK and `head` on a later one.

| Column | Type | Notes |
|---|---|---|
| id | uuid PK | |
| family_card_id | uuid FK | |
| person_id | uuid FK | |
| relationship | `head\|husband\|wife\|child\|child_in_law\|grandchild\|parent\|parent_in_law\|relative\|other\|domestic_worker` nullable | official SHDK values; `domestic_worker` is legacy (removed from new KKs, still printed on old ones); null until a KK is scanned (a KIA gives the card number but not the role) |
| sequence | smallint nullable | order as printed on the KK |
| joined_on / left_on | date nullable | `left_on` null = current member |
| leave_reason | `death\|marriage\|divorce\|moved\|split\|correction\|other` nullable | |

Constraints: a person has at most one open membership (`left_on IS NULL`) and a card has at most one open `head` membership (both enforced by partial unique indexes and by the Actions, with messages naming the other card or the current head). `family_cards.head_person_id` follows the current head member and becomes null when the head's membership ends; `head_name` stays as printed. Ending a membership (`EndFamilyCardMembership`) does **not** record the matching population mutation (a death, a move-out); that is a separate, deliberate entry, which the KK scan flow prompts for. `MoveMemberToCard` ends one membership and starts another on a new card on the same date (marriage, split). Life events that change a KK (birth joins; death, marriage, divorce, moving leave) are recorded here; a marriage typically ends one membership and starts another on a new card, in the same RT or elsewhere.

#### `person_documents` — syncable, append-only
One row each time a KTP, KK or KIA is received and applied. **No image and no copy of the data**.

| Column | Type | Notes |
|---|---|---|
| id | uuid PK | |
| person_id | uuid FK | |
| document_type | `ktp\|kk\|kia` | |
| family_card_id | uuid FK nullable | for `kk` |
| issued_on | date nullable | printed issue date (KTP: city/date of issue; KK: "Dikeluarkan tanggal"; KIA: *to be confirmed*) |
| received_on | date | when the RT received it |
| recorded_by | FK → users | |

Used for the **document checklist** (derived, not stored; `App\Support\Documents\DocumentChecklist`), over **active** residents only:
- `kk_missing`: legal resident (`legal_address = in_rt`) with no `kk` recorded. Non-legal residents are not required to have one.
- `ktp_missing`: aged 17 or over, WNI, no `ktp` recorded. A person turns 17 on their 17th birthday.
- `kia_missing`: under 17, no `kia` recorded.
- `turning_17`: under 17 and turning 17 within the next 90 days.
People without a `birth_date` cannot be classified by age and are left out of the KTP/KIA lists. Soft-deleted document records do not count.

### 6.3 RT facts

#### `household_units` — syncable
A physical dwelling (a house, one door of a kontrakan, a kos room). Numbering is irregular; many have no number.

| Column | Type | Notes |
|---|---|---|
| id | uuid PK | |
| address | string | plain text as it would appear on a KTP/KK |
| label | string nullable | short human name to tell units apart, e.g. "Rumah Pak Budi", "Gg. Mawar, cat hijau depan warung" |
| owner_name / owner_phone | string nullable | owner may live elsewhere; text, not a link |
| latitude / longitude | numeric nullable | optional, from the phone's GPS at the house *(proposed, undecided)* |
| notes | text nullable | |

No uniqueness constraint; the save Action warns about a duplicate address + label. Display name = label, else address. Vacancy is derived (no active residents), not stored.

#### `residents` — syncable
A person's relationship with this RT. One row per person (a returning person reuses theirs).

| Column | Type | Notes |
|---|---|---|
| id | uuid PK | |
| person_id | uuid FK → persons | unique among non-deleted rows |
| legal_address | `in_rt\|elsewhere` | whether the KTP/KK address is in this RT |
| living_arrangement | `own_home\|rented_house\|boarding\|with_relatives\|other` | how they live here |
| stay_reason | `study\|work\|family\|other` nullable | for `legal_address = elsewhere` *(proposed)* |
| expected_until | date nullable | optional, for temporary stays *(proposed)* |
| household_unit_id | uuid FK nullable | current dwelling; **the one source of truth for where someone lives** |
| lives_here | bool | default `true`. `false` = legal address here but currently living elsewhere (students, workers). A plain yes/no, edited directly (audited); always `true` when `legal_address = elsewhere` |
| status | `active\|moved_out\|deceased` | **derived from mutations**, never edited directly |
| phone | string nullable | RT contact number |
| notes | text nullable | |

#### `mutations` — syncable, append-only
| Column | Type | Notes |
|---|---|---|
| id | uuid PK | |
| type | `initial\|birth\|death\|move_in\|move_out\|move_within` | |
| resident_id | uuid FK | |
| occurred_on | date | |
| from_household_unit_id / to_household_unit_id | uuid nullable | |
| external_address | string nullable | origin (move_in) or destination (move_out) outside the RT |
| notes | text nullable | |
| recorded_by | FK → users | |
| voided_at / voided_by / void_reason | nullable | mutations are never edited or deleted; mistakes are voided |

Rules (enforced in Actions):

| Type | Effect |
|---|---|
| `initial` | status `active`, sets unit. **Opening population**, not an arrival: allowed only with `occurred_on ≤ settings.go_live_date`, and not counted as "moved in" in R2 |
| `birth` | new person+resident, `active` |
| `move_in` | arrival (or return after `moved_out`), `active`, sets unit |
| `move_within` | updates unit |
| `move_out` | `active` → `moved_out`, clears unit |
| `death` | `deceased` |

- **The ledger is the source of truth.** `status` and `household_unit_id` are a projection of the resident's non-voided mutations, replayed in order (date, then arrival at the server). Allowed transitions: nothing → `initial`/`birth`/`move_in` → active; active → `move_within` (stays active, new unit) / `move_out` (→ moved out) / `death` (→ deceased); moved out → `move_in`; deceased → nothing. Moving out or dying clears the unit.
- Every new mutation, including a **backdated** one, and every void is validated by replaying the whole history: anything that would make a later mutation impossible is refused with a message (`App\Support\Ledger\MutationLedger`). `from_household_unit_id` is derived (the unit just before the event), not sent by clients. It is **recorded when the mutation is saved and never rewritten**: a later void or backdated entry can leave it showing the unit as it was understood at the time. Nothing computes from it (the projection uses `to_household_unit_id` only), and rewriting it would bump `sync_revision`, which the replay uses to order same-day mutations (found in M1S9 review: a rewrite broke the random-history invariant tests).
- **Go-live rule**: `settings.go_live_date` must be set. Events up to go-live are the opening population (`initial`, dated ≤ go-live); every other type must be dated after it. No future dates.
- A house is required for `initial`/`birth`/`move_in`/`move_within` unless the resident has `lives_here = false`.
- Voiding needs a reason, is refused when later mutations depend on the voided one, and is refused for a resident's only mutation (delete the resident instead).
- Creating a resident always creates its first mutation (`initial` / `birth` / `move_in`) in one transaction (`RegisterResident`); a resident who returns gets a `move_in` on the existing row.
- Moving a whole family = one mutation per member who is a resident, created together, all or nothing (`MoveFamily`): `move_within`, `move_out`, or `move_in` for returners; members who are not residents or not in the right state are skipped and reported; a subset can be named.
- KK changes are **not** mutations; they are `family_card_members` history (6.2).

#### `settings` — singleton
RT identity for report headers and legal-address matching: `rt_number`, `rw_number`, `village`, `district`, `city`, `province`, `postal_code`, `rt_head_name`, `rw_head_name`, `go_live_date`, `timezone` (default `Asia/Jakarta`). Edited by `head` online; included in sync pull.

#### `users`
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| name | string | |
| username | string | login identifier; lowercase, letters/digits/`.`/`_`; unique case-insensitively (unique index on `lower(username)`) |
| email | string nullable | not used for login or password reset |
| phone | string nullable | |
| password | string | hashed, minimum 8 characters |
| must_change_password | bool | set after an admin-assigned temporary password |
| role | `superuser\|head\|secretary\|treasurer` | |
| is_active | bool | |
| last_login_at | timestamptz nullable | |

- Only one active `head` at a time (Action + partial unique index); at least one active `superuser` (Action). The username cannot be changed after creation. An account created by someone else has `must_change_password = true` by default.
- Not linked to `persons`: an account must not depend on resident data, even though the RT head is usually also a resident.
- The default Laravel tables change accordingly: `users.email` becomes nullable (unique when set) and the email password-reset table is dropped, `sessions` stays (web panel).
- Devices are Sanctum `personal_access_tokens` (name = device name). Expiry is **sliding** (90 days of inactivity): middleware extends `expires_at` on use.
- Devices receive a minimal read-only directory (`id`, `name`) in sync pull so offline screens can show "recorded by"; never passwords, roles or usernames.

#### `activity_log`
Provided by `spatie/laravel-activitylog` (v5), `subject_id` is a string because subjects mix UUIDs and bigint user ids. Model changes are logged automatically (`LogsChanges` trait on every synced model and on `User`): create / update / delete / restore, with before and after values of the attributes that really changed; `version`, `sync_revision`, `updated_at`, passwords and tokens are never logged. Explicit events (`App\Support\Audit`): `login`, `logout`, `password_changed`, `password_reset`, `device_revoked`, `head_transferred`; document applications and report exports are added with their features. Every row carries `via` (`device`, `web` or `console`) and, for device requests, `device_token_id` and `device_name`. Never put secrets, scan images or OCR text in properties. Retained indefinitely.

### 6.4 Applying a document (conflict rule)

A scan (or manual entry) of document *D* (`type`, `issued_on`) for a matched person *P*:

1. Only fields present on *D* are considered; fields *D* does not carry are untouched.
2. For each field whose value differs from *P*'s current value, compare `D.issued_on` with `P.field_sources[field].issued_on`:
   - *D* newer (or no previous source) → default **take new**;
   - *D* older → default **keep current**;
   - either date missing or equal → **no default**, the user must choose.
3. **The user always sees "Data lama → Data baru" with OCR confidence beside each differing field and confirms before anything is saved.** A newer print date does not guarantee newer data (reprints), and a difference may just be an OCR misread.
4. On save: update the chosen fields, update `field_sources`, insert a `person_documents` row.
5. **Matching** a scan to an existing person: by NIK; if none, by name + birth date (+ mother's name). Persons without NIK (newborns) get their NIK filled in by the first document that carries it.

KK scan, additionally (applies to a full KK; for a partial KK only the person living here is imported):
- Matches the card by number; creates it if new.
- Compares the scanned member list with current open memberships of that card. **Anyone missing from a newer KK triggers a prompt**: "Pak Andi no longer appears on this KK. Died / married / divorced / moved?". The answer closes the membership (`left_on`, `leave_reason`) and, if applicable, records the matching mutation (`death`, `move_out`).
- New members are added; their persons are matched or created.

If the KTP/KK RT/RW and village equal `settings`, the review form pre-selects `legal_address = in_rt` (the user can override). Leading zeros and letter case do not matter; a KTP, which has no separate RT/RW fields in our columns, sends an `address` hint (`rt`, `rw`, `village`) that is used only for this suggestion and never stored.

#### Implementation (`App\Actions\Documents`, M1S7)
Two Actions share one planner (`PlanDocument`): **`ReviewDocument`** (`POST /documents/review`) writes nothing and returns the plan; **`ApplyDocument`** (`POST /documents/apply`) recomputes the plan inside a transaction, with the matched rows locked, and executes it through the normal Actions. Input: `document_type`, `issued_on`, `received_on` (default today), then `person` (KTP, KIA) or `members[]` (KK) as *subjects*, `card` (KK, KIA) and `departures[]` (KK). A subject is `fields{}` (names as the person columns, blanks ignored), `person_id` (explicit match) or `create_new`, `choices{field: new|keep}`, optional `resident{…, mutation{}}`, `relationship`, `sequence`, `joined_on`, `leave_previous{reason, left_on}`.
- **Matching**: explicit `person_id` > NIK > name + birth date, narrowed by the mother's name. A name match is automatic only when it is a single person and the two NIKs cannot contradict (a missing NIK on either side is fine); otherwise the status is `ambiguous` and the user picks a person or `create_new`. Two rows on one KK with the same person or NIK are refused.
- **Differences** (`FieldDiff`, pure): only fields on the document; equal apart from case and spacing is no difference; an empty stored field is filled without a decision; defaults as in rule 2. An equal value on a *later* print moves its source date forward (a value typed by hand becomes document-backed).
- **Nothing is saved until decided**: a difference without default needs a `choices` entry; an `ambiguous` person needs picking; a KK member who is on another card needs `leave_previous` (reason and date, then `MoveMemberToCard`); every member the KK no longer lists needs a `departures` entry, either `leave` (reason, date, optional `mutation`, recorded through `RecordMutation`) or `keep` (the scan missed them). A `leave` for a resident who is still active and left for death or moving, without a mutation, saves with the warning `departure_without_mutation`. Errors are keyed by position (`members.2.choices.occupation`).
- **Header of an existing card** follows the same rule with the card's `issued_on` as the one date for all its fields (a header created from a KIA has no date and takes the KK). The card's `issued_on` moves to the new print unless the user kept an older value; a partial card scanned as a full KK becomes full. A KIA never edits an existing header.
- **Older KK** than the stored card: persons are still matched and updated by the rule above, but memberships are not touched, nobody is "missing" and the warning `older_kk` is returned. A **partial KK** (`card.is_partial`) imports only the listed people and never asks about missing members.
- **KIA**: creates a partial card (number, head name, address; no `issued_on`) when unknown and links the child with a null relationship; if the child is already on another card it only warns (`card_differs`). A KIA without a card number applies the person alone.
- `person_documents`: one row per person on the document, with `family_card_id` for a KK only.
- Audit: one `document_applied` event (type, date, counts, never names, numbers, images or OCR text).

### 6.5 NIK validation (shared rule)
NIK = 16 digits: `PPKKCC DDMMYY SSSS`
- `PP` province, `KK` city/regency, `CC` district (Kemendagri codes).
- `DD` birth day; **+40 for females**. `MM` month, `YY` year.
- `SSSS` serial (non-zero).

Validation produces **warnings, not hard errors** (real-world data has inconsistencies): mismatch with `birth_date`, mismatch with `sex`, invalid date. Implemented once in the backend (`App\Support\Nik`) and mirrored in Dart for offline/scan forms; both share a test-vector fixture file (`/docs/fixtures/nik_vectors.json`).

A **duplicate NIK or KK number blocks the save** and shows the existing record so the user can correct or merge *(proposed)*; the API answers 422 and names the existing record (`DuplicateRecordException`). A malformed NIK / KK number (not exactly 16 digits) also blocks. Inconsistencies (birth date or sex vs NIK, `0000` serial, impossible date) and **possible duplicates** (same name and birth date, when one of the two lacks a NIK) are warnings returned with the saved record. A house with the same address and label only warns too.

**Manual edits and `field_sources`**: a hand-entered or hand-corrected field is recorded as `{doc: "manual", issued_on: null}`, so the next scan that disagrees makes the user choose (§6.4, a missing date gives no default).

**Merge two persons** (`MergePersons`, head and superuser): the kept person's values win, gaps are filled from the duplicate, and named fields (a corrected NIK, say) are taken from the duplicate with their `field_sources`. Residents, memberships, documents and card heads move to the kept person; the duplicate is tombstoned (which frees its NIK). Refused with a message when both are residents (delete the wrong resident first) or both are current members of different cards (end one membership first). An audit event `persons_merged` lists what moved.

**Deleting by mistake**: persons (not while resident, on a card or documented), family cards (with their memberships, not once a KK document refers to them), houses (not while occupied), and residents (`DeleteResident`, with a reason; their mutations are tombstoned and stop counting in reports) are tombstoned, never purged.

---

## 7. Document scan (KTP, KK, KIA)

### Principles
- **Images are never stored** on the server: processed in memory, never written to disk by our code, never logged. OCR text is never logged either.
- On device, the photo lives in app-private storage **only until** the resulting form is saved or discarded, then is deleted.
- **A human always reviews** OCR output before anything is saved. No auto-save.
- **Data minimisation:** for a non-legal resident, only the person who lives here (and the KK header) is imported from a KK, never the relatives elsewhere.

### Flow
1. User taps `Pindai` → chooses `KTP`, `KK` or `KIA`. A non-legal resident often arrives with a KTP only; the KK can be scanned later (it appears on the document checklist).
2. Document scanner plugin captures with edge detection & auto-crop; app downscales to max ~2000px long edge, JPEG quality ~85.
3. **Online**: upload immediately. **Offline**: queue the photo locally (see §8); the user sees it under "Menunggu dipindai". When online, it uploads automatically and becomes "Siap diperiksa" (ready to review).
4. `POST /api/v1/scans` (multipart: `image`, `document_type=ktp|kk|kia`). Laravel forwards the bytes to the OCR service synchronously (timeout 60s) and returns structured fields. No queue — queuing would require persisting the image.
5. App shows a **review form**:
   - Fields pre-filled; low-confidence fields highlighted; NIK validation warnings shown.
   - The printed **issue date** is extracted and shown (editable): it drives conflict defaults (§6.4).
   - **Matching** (§6.4). If a match exists, a side-by-side "Data lama → Data baru" per differing field; otherwise a new person.
   - Resident data (legal address, living arrangement, house, stay reason) is asked in the same form for new residents; the house is picked from a searchable list or created, because addresses cannot be matched automatically.
   - KK: the member list with matched/new/missing members as in §6.4.
6. **Commit**: `POST /api/v1/documents/apply` runs one transaction through the normal Actions (person, family card, memberships, resident, mutation, `person_documents`). Local photo is deleted.

### OCR service API (internal)
- `POST /v1/ocr/ktp`, `/v1/ocr/kk`, `/v1/ocr/kia`, body: image bytes; header `X-Internal-Token` (shared secret).
- Response:
```json
{
  "document_type": "ktp",
  "issued_on": {"value": "2024-02-01", "confidence": 0.9},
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
- Field names match the person/family-card columns (§6.2). Enum values are normalised by the OCR service (e.g. "LAKI-LAKI" → `male`, "KAWIN TERCATAT" → `married_registered`).

### Printed fields (source: official forms F-1.08/F-1.09 in Permendagri 109/2019 as amended by 6/2026)
- **KK header:** KK number, head of family name, address, RT/RW, postal code, village, district, city, province, issue date.
- **KK members, table 1:** name, NIK, sex, birth place, birth date, religion, education, occupation, blood type.
- **KK members, table 2:** marital status, marriage/divorce date, family relationship, nationality, passport no., KITAP no., father name, mother name. Up to 10 rows per page; larger families continue on a second page.
- **KTP** *(from general knowledge; verify against a real card)*: province, city, NIK, name, birth place/date, sex, blood type, address, RT/RW, village, district, religion, marital status, occupation, nationality, validity, place/date of issue. **The issue date is at the bottom right, above the holder's signature** (confirmed by the owner). It does not print the KK number, education or parents.
- **KIA** *(source: Disdukcapil Rembang; the owner says the issue date is also bottom right above the signature, to be re-checked on a real KIA)*: name, birth place/date, sex, **KK number**, **head of family's name**, birth certificate number, religion, nationality, address, validity (until age 17). No marital status, occupation or chip. Two variants: under 5 without photo, 5–17 with photo; pink, red or blue background by birth year. Two sides: a cover with the national map and a data side (province/city header, photo, signature); only the data side is scanned. Because it prints the KK number and head's name, scanning a KIA whose KK has not been scanned creates a **partial** `family_cards` header (number, head name, address) and links the child with a null role.

### Implementation approach
- Pipeline: decode → orientation/deskew → PaddleOCR text detection + recognition → **rule-based field extraction** using label anchors (e.g. "NIK", "Nama", "Tempat/Tgl Lahir") and regexes → normalisation → confidence aggregation.
- KK requires table/row reconstruction from text box coordinates (group by y, assign columns by x relative to header labels).
- **Order**: KTP first (fixed layout), then KK (harder), then KIA once its fields are confirmed.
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
- Encrypted SQLite (drift + SQLCipher) containing every syncable table (§6.1), `settings`, the minimal user directory (id, name), and the dashboard snapshot. Voided mutations are kept (flagged).
- ~300 residents → full dataset is small; the app keeps a **full replica**.

### Pull (server → device)
- Every syncable row has `sync_revision` — a value from a single global Postgres sequence, assigned by a trigger on every insert/update/soft-delete.
- `GET /api/v1/sync/pull?since={revision}` → all rows (all syncable entities) with `sync_revision > since`, including tombstones, plus the new cursor. Paginated.
- Triggered on app open, on connectivity regained, after any push, and by pull-to-refresh.

### Push (device → server): outbox
- Every local write while offline (and online, for uniformity) goes into an **outbox** of operations:
```json
{
  "op_id": "uuidv7",
  "group_id": "uuidv7",
  "entity": "resident",
  "action": "create|update",
  "id": "uuidv7",
  "base_version": 3,
  "payload": { "...changed fields..." }
}
```
- **`group_id`**: registering one resident creates several rows (person, resident, first mutation, membership, document record). Ops sharing a `group_id` are applied **all-or-nothing** in one transaction, in order, so a failure never leaves an orphan person.
- `POST /api/v1/sync/push` with ordered ops. Server processes each op (or group) in its own transaction through the normal Actions and returns a per-op result:
  - `applied` (new version),
  - `conflict` (server copy included) — when `base_version` ≠ current version,
  - `rejected` (validation errors, including a duplicate NIK / KK number).
- **Idempotent** on `op_id` (server stores processed op ids for 30 days).
- Mutations and document records are create-only (and void), so they never conflict.
- **Conflict UI**: the app lists conflicts under "Perlu diperiksa" and shows "Data Anda" vs "Data di server" per field; the user chooses, producing a new op with the current version. Document-vs-document conflicts (§6.4) are resolved at scan time, before an op is created.

### Offline write scope (v1)
| Entity / action | Offline |
|---|---|
| Persons, residents: create, update | ✅ |
| Family cards, memberships: create, update | ✅ |
| Mutations, document records: create | ✅ |
| Scan: capture & queue | ✅ (OCR runs when online) |
| Household units: create/update | online only (v1) |
| Void mutation, merge persons, settings, user/device management, reports | online only |

All other screens remain readable offline from the local replica.

---

## 9. Dashboard & reports

### Dashboard (`Beranda`)
- Tiles: registered residents (`active`), of which living here / not living here (`lives_here`), family cards, occupied/vacant household units.
- Breakdown by sex, age group, religion, `legal_address` (Warga tetap / Pendatang), `living_arrangement`.
- This month's mutations (births, deaths, in, out).
- Documents to chase: KK missing, KTP missing (17+), KIA missing (under 17), turning 17 soon.
- Sync status / pending items.
- Offline: computed locally from the replica; label "Data per {last sync time}".

### Age groups
- Summary: `0–4` (balita), `5–14`, `15–64`, `65+`; plus `17+` voter eligibility (or married).
- Detailed: 5-year bands up to `75+`.

### Reports
| ID | Report | Content |
|---|---|---|
| R1 | Rekap penduduk | Totals by sex × age band, religion, marital status, education, legal address, living arrangement |
| R2 | Laporan mutasi bulanan | For a month: opening population (including `initial` entries), births, deaths, moved in, moved out (by sex), ending population. Invariant: start + births + in − deaths − out = end. Counts `active` residents; `lives_here` does not change totals; legal and non-legal residents are reported in separate columns. Layout pending the official template. Data: `App\Support\Reports\PopulationMovement` (computed from the ledger; `initial` entries are counted in the opening line, never as movements). |
| R3 | Daftar KK | Each family card with its current members and roles |
| R4 | Daftar warga per rumah | Each household unit (label/address) with occupants |
| R5 | Filtered lists | Voters (17+ or married), under-5, elderly (60+), not living here, documents to chase, and arbitrary filters from the resident list |

- Formats: **PDF** (A4, printable, with RT header from `settings` and signature block) and **Excel**.
- Generated **server-side**: `GET /api/v1/reports/{id}?format=pdf|xlsx&...params` → file. Mobile downloads and opens the **share sheet** (e.g. WhatsApp). Report generation requires online.
- Exports are recorded in the activity log.
- The official kelurahan/RW template for R2 is **TBD** (owner will provide); build R2 so the layout is isolated in one Blade view for easy adjustment.

#### Implementation (M1S9)
- Code: `App\Support\Reports`. `ReportCatalog::build($id, $params)` returns a `ReportData` (tables of plain rows) made by one builder per report (`Builders/`); `ReportRenderer` turns it into a PDF (dompdf, built-in Helvetica so a file stays a few KB) or an `.xlsx` (OpenSpout, one sheet per table). One data structure feeds both formats, so they cannot disagree. Layouts: `resources/views/reports/` (`generic` for R1/R3/R4/R5; **`r2-mutations` is the only file to change when the official R2 template arrives**).
- Everything counts **active** residents only, through `Population`, which the dashboard (`Dashboard`) and R1 share, and `PopulationMovement` for R2/dashboard "this month". The invariants are tested: R1 total = dashboard active = R2 ending population. A family card counts as "in the RT" while it has a current member who is an active resident (`FamilyCard::inRt()`; used by the dashboard and R3).
- Ages are completed years on the report date. People without a birth date are counted in an "unknown" row, never dropped. Voters = 17 or older, or married (registered or not).
- R2 parameter `month=YYYY-MM` (default: this month; the future is refused). R5 parameters: `list` = `voters | under_5 | elderly | not_living_here | documents | custom` (`documents` also needs `key` = a checklist key), the resident-list filters (`ResidentFilter`, shared with `GET /residents`), and `include_nik=1`. **R5 leaves the NIK out unless asked**: these files get forwarded in chat apps.
- Every successful export writes a `report_exported` audit event with the report id, format, row count and the parameters, **without** the free-text `search` filter, names or numbers. A failed request logs nothing.

#### Fake data (development only)
`FakeDataSeeder` (run by `db:seed` locally; `SEED_FAKE_DATA=false` skips it): 80 houses, ~310 people (~283 active) in ~115 family cards, go-live three years ago, with births, deaths, arrivals, whole families leaving, moves between houses, boarders with partial KKs and a legal address elsewhere, residents living elsewhere, children without KTP/KIA and teenagers turning 17 soon. It writes through the normal Actions, so the ledger rules hold (tested). NIKs use province code 99; names come from a seeded faker, so every run produces the same data.

---

## 10. API outline (`/api/v1`)

All endpoints except `ping`, `health` and login require a Sanctum bearer token of an **active** user. JSON, snake_case. Full contract = generated OpenAPI (`/docs/api.json`).

Errors: validation = Laravel's standard `{message, errors}` (422). Other failures carry a stable machine `code`: `unauthenticated` (401: missing, revoked or expired token, or deactivated user; **the app wipes the device on this**), `forbidden` (403), `password_change_required` (403: temporary password still in force; only `/auth/me`, `/auth/change-password` and `/auth/logout` work), `too_many_requests` (429, with `Retry-After`), `duplicate_record` (422, a NIK / KK number that belongs to another record: the body adds `existing: {type, id}`; see §6.5). A save that succeeds returns `{data, warnings: [{code, message, context}]}`. Messages are Bahasa Indonesia; field-rule messages from Laravel are still English until validation messages are localised (M2).

```
POST   /auth/login                  username, password, device_name → token, user
POST   /auth/logout                 revoke current device token
GET    /auth/me
POST   /auth/change-password        current_password, password; this device stays logged in, the others are revoked
GET    /devices                     (head, superuser) device tokens of the accounts the caller manages; ?user_id=
DELETE /devices/{id}                (head, superuser) revoke; the device gets 401 and wipes itself
GET    /user-directory              every role: [{id, name}] of all users incl. inactive (also in sync pull)

GET    /users  POST /users  PATCH /users/{id}           (head: secretary/treasurer only; superuser: all) ?role=&is_active=&search=
POST   /users/{id}/deactivate  /reactivate               deactivation logs the user out everywhere
POST   /users/{id}/reset-password                        returns a temporary password once; forces change at next login
POST   /users/{id}/transfer-head                         (head, superuser) deactivate_old=true optional
GET    /settings    PATCH /settings                      (PATCH: head)

GET    /household-units  POST  GET/{id}  PATCH/{id}  DELETE/{id}   ?search=&vacant=1 (DELETE: tombstone a mistake; refused while occupied)
GET    /persons          POST  GET/{id}  PATCH/{id}  DELETE/{id}   ?search=&nik= (DELETE: refused while resident, on a KK or documented)
POST   /persons/{id}/merge                               (head) duplicate_id, take[]: merge a duplicate into this person
GET    /family-cards     POST  GET/{id}  PATCH/{id}  DELETE/{id}   ?number=&search=
GET    /family-cards/{id}/members   POST (add a member)    ?history=1
PATCH  /family-card-members/{id}                         relationship, sequence, joined_on
POST   /family-card-members/{id}/end                     left_on, leave_reason (does not record a mutation)
POST   /family-card-members/{id}/move                    family_card_id, date, reason: end here, start on another card
GET    /residents        POST  GET/{id}  PATCH/{id}  DELETE/{id}   ?search=&status=&legal_address=&living_arrangement=&lives_here=&household_unit_id=&age_min=&age_max=
                         POST body: person_id, resident{}, mutation{} (first event); DELETE body: reason
GET    /mutations        POST  GET/{id}                    ?resident_id=&type=&from=&to=&voided=1
POST   /mutations/{id}/void                              (head) reason
POST   /family-cards/{id}/move                          move a whole family (one mutation per member); resident_ids[] optional

GET    /document-checklist          counts per key; ?key=kk_missing|ktp_missing|kia_missing|turning_17 lists the residents

GET    /sync/pull?since=
POST   /sync/push

POST   /scans                       multipart image + document_type → OCR result (not persisted)
POST   /documents/review            what applying would do: matches, differences with defaults, missing members; writes nothing
POST   /documents/apply             commit a reviewed scan or manual entry in one transaction (§6.4)

GET    /dashboard
GET    /reports/{r1..r5}?format=pdf|xlsx&...      R2: month=YYYY-MM · R5: list=voters|under_5|elderly|not_living_here|documents|custom, key, include_nik, resident filters (§9)
```

NIK and KK number are search filters (`?nik=`, `?number=`), never part of a resource path, so they stay out of URLs and logs.

---

## 11. Security & privacy

KTP/KK/KIA data is personal data under **UU PDP (UU No. 27/2022)**.

- HTTPS only (Caddy). HSTS.
- Login rate limiting: 5 attempts per minute per username+IP (the lockout is the rest of that minute) and 40 per hour per IP. Behind a reverse proxy the client address comes from `X-Forwarded-For`, so the production compose must set `TRUSTED_PROXIES` (comma-separated addresses/CIDRs, or `*`) for the app container; otherwise every client shares the proxy's address and one script locking out the hourly cap locks out all users. Unset in development (no proxy). Login failures are identical for unknown, deactivated and wrong-password cases, with equalised timing.
- Passwords hashed (Laravel default). Minimum 8 characters.
- Device-scoped tokens, revocable; sliding expiry after 90 days of inactivity. Deactivating a user revokes all their tokens.
- No email-based password reset; resets are done by an authorised user or the server operator (§3). Two-factor login is **not** in v1; revisit before production.
- Local mobile DB encrypted (SQLCipher); key in Android Keystore via secure storage.
- No scan images persisted server-side; no images/OCR text in logs.
- OCR service and database are not publicly reachable.
- No resident data sent to third-party services (no cloud OCR/LLM, no third-party analytics). Crash reporting, if added, must strip PII.
- **Backups**: nightly `pg_dump`, encrypted (e.g. `age`), pushed offsite (e.g. rclone); retain 30 daily + 12 monthly. Documented and tested **restore procedure** in `/deploy/README.md`.
- **Data minimisation:** for non-legal residents only the person living here and the KK header are stored (`family_cards.is_partial`); relatives elsewhere on the same KK are not imported.
- Activity log retained indefinitely (small data volume). Retention of moved-out/deceased records: kept for now, to be revisited under UU PDP (§14).

---

## 12. Milestones & task breakdown

### M0 — Foundations
- [x] Monorepo scaffold, `AGENTS.md` (+ `CLAUDE.md` pointer), `.editorconfig`, `.gitignore`, `./dev` wrapper.
- [x] Laravel app with Boost, Pest, Larastan, Pint, `composer check`; Sanctum, Filament panel (`/admin`), Scramble (`/docs/api`); hello-world `/api/v1/ping` and `/api/v1/health`.
- [x] Flutter app scaffold (Riverpod + Dio) with a status screen calling `/api/v1/health`; `./dev check-mobile`. (Debug APK build not yet verified on this VPS — RAM-limited.)
- [x] FastAPI scaffold with ruff, pytest, token-protected stub `/v1/ocr/ktp|kk`; `./dev check-ocr`.
- [x] `deploy/compose.yaml` running db, app, worker, ocr locally; `.env.example` (secrets generated by `./dev`).
- [ ] Production compose (Caddy, backups, no bind mounts, prod Dockerfile for backend; set `TRUSTED_PROXIES` for the app, §11).
- [ ] CI (if/when a git remote exists): run all three `check` commands.

### M1 — Backend core + web panel
Suggested order, executed as stages M1S1…M1S9 (milestone 1, stage n): (1) schema, enums, models, NIK validator → (2) Actions and the document/mutation rules with tests → (3) users, roles, login → (4) REST API → (5) Filament → (6) reports and dashboard → (7) seeders. Each step ends with a passing `./dev check`.
- [x] Migrations & models for §6 (stages M1S1–M1S2: enums, sequence + `sync_row_stamp` trigger, `SyncSchema`/`PgSchema` helpers, `Syncable` trait, all §6.2/§6.3 tables except `users`, partial unique indexes, CHECK constraints, models, relations, factories, constraint tests). The `users` migration is M1S3.
- [x] Mutation rules (M1S5): ledger state machine, `RegisterResident`, `RecordMutation`, `VoidMutation`, `MoveFamily`, status/unit projection, go-live rule.
- [x] Records Actions (M1S6): units, persons (duplicate blocking, NIK warnings, manual sources), family cards, memberships (one open per person, one head per card, end, move to another card), resident updates, deletes, merge persons.
- [x] **`ApplyDocument` / `ReviewDocument` Actions** (§6.4, M1S7): per-field source dates, default choice, KK member diff and missing-member prompts, `person_documents`. The HTTP endpoints come in M1S8.
- [x] Document checklist queries (KK/KTP/KIA missing, turning 17) (M1S6).
- [x] NIK validator + shared test vectors (`App\Support\Nik`, `docs/fixtures/nik_vectors.json`; the Dart mirror comes in M2/M3).
- [x] Users migration (username, role incl. `superuser`, `must_change_password`; email optional; drop email reset table), policies from the §3 matrix, account Actions (M1S3).
- [x] API auth (M1S4): login by username (rate limited, same answer for every failure), device tokens with sliding 90-day expiry, logout, me, change password, forced-change enforcement, device list/revoke, user directory, user management endpoints, stable error `code`s.
- [x] Commands: `satu-rt:create-superuser`, `satu-rt:transfer-head`, `satu-rt:reset-password`. Dev seeder creates one local-only account per role (`admin`, `ketua`, `sekretaris`, `bendahara`, password `password`); the superuser still has the email `admin@satu-rt.test`, but both the panel and the API sign in by username (`admin`).
- [x] Activity logging (M1S5): automatic model audit, explicit account events, device stamping.
- [x] REST API (§10, M1S8) with Scramble OpenAPI at `/docs/api.json` (local only unless the `viewApiDocs` gate allows). Dashboard and report endpoints are M1S9, scans M3, sync M4.
- [x] Filament panel (M1S8): username login, forced password change, resources for houses, persons (with merge), family cards (members manager), residents (register, record mutation, delete), mutations (void), users, audit log, RT settings, overview widget. Every write goes through the Actions; domain errors show as notifications. The overview widget uses the shared dashboard service (M1S9).
- [x] Dashboard service and endpoint, reports R1–R5 as PDF + Excel with audited exports (M1S9; see §9 "Implementation"). R2's layout awaits the official template.
- [x] Seeders with realistic **fake** data (§9 "Fake data"; M1S9).
- [x] Fresh-clone test (M1S9): a clone of the committed branch, with its own compose project name and ports, came up with a plain `./dev up` (generated `deploy/.env`, images built, migrations, fake data), served the API, the five reports as PDF/Excel, the panel login and the OCR health check, and passed `./dev check` (525 backend tests, OCR, mobile) in 4 min 12 s.

### M2 — Mobile app (online)
- [ ] Generated Dart client from OpenAPI; regeneration script.
- [ ] Login, PIN setup, fingerprint unlock, device revocation handling.
- [ ] Navigation shell (4 tabs), accessibility-first theme.
- [ ] Residents: search, list, detail, create/edit; mutations (move in/out/within, birth, death); "tinggal di sini" yes/no switch.
- [ ] Family cards & household units screens; document checklist.
- [ ] Dashboard; reports download + share.

### M3 — Scan: KTP
- [ ] OCR service: KTP pipeline (including issue date) + normalisation + tests with synthetic fixtures.
- [ ] `/scans` endpoint (in-memory proxy, size limits, timeout) and `/documents/apply`.
- [ ] Mobile: capture, review form, NIK warnings, match and "old → new" conflict screen.
- [ ] Measure RAM/latency on the VPS; adjust.

### M4 — Offline mode
- [ ] Encrypted drift replica; pull sync with revision cursor.
- [ ] Outbox + push sync, `group_id` all-or-nothing groups, idempotency, conflict handling UI.
- [ ] Offline scan queue ("Menunggu dipindai" → "Siap diperiksa").
- [ ] Clear sync status indicators.

### M5 — Scan: KK and KIA
- [ ] OCR service: KK header + member table reconstruction (multi-page); KIA once its fields are confirmed.
- [ ] Mobile: multi-member review, missing-member prompts, partial KK for non-legal residents.

### M6 — Finance (outline; to be specified in detail before starting)
- Entities: `dues_plans` (amount per household per period), `dues_charges` (per household_unit per month), `payments`, `events`, `donations`, `expenses`, `cash_book_entries`.
- Features: mark dues paid, arrears list, event donation tracking, cash book, monthly finance report (PDF/share).
- `treasurer` role becomes active.

### Later
- Social programs / assistance: `programs` and `program_enrollments`, each enrollment pointing at exactly one of a person, a family card or a household unit, with program-specific details in JSONB. Eligibility is computed when queried, never stored. Needs its own permissions and audit trail (sensitive data).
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

### Waiting on the owner or external input
| # | Item | Owner | Status |
|---|---|---|---|
| 1 | Official monthly mutation report (R2) template from kelurahan/RW | Owner | Later |
| 2 | VPS RAM sizing with OCR container under load | Owner | Measure in M3 |
| 3 | Document scanner plugin selection (low-end Android performance) | Agent | Decide in M3 |
| 4 | Re-check the issue-date position on a real **KIA** (KTP position confirmed by the owner; KIA fields in §7) | Owner | Before M5 |
| 5 | Verify the **KTP-el** printed fields against a real card (listed from general knowledge) | Owner | Before M3 |
| 7 | `settings.go_live_date` and RT identity values | Owner | Before M1 seeders |

### Decided in conversation
- Layered model: document facts (`persons`, `family_cards`, `family_card_members`, `person_documents`) separate from RT facts (`residents`, `household_units`, `mutations`); programs later.
- Newer official document wins by default, always with a conflict screen (§6.4).
- Legal and non-legal residents tracked; `legal_address` + `living_arrangement` replace `residency_type`; partial KK for non-legal residents; document checklist; KK changes prompt the matching event.
- Addresses are plain strings; houses may have no number (`address` + optional `label`).
- Guests/visitors are out of scope.
- Legal residents who live elsewhere for now are a simple `lives_here` yes/no column, with no event history and no `away` status.
- Timezone is WIB (UTC+7, `Asia/Jakarta`).
- Accounts: roles `superuser` (first account, sets everything up), `head`, `secretary`, `treasurer`; username login; password reset by an authorised user or the server operator; sliding 90-day device tokens; minimal user directory synced to devices; users not linked to persons; two-factor login not in v1 (§3, §6.3, §11).

### Proposed defaults, not yet explicitly confirmed (marked *(proposed)* in §6)
- Unit = one dwelling a household lives in (each kontrakan door or kos room is a unit); dues in M6 are per unit.
- `latitude`/`longitude` on household units.
- Marital status: the 6 official values; education: merged D4/S1 and legacy `primary_incomplete`; blood type without Rh; occupation as free text.
- Family relationship mirrors the official 10 values plus legacy `domestic_worker`.
- `stay_reason` and `expected_until` for non-legal residents.
- Foreign residents supported via passport/KITAP fields.
- Disability is not tracked (not printed on KK/KTP).
- Occupation: Permendagri 6/2026 requires the official 108-job classification. Stored as printed for now; a mapping to the official list can be added for reports.
- Duplicate NIK / KK number blocks the save; a merge Action resolves duplicates.
- Retention: records of moved-out and deceased people and the audit log are kept indefinitely; revisit under UU PDP before M6.
