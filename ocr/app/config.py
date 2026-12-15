import os
from dataclasses import dataclass

MAX_IMAGE_BYTES = 10 * 1024 * 1024  # 10 MiB; the mobile app downsizes before upload.


@dataclass(frozen=True)
class Settings:
    internal_token: str

    @classmethod
    def from_env(cls) -> "Settings":
        return cls(internal_token=os.environ.get("OCR_INTERNAL_TOKEN", ""))


def get_settings() -> Settings:
    return Settings.from_env()
