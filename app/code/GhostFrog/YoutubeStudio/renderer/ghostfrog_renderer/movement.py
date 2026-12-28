"""Makes clips on this Mac: the picture each one starts from, with FLUX, then the clip itself, with LTX-2.5. Both are installed
beside the project in ghostfrog-animate."""
import json
import os
import subprocess
import tempfile
import time
from pathlib import Path

import cv2

HOME = Path(os.environ.get("GHOSTFROG_LTX", Path(__file__).resolve().parents[7] / "ghostfrog-animate"))
CLIP = Path(__file__).resolve().parents[1] / "ltx/clip.py"
FPS = 24                    # What the model was made for.
LONGEST = 121               # Frames, about 5 seconds. It falls apart when it has to do more.
SIZES = {"short": (704, 1280), "long": (1280, 704)}
STARTS, ROUGH, FULL = "starts", "rough", "full"
STAGES = (STARTS, ROUGH, FULL)
WHOLE = "whole"             # All of them for each clip, one after another.
USUAL = {STARTS: 215, ROUGH: 50, FULL: 92}  # Seconds, until this Mac has a pace of its own.
HELP = f"LTX and FLUX are not installed in {HOME}, so clips cannot be made."


def _python() -> Path:
    return HOME / "ltx-2-mlx/.venv/bin/python"


def _flux() -> Path:
    return HOME / ".venv/bin/mflux-generate-flux3-edit"


def ready() -> bool:
    return _python().exists() and _flux().is_file() and (HOME / "models/ltx-2.5-mlx-q8/transformer-distilled.safetensors").is_file()


def frames(seconds: float) -> int:
    """The model makes 8 frames at a time and one more."""
    return min(LONGEST, max(25, 8 * round((seconds * FPS - 1) / 8 + .49) + 1))


def work(stage: str, clips: list) -> float:
    """How much there is to do: pictures, or seconds of video."""
    return len(clips) if stage == STARTS else sum(frames(clip["seconds"]) for clip in clips) / FPS


def _paces(root: Path) -> dict:
    try:
        known = json.loads((root / "movement.json").read_text())
        return known if isinstance(known, dict) else {}
    except (OSError, ValueError):
        return {}


def pace(root: Path, stage: str) -> float | None:
    """How many seconds one picture, or one second of video, took lately, once there is anything to go by."""
    found = _paces(root).get(stage)
    return float(found) if isinstance(found, (int, float)) else None


def _took(root: Path, stage: str, each: float) -> None:
    before = pace(root, stage)
    (root / "movement.json").write_text(json.dumps({**_paces(root), stage: round(each if before is None else before * .6 + each * .4, 1)}))


def start(picture: Path, prompt: str, format_: str, seed: int, output: Path, root: Path, check=lambda: None) -> None:
    """Draws a picture again from another angle, with the same people, place and style. `check` raises to stop early."""
    if not ready():
        raise RuntimeError(HELP)
    (width, height), began = SIZES[format_], time.time()
    with tempfile.TemporaryDirectory() as folder:
        reference, words, made = Path(folder) / "reference.png", Path(folder) / "prompt.txt", Path(folder) / "made.png"
        image = _read(picture)
        # A bigger one than what comes out only makes it slower.
        scale = min(1.0, (width * height / (image.shape[0] * image.shape[1])) ** .5)
        cv2.imwrite(str(reference), cv2.resize(image, None, fx=scale, fy=scale, interpolation=cv2.INTER_AREA) if scale < 1 else image)
        words.write_text(prompt, encoding="utf-8")
        _run([str(_flux()), "--model", "flux3-image-klein", "--quantize", "bf16", "--image-paths", str(reference), "--prompt-file", str(words),
              "--width", str(width), "--height", str(height), "--seed", str(seed), "--output", str(made)],
             made, output, folder, check, "FLUX", extra={"MFLUX_CACHE_DIR": str(HOME / ".cache/mflux")})
    _took(root, STARTS, time.time() - began)


def animate(picture: Path, prompt: str, seconds: float, format_: str, seed: int, output: Path, root: Path, check=lambda: None,
            rough: bool = True, begun: Path | None = None) -> None:
    """Makes one clip that starts on the picture, rough or at full size. `begun` is the rough one to finish."""
    if not ready():
        raise RuntimeError(HELP)
    width, height = SIZES[format_]
    count, began = frames(seconds), time.time()
    with tempfile.TemporaryDirectory() as folder:
        first, made, stage = Path(folder) / "first.png", Path(folder) / "clip.mp4", Path(folder) / "stage.safetensors"
        image = _read(picture)
        scale = max(width / image.shape[1], height / image.shape[0])
        image = cv2.resize(image, None, fx=scale, fy=scale, interpolation=cv2.INTER_AREA if scale < 1 else cv2.INTER_CUBIC)
        top, left = (image.shape[0] - height) // 2, (image.shape[1] - width) // 2
        cv2.imwrite(str(first), image[top:top + height, left:left + width])
        kept = begun.with_suffix(".safetensors") if begun is not None else None
        ask = {"model": str(HOME / "models/ltx-2.5-mlx-q8"), "picture": str(first), "prompt": prompt, "width": width, "height": height,
               "frames": count, "rate": FPS, "seed": seed, "rough": rough, "output": str(made),
               "stage": str(stage) if rough else str(kept) if kept is not None and kept.is_file() else None}
        if rough:
            # First, so that a clip that is there can always be finished.
            keep = lambda: _keep(stage, output.with_suffix(".safetensors"))
        else:
            keep = lambda: None
        _run([str(_python()), str(CLIP)], made, output, folder, check, "LTX", ask=json.dumps(ask), before=keep)
    _took(root, ROUGH if rough else FULL, (time.time() - began) / (count / FPS))


def _read(picture: Path):
    image = cv2.imread(str(picture))
    if image is None:
        raise RuntimeError(f"The picture could not be read: {picture.name}")
    return image


def _keep(made: Path, output: Path) -> None:
    """Only a finished file takes the real name."""
    output.parent.mkdir(parents=True, exist_ok=True)
    unfinished = output.with_suffix(".part")
    unfinished.write_bytes(made.read_bytes())
    unfinished.replace(output)


def _run(command: list, made: Path, output: Path, folder: str, check, name: str, ask: str = "", extra: dict | None = None, before=lambda: None) -> None:
    with tempfile.TemporaryFile("w+") as said:
        worker = subprocess.Popen(command, stdin=subprocess.PIPE, stdout=said, stderr=subprocess.STDOUT, cwd=folder, text=True, env={
            **os.environ, "PYTHONPATH": "", "PYTHONDONTWRITEBYTECODE": "1", "HF_HOME": str(HOME / "models/hf"), "HF_HUB_OFFLINE": "1",
            "TRANSFORMERS_OFFLINE": "1", "HF_HUB_DISABLE_TELEMETRY": "1", **(extra or {})})
        try:
            try:
                worker.stdin.write(ask)
                worker.stdin.close()
            except BrokenPipeError:
                pass  # It has stopped already, and says why below.
            while worker.poll() is None:
                check()
                time.sleep(.2 if os.environ.get("PYTEST_CURRENT_TEST") else 1)
        finally:
            # Cancelled part way, or something else went wrong: it must not go on by itself.
            if worker.poll() is None:
                worker.terminate()
                worker.wait()
        if worker.returncode != 0 or not made.is_file() or not made.stat().st_size:
            said.seek(0)
            raise RuntimeError(f"{name} stopped: " + (said.read().strip()[-300:] or "no reason given"))
        before()
        _keep(made, output)
