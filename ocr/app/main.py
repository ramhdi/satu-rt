from fastapi import FastAPI

from app.routers import ocr

app = FastAPI(
    title="Satu RT OCR",
    version="0.1.0",
    description="Internal OCR service. Not exposed publicly; called only by the Laravel backend.",
)
app.include_router(ocr.router)


@app.get("/health", tags=["meta"])
def health() -> dict[str, str]:
    return {"status": "ok", "service": "satu-rt-ocr", "version": app.version}
