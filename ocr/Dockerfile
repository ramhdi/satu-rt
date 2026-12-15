FROM python:3.12-slim-bookworm

ENV PYTHONDONTWRITEBYTECODE=1 \
    PYTHONUNBUFFERED=1 \
    PIP_NO_CACHE_DIR=1 \
    RUFF_CACHE_DIR=/tmp/ruff_cache \
    PYTEST_ADDOPTS="-p no:cacheprovider"

WORKDIR /srv

# Dependencies first for layer caching. PaddleOCR/OpenCV are added in phase P3.
COPY pyproject.toml ./
RUN mkdir app && touch app/__init__.py \
    && pip install -e ".[dev]" \
    && rm -rf app

COPY . .

RUN useradd --no-create-home --uid 10001 ocr
USER ocr

EXPOSE 8001
CMD ["uvicorn", "app.main:app", "--host", "0.0.0.0", "--port", "8001"]
