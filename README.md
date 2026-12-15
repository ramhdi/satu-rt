# Satu RT

Resident administration app for a single Indonesian RT: population data (houses, families, residents, moves in/out), reports, KTP/KK scan-to-form, and later dues/donations.

- **Spec:** [`docs/SPEC.md`](docs/SPEC.md)
- **Agent/dev guide:** [`AGENTS.md`](AGENTS.md)

## Quick start (needs only Docker)

```bash
./dev up        # starts db, app, worker, ocr and runs migrations
curl localhost:8080/api/v1/health
./dev check     # run all checks
```

| URL | |
|---|---|
| http://localhost:8080/api/v1/health | API health (DB + OCR) |
| http://localhost:8080/docs/api | OpenAPI docs |
| http://localhost:8080/admin | Web admin (dev: `admin@satu-rt.test` / `password`) |
| http://localhost:8001/docs | OCR service docs |

Mobile: see [`mobile/README.md`](mobile/README.md).
