from typing import Literal

from pydantic import BaseModel


class Field(BaseModel):
    value: str | None
    confidence: float


class OcrResult(BaseModel):
    document_type: Literal["ktp", "kk"]
    fields: dict[str, Field]
    members: list[dict[str, Field]]
    warnings: list[str]
    processing_ms: int
