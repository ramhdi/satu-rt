# M1 manual test run

How to exercise the M1 backend (API, admin panel, reports, fake data) by hand. The automated suite is `./dev check`; this list covers what it cannot: layout of the PDFs, the admin panel in a browser, and a feel for the API.

All commands run on the VPS in the repo root unless marked *(laptop)*. The host has no PHP/Composer/Flutter: everything goes through `./dev`.

## 0. Reach the VPS ports from your laptop

The stack binds to `127.0.0.1` on the VPS, so open an SSH tunnel *(laptop)*:

```bash
ssh -L 8080:127.0.0.1:8080 -L 8001:127.0.0.1:8001 <user>@<vps-host>
```

- The tunnel lives as long as the session. Stop it with `exit` / Ctrl-D (or Ctrl-C if started with `ssh -N …`).
- Keep local port 8080: the admin panel builds URLs from `APP_URL` (`http://localhost:8080`). Another local port may load the panel unstyled or redirect to 8080.
- Port 8001 (OCR `/docs`) is optional.
- Ports 80/443/4321 belong to another project on the VPS: never bind them.

## 1. Start, reset and stop

```bash
./dev ps                              # is the stack up?
./dev up                              # start db, app, worker, ocr; runs migrations
./dev artisan migrate:fresh --seed    # reset to ~300 fake residents (~30 s). WIPES dev data
./dev logs app                        # follow logs; Ctrl-C stops the view only
./dev down                            # stop containers; the database volume is kept
```

`./dev down -v` also deletes the database volume: use it only to start from nothing.
The seed is deterministic: every reset gives the same numbers (283 active residents, 352 mutations). `SEED_FAKE_DATA=false ./dev artisan migrate:fresh --seed` gives an empty RT with only the users.

## 2. Automated checks

Run **one at a time** (two Pest suites deadlock on the shared `satu_rt_test` database).

```bash
./dev check-backend   # ~2.5 min: Pint + Larastan level 8 + Pest (529 tests)
./dev check           # ~4 min: backend + OCR + mobile
```

Tests use `satu_rt_test`, never the dev data.

## 3. Admin panel *(laptop browser, through the tunnel)*

`http://localhost:8080/admin`: users `admin`, `ketua`, `sekretaris`, `bendahara`, all with `password` (local env only).

- [ ] Log in as `ketua`: the dashboard shows 8 tiles, 283 active residents.
- [ ] Log in as each of the four users: roles differ (e.g. `bendahara` cannot edit residents; matrix in spec §3).
- [ ] Resident list: filter by sex and status, search by name; open one and check its mutation history.
- [ ] Register a new resident. Registering a duplicate NIK gives a clear error that points to the existing record.
- [ ] Record a move-out for a resident, then void it: the status returns to active.
- [ ] Move a family to another house.
- [ ] Merge two duplicate persons. If the removed one was the card's head, the kept one becomes head.
- [ ] Audit log: every action above appears, and its properties hold no NIK, name or other personal values.

## 4. API (curl, on the VPS)

```bash
T=$(curl -s localhost:8080/api/v1/auth/login -H 'Content-Type: application/json' \
  -H Accept:application/json \
  -d '{"username":"ketua","password":"password","device_name":"manual"}' | jq -r .token)
H=(-H "Authorization: Bearer $T" -H Accept:application/json)
```

- [ ] `curl -s "${H[@]}" localhost:8080/api/v1/dashboard | jq .residents` returns the same numbers as the admin dashboard.
- [ ] `curl -s "${H[@]}" 'localhost:8080/api/v1/residents?sex=female&status=active' | jq '.data | length'` returns a count.
- [ ] Bad filters give 422, not 500: `…/residents?sex=banana`, `…/mutations?type=zzz`.
- [ ] No token gives 401: `curl -s -o /dev/null -w '%{http_code}\n' localhost:8080/api/v1/dashboard`.
- [ ] More than 5 wrong-password logins within a minute give 429.
- [ ] `http://localhost:8080/docs/api` (laptop) shows the OpenAPI docs.
- [ ] `localhost:8080/api/v1/health` reports the DB and OCR as OK.

## 5. Reports R1–R5

```bash
mkdir -p ~/m1-reports && cd ~/m1-reports
for r in r1 r2 r3 r4 r5; do
  for f in pdf xlsx; do
    curl -s "${H[@]}" -o "$r.$f" -w "$r.$f %{http_code}\n" "localhost:8080/api/v1/reports/$r?format=$f"
  done
done
curl -s "${H[@]}" -o r2-prev.pdf "localhost:8080/api/v1/reports/r2?format=pdf&month=2026-11"
curl -s "${H[@]}" -o r5-nik.pdf  "localhost:8080/api/v1/reports/r5?format=pdf&include_nik=1"
curl -s "${H[@]}" -o r5-elderly.pdf "localhost:8080/api/v1/reports/r5?format=pdf&list=elderly"
```

Parameters: `format` (required: `pdf` or `xlsx`); R2 `month` (`Y-m`, not in the future); R5 `list` (`voters`, `under_5`, `elderly`, `not_living_here`, `documents`, `custom`), `key` (for `documents`: `kk_missing`, `ktp_missing`, `kia_missing`, `turning_17`), `include_nik`, plus the resident filters.

- [ ] Every line prints 200.
- [ ] Copy the files to your laptop and open them: `scp -r <user>@<vps-host>:m1-reports ~/Downloads/` *(laptop)*. **Layout was never inspected visually**: check the tables are not cut off, the Indonesian headings read well, and the Excel files open.
- [ ] R2's ending population, R1's total and the dashboard's active count are the same number (283 on the seed data).
- [ ] R5 has no NIK column unless `include_nik=1`.
- [ ] A missing `format` gives 422.
- [ ] Each export appears in the audit log without names, numbers or search text.

## 6. When something fails

- A 500: read the last error through the Laravel Boost MCP (`last-error`, `read-log-entries`) or `./dev logs app`.
- Data checks: read-only SQL through the MCP (`database-query`) or `echo "select …" | ./dev psql` (`psql` reads stdin only).
- Start over: `./dev artisan migrate:fresh --seed`.

## Not testable yet

Scanning (OCR is a stub until M3), the mobile app screens (M2), the production compose with Caddy and backups, CI, the official R2 template, and Indonesian validation messages.
