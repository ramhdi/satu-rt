"""OCR endpoints.

PRIVACY: image bytes and extracted text must never be written to disk or logs.
Process in memory, return fields, forget everything.
"""

import time
from typing import Annotated, Literal

from fastapi import APIRouter, Depends, HTTPException, Request, status

from app.config import MAX_IMAGE_BYTES
from app.schemas import Field, OcrResult
from app.security import require_internal_token

router = APIRouter(prefix="/v1/ocr", dependencies=[Depends(require_internal_token)])

_JPEG = b"\xff\xd8\xff"
_PNG = b"\x89PNG\r\n\x1a\n"


async def read_image(request: Request) -> bytes:
    declared = request.headers.get("content-length")
    if declared and declared.isdigit() and int(declared) > MAX_IMAGE_BYTES:
        raise HTTPException(status.HTTP_413_CONTENT_TOO_LARGE, "image too large")
    data = await request.body()
    if len(data) > MAX_IMAGE_BYTES:
        raise HTTPException(status.HTTP_413_CONTENT_TOO_LARGE, "image too large")
    if not (data.startswith(_JPEG) or data.startswith(_PNG)):
        raise HTTPException(status.HTTP_415_UNSUPPORTED_MEDIA_TYPE, "expected JPEG or PNG")
    return data


def _stub_result(document_type: Literal["ktp", "kk"], started: float) -> OcrResult:
    # TODO(P3/P5): replace with the real PaddleOCR pipeline.
    return OcrResult(
        document_type=document_type,
        fields={
            "nik": Field(value="3171000101900001", confidence=0.0),
            "full_name": Field(value="CONTOH NAMA (STUB)", confidence=0.0),
        },
        members=[],
        warnings=["ocr_not_implemented"],
        processing_ms=int((time.perf_counter() - started) * 1000),
    )


@router.post("/ktp", response_model=OcrResult)
async def ocr_ktp(image: Annotated[bytes, Depends(read_image)]) -> OcrResult:
    started = time.perf_counter()
    del image  # real pipeline will consume this
    return _stub_result("ktp", started)


@router.post("/kk", response_model=OcrResult)
async def ocr_kk(image: Annotated[bytes, Depends(read_image)]) -> OcrResult:
    started = time.perf_counter()
    del image
    return _stub_result("kk", started)
