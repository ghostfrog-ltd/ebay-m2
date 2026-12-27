"""Somebody's lines in another voice, recorded in seconds while you wait, to hear in the video before it is made again."""
import json
import re
import time
from functools import lru_cache
from pathlib import Path

import numpy as np

from . import mixer, voice
from .files import write

FORGET = 600  # Seconds after which nobody is waiting for it any more.


@lru_cache(maxsize=1)
def _narrator(speed: float):
    # Kept, as getting it ready takes longer than the lines do.
    return voice.narrator("bm_george", speed)


def answer(root: Path, log=print) -> bool:
    """Records what was asked for last. Returns whether there was anything."""
    waiting = sorted((root / "asks").glob("*.json"), key=lambda path: path.stat().st_mtime, reverse=True)
    for path in waiting:
        try:
            old = time.time() - path.stat().st_mtime > FORGET
            ask = json.loads(path.read_text(encoding="utf-8"))
        except (FileNotFoundError, ValueError):
            path.unlink(missing_ok=True)
            continue
        if old or not re.fullmatch(r"episodes/\d+", ask.get("folder", "")) or not re.fullmatch(r"[0-9a-f]{12}", ask.get("name", "")):
            path.unlink(missing_ok=True)
            continue
        folder = root / ask["folder"] / "render/said"
        folder.mkdir(parents=True, exist_ok=True)
        log(f"Recording {len(ask['lines'])} lines in another voice")
        try:
            write(folder / f"{ask['name']}.json", {"lines": _record(ask, folder / f"{ask['name']}.flac")})
        except Exception as error:
            write(folder / f"{ask['name']}.json", {"error": str(error) or type(error).__name__})
            log(f"That failed: {error}")
        # Only now, or the page would ask for it again meanwhile. Something else may have been asked for since.
        try:
            if json.loads(path.read_text(encoding="utf-8")).get("name") == ask["name"]:
                path.unlink()
        except (FileNotFoundError, ValueError):
            pass
        return True
    return False


def _record(ask: dict, path: Path) -> dict:
    """All of it on one recording. Returns where each line is, in seconds."""
    parts, lines, at = [], [], 0.0
    gap = np.zeros(voice.RATE // 5, np.float32)
    for line in ask["lines"]:
        sound, _ = voice.say(_narrator(float(ask.get("pace") or 1)), line["text"], ask["voice"], float(ask["speed"]), float(ask["depth"]))
        lines.append({"id": line["id"], "who": "", "start": at, "end": at + len(sound) / voice.RATE})
        parts += [sound, gap]
        at += (len(sound) + len(gap)) / voice.RATE
    recording = np.concatenate(parts)
    mixer.even(recording, lines)
    mixer.save_sound(path, recording)
    return {line["id"]: [line["start"], line["end"]] for line in lines}
