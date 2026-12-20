"""Files that Magento reads while we write."""
import json
from pathlib import Path


def write(path: Path, data: dict) -> None:
    """Whole or not at all, as Magento may read it at any moment."""
    part = path.with_name(path.name + ".part")
    part.write_text(json.dumps(data, ensure_ascii=False), encoding="utf-8")
    part.replace(path)
