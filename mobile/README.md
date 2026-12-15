# Satu RT — mobile (Flutter)

Primary client. Currently a hello-world screen that calls `GET /api/v1/health` and shows server/DB/OCR status.

No Flutter on the host; use the container wrapper from the repo root:

```bash
./dev mobile flutter pub get
./dev check-mobile                       # format + analyze + test
./dev mobile flutter build apk --debug   # heavy: needs ~2+ GB RAM and several GB of Android SDK downloads
```

The API base URL is set at build time:

```bash
flutter run --dart-define=API_BASE_URL=https://rt.example.com
```

Default is `http://10.0.2.2:8080` (Android emulator → host). Plain `http://` is allowed in **debug builds only**; release builds require HTTPS.
