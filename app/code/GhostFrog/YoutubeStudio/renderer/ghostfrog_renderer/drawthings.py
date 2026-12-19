"""Pictures from the Draw Things app on this Mac, through its built-in API server."""
import base64
import json
import os
import urllib.error
import urllib.request

URL = os.environ.get("GHOSTFROG_DRAWTHINGS", "http://127.0.0.1:7860").rstrip("/")
HELP = ("Draw Things is not answering. Open it, choose a model, and in its settings switch on the API server "
        "(HTTP, port 7860). Then try again, or use your own pictures.")


def ready(timeout: float = 2.0) -> bool:
    try:
        with urllib.request.urlopen(URL + "/", timeout=timeout) as response:
            return response.status == 200
    except (OSError, ValueError):
        return False


def draw(prompt: str, negative: str, width: int, height: int, seed: int, steps: int = 0) -> bytes:
    """One picture as PNG bytes. Anything not sent, such as the model, is as set in the app."""
    body = {"prompt": prompt, "negative_prompt": negative, "width": width, "height": height, "seed": seed,
            "batch_count": 1}
    if steps:
        body["steps"] = steps
    request = urllib.request.Request(URL + "/sdapi/v1/txt2img", json.dumps(body).encode(),
                                     {"Content-Type": "application/json"})
    try:
        with urllib.request.urlopen(request, timeout=900) as response:
            images = json.load(response).get("images") or []
    except urllib.error.HTTPError as error:
        raise RuntimeError(f"Draw Things refused the picture ({error.code}): {error.read(300).decode(errors='replace')}")
    except OSError as error:
        raise RuntimeError(HELP) from error
    if not images:
        raise RuntimeError("Draw Things sent back no picture.")
    return base64.b64decode(images[0].split(",", 1)[-1])
