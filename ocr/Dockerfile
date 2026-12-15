FROM python:3.13-slim-bookworm

COPY --from=ghcr.io/astral-sh/uv:0.13.15 /uv /uvx /usr/local/bin/

# The venv lives outside /srv so the dev bind mount cannot hide it.
ENV PYTHONDONTWRITEBYTECODE=1 \
    PYTHONUNBUFFERED=1 \
    UV_PROJECT_ENVIRONMENT=/opt/venv \
    UV_PYTHON_DOWNLOADS=never \
    UV_COMPILE_BYTECODE=1 \
    UV_LINK_MODE=copy \
    UV_CACHE_DIR=/tmp/uv-cache \
    RUFF_CACHE_DIR=/tmp/ruff_cache \
    PYTEST_ADDOPTS="-p no:cacheprovider" \
    PATH=/opt/venv/bin:$PATH

WORKDIR /srv

# Dependencies first for layer caching. --locked fails the build if uv.lock is stale.
# Includes dev tools for now; the production image will use --no-dev.
COPY pyproject.toml uv.lock .python-version ./
RUN uv sync --locked && rm -rf /tmp/uv-cache

COPY . .

RUN useradd --no-create-home --uid 10001 ocr
USER ocr

EXPOSE 8001
CMD ["uvicorn", "app.main:app", "--host", "0.0.0.0", "--port", "8001"]
