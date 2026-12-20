"""Pictures from Z-Image-Turbo, a free model that runs on this Mac. See pictures/draw.py, which does the drawing."""
import json
import os
import subprocess
import tempfile
from pathlib import Path

HERE = Path(__file__).resolve().parents[1] / "pictures"
PYTHON = Path(os.environ.get("GHOSTFROG_PICTURES_ENV", Path.home() / ".cache/ghostfrog-renderer/pictures")) / "bin/python"
# Beside the Magento project and not in it, as DDEV would copy all 33 GB into the container.
MODEL = Path(os.environ.get("GHOSTFROG_PICTURE_MODEL", Path(__file__).resolve().parents[7] / "ghostfrog-models/Z-Image-Turbo"))
STEPS = 9  # What the model was made for.
HELP = "The picture model is not installed. Run renderer/run pictures once, or use your own pictures."


def ready() -> bool:
    """Whether the model is installed and all of it has arrived: its index files list the parts it needs."""
    if not PYTHON.is_file() or not (MODEL / "vae/diffusion_pytorch_model.safetensors").is_file():
        return False
    for index in ("transformer/diffusion_pytorch_model.safetensors.index.json", "text_encoder/model.safetensors.index.json"):
        try:
            parts = set(json.loads((MODEL / index).read_text())["weight_map"].values())
        except (OSError, ValueError, KeyError):
            return False
        if not all((MODEL / index).with_name(part).is_file() for part in parts):
            return False
    return True


def draw(wanted: list, width: int, height: int, steps: int = 0):
    """Draws (prompt, seed) pairs, all the same size. Gives back each picture as PNG bytes, in order, as it is ready."""
    if not wanted:
        return
    if not ready():
        raise RuntimeError(HELP)
    with tempfile.TemporaryDirectory() as folder, tempfile.TemporaryFile("w+") as errors:
        paths = [Path(folder) / f"{n}.png" for n in range(len(wanted))]
        request = {"model": str(MODEL), "width": width, "height": height, "steps": steps or STEPS, "pictures": [
            {"prompt": prompt, "seed": seed, "path": str(path)} for (prompt, seed), path in zip(wanted, paths)]}
        worker = subprocess.Popen([str(PYTHON), str(HERE / "draw.py")], stdin=subprocess.PIPE, stdout=subprocess.PIPE,
                                  stderr=errors, text=True, env={**os.environ, "PYTHONPATH": "", "PYTHONDONTWRITEBYTECODE": "1"})
        try:
            worker.stdin.write(json.dumps(request))
            worker.stdin.close()
            done = 0
            for line in worker.stdout:
                if line.startswith('{"drawn"'):
                    yield paths[done].read_bytes()
                    done += 1
            if worker.wait() != 0 or done < len(wanted):
                errors.seek(0)
                raise RuntimeError("The picture model stopped: " + (errors.read().strip()[-300:] or "no reason given"))
        finally:
            # Cancelled part way, or something else went wrong: it must not go on drawing by itself.
            if worker.poll() is None:
                worker.terminate()
                worker.wait()
