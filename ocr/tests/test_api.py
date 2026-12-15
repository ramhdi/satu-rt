import os

import pytest
from fastapi.testclient import TestClient

os.environ["OCR_INTERNAL_TOKEN"] = "test-token"

from app.main import app  # noqa: E402

client = TestClient(app)
AUTH = {"X-Internal-Token": "test-token"}
JPEG = b"\xff\xd8\xff\xe0" + b"\x00" * 32


def test_health_is_public():
    r = client.get("/health")
    assert r.status_code == 200
    assert r.json()["status"] == "ok"


@pytest.mark.parametrize("path", ["/v1/ocr/ktp", "/v1/ocr/kk"])
def test_requires_token(path):
    assert client.post(path, content=JPEG).status_code == 401
    assert client.post(path, content=JPEG, headers={"X-Internal-Token": "nope"}).status_code == 401


@pytest.mark.parametrize("path,doc", [("/v1/ocr/ktp", "ktp"), ("/v1/ocr/kk", "kk")])
def test_stub_result_shape(path, doc):
    r = client.post(path, content=JPEG, headers=AUTH)
    assert r.status_code == 200
    body = r.json()
    assert body["document_type"] == doc
    assert "ocr_not_implemented" in body["warnings"]
    assert {"value", "confidence"} <= body["fields"]["nik"].keys()


def test_rejects_non_image():
    r = client.post("/v1/ocr/ktp", content=b"not an image", headers=AUTH)
    assert r.status_code == 415


def test_rejects_oversized():
    r = client.post("/v1/ocr/ktp", content=JPEG + b"\x00" * (10 * 1024 * 1024), headers=AUTH)
    assert r.status_code == 413
