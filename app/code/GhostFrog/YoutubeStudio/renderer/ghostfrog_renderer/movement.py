"""Turns a still picture into a moving shot with LTX-2.5, which is installed beside the project in ghostfrog-animate."""
import json
import os
import subprocess
import tempfile
import time
from pathlib import Path

import cv2

HOME = Path(os.environ.get("GHOSTFROG_LTX", Path(__file__).resolve().parents[7] / "ghostfrog-animate"))
FPS = 24                    # What the model was made for.
LONGEST = 121               # Frames, about 5 seconds. A longer shot plays a little slower, then holds.
SIZES = {"short": (704, 1280), "long": (1280, 704)}
HELP = f"LTX is not installed in {HOME}, so pictures cannot be made to move."


def ready() -> bool:
    return (HOME / "ltx-2-mlx/.venv/bin/ltx-2-mlx").is_file() and (HOME / "models/ltx-2.5-mlx-q8/transformer-distilled.safetensors").is_file()


def frames(seconds: float) -> int:
    """The model makes 8 frames at a time and one more."""
    return min(LONGEST, max(25, 8 * round((seconds * FPS - 1) / 8 + .49) + 1))


def pace(root: Path) -> float | None:
    """How many seconds of work one second of video took lately, once there is anything to go by."""
    try:
        return float(json.loads((root / "movement.json").read_text())["pace"])
    except (OSError, ValueError, KeyError):
        return None


def animate(picture: Path, prompt: str, seconds: float, format_: str, seed: int, output: Path, root: Path, check=lambda: None) -> None:
    """Makes one clip that starts on the picture. `check` raises to stop early."""
    if not ready():
        raise RuntimeError(HELP)
    width, height = SIZES[format_]
    count, started = frames(seconds), time.time()
    with tempfile.TemporaryDirectory() as folder, tempfile.TemporaryFile("w+") as said:
        first, made = Path(folder) / "first.png", Path(folder) / "clip.mp4"
        image = cv2.imread(str(picture))
        if image is None:
            raise RuntimeError(f"The picture could not be read: {picture.name}")
        scale = max(width / image.shape[1], height / image.shape[0])
        image = cv2.resize(image, None, fx=scale, fy=scale, interpolation=cv2.INTER_AREA if scale < 1 else cv2.INTER_CUBIC)
        top, left = (image.shape[0] - height) // 2, (image.shape[1] - width) // 2
        cv2.imwrite(str(first), image[top:top + height, left:left + width])
        worker = subprocess.Popen(
            [str(HOME / "ltx-2-mlx/.venv/bin/ltx-2-mlx"), "generate", "--distilled", "--model", str(HOME / "models/ltx-2.5-mlx-q8"),
             "--image", str(first), "0", "1.0", "--prompt", prompt, "-W", str(width), "-H", str(height), "-f", str(count),
             "--frame-rate", str(FPS), "--seed", str(seed), "--no-audio", "-o", str(made)],
            stdout=said, stderr=subprocess.STDOUT, cwd=folder, env={**os.environ, "PYTHONPATH": "", "HF_HOME": str(HOME / "models/hf"),
                                                                    "HF_HUB_OFFLINE": "1", "TRANSFORMERS_OFFLINE": "1"})
        try:
            while worker.poll() is None:
                check()
                time.sleep(1)
        finally:
            # Cancelled part way, or something else went wrong: it must not go on by itself.
            if worker.poll() is None:
                worker.terminate()
                worker.wait()
        if worker.returncode != 0 or not made.is_file() or not made.stat().st_size:
            said.seek(0)
            raise RuntimeError("LTX stopped: " + (said.read().strip()[-300:] or "no reason given"))
        output.parent.mkdir(parents=True, exist_ok=True)
        unfinished = output.with_suffix(".part")
        unfinished.write_bytes(made.read_bytes())
        unfinished.replace(output)
    took, before = (time.time() - started) / (count / FPS), pace(root)
    (root / "movement.json").write_text(json.dumps({"pace": round(took if before is None else before * .6 + took * .4, 1)}))
