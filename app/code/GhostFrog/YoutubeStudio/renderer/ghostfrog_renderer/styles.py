"""The drawing styles to choose from, and a short clip of the same scene in each, for the Styles page."""
import hashlib
import json
import subprocess
import tempfile
import time
from pathlib import Path

from . import drawthings, voice
from .files import write
from .render import render
from .style import LOOKS

STYLES = json.loads(Path(__file__).with_name("styles.json").read_text(encoding="utf-8"))
# Change this when the clips should all be made again.
VERSION = 1
SCENE = ("Two friends at the foot of a green hill with an old stone castle on top, one of them points up at the castle and "
         "the other looks surprised, late afternoon sun, wide view")
NEVER = "text, letters, watermark, logo, signature, blurry, extra limbs"
WIDTH, HEIGHT = 1344, 768


def made(root: Path, key: str) -> dict:
    """What the clip there now was made from. Empty when there is none."""
    folder = root / "styles"
    try:
        return json.loads((folder / f"{key}.json").read_text()) if (folder / f"{key}.mp4").is_file() else {}
    except (OSError, ValueError):
        return {}


def recipe(key: str) -> str:
    """Changes when the style does, so an old clip can be told from a current one."""
    return hashlib.sha1(repr((VERSION, SCENE, STYLES[key]["prompt"], STYLES[key]["avoid"], LOOKS[key])).encode()).hexdigest()[:12]


def waiting(root: Path, can_draw: bool) -> list:
    """Styles whose clip is missing or old, or has no drawing in it yet although one can be made now."""
    result = []
    for key, style in STYLES.items():
        now = made(root, key)
        if now.get("recipe") != recipe(key) or (style["pictures"] and not now.get("drawn") and can_draw):
            result.append(key)
    return result


def make(root: Path, key: str, can_draw: bool) -> bool:
    """Makes one clip. Without Draw Things it shows the style's words and diagrams only. Returns whether it has the scene."""
    style, folder = STYLES[key], root / "styles"
    folder.mkdir(parents=True, exist_ok=True)
    drawn = not style["pictures"]
    with tempfile.TemporaryDirectory() as place:
        work = Path(place)
        if style["pictures"] and can_draw:
            (work / "scene.png").write_bytes(drawthings.draw(f"{SCENE}. {style['prompt']}", f"{NEVER}, {style['avoid']}",
                                                             WIDTH, HEIGHT, 20261220))
            drawn = True
        result = render(clip(key, drawn), work, narrator=voice.Silent())
        small = work / "small.mp4"
        # The page shows nine at once, without sound.
        subprocess.run(["ffmpeg", "-y", "-v", "error", "-i", str(work / result["video"]), "-an", "-vf", "scale=960:540",
                        "-c:v", "libx264", "-preset", "slow", "-crf", "25", "-pix_fmt", "yuv420p", "-movflags", "+faststart",
                        str(small)], check=True, capture_output=True)
        part = folder / f"{key}.part"
        part.write_bytes(small.read_bytes())
        part.replace(folder / f"{key}.mp4")
    write(folder / f"{key}.json", {"recipe": recipe(key), "drawn": drawn, "made_at": int(time.time())})
    return drawn


def clip(key: str, drawn: bool) -> dict:
    """The same few seconds for every style: the scene, big words and a small diagram."""
    blank = {"narration": "", "screen_text": "", "motion": "in", "focus": [.5, .5], "items": [], "unit": "", "layout": "row",
             "links": [], "image": None, "source": None, "character": False}
    scene = {"type": "image", "image": "scene.png", "seconds": 3.6} if STYLES[key]["pictures"] else {
        "type": "people", "setting": "castle", "seconds": 4.2, "people": [
            {"action": "point", "mood": "happy", "holds": "nothing", "says": "Look at that!"},
            {"action": "cheer", "mood": "surprised", "holds": "nothing", "says": ""}]}
    walk = [] if STYLES[key]["pictures"] else [{"type": "people", "setting": "hills", "seconds": 2.6, "people": [
        {"action": "walk", "mood": "happy", "holds": "balloon", "says": ""}]}]
    shots = [*walk, *([scene] if drawn else []),
             {"type": "title", "screen_text": "Why build on a hill?", "seconds": 2.4},
             {"type": "diagram", "screen_text": "Harder to attack", "seconds": 3.6,
              "items": [{"label": label, "value": 0} for label in ("High up", "See further", "Safer")]}]
    return {"folder": "clip", "format": "long", "look": key, "captions": False, "channel": "", "end": False,
            "shots": [{**blank, "id": f"s{n + 1:02d}", **shot} for n, shot in enumerate(shots)]}


def catch_up(root: Path, log=print, given_up: set | None = None) -> bool:
    """Makes the next clip that is needed. Returns whether there was one, so the caller can look for real work in between."""
    given_up = set() if given_up is None else given_up
    can_draw = drawthings.ready()
    for key in waiting(root, can_draw):
        if (key, can_draw) in given_up:
            continue
        log(f"Style sample: {STYLES[key]['name']}")
        try:
            make(root, key, can_draw)
        except Exception as error:
            # Once is enough: it is only a sample, and trying for ever would keep the Mac busy.
            given_up.add((key, can_draw))
            log(f"Style sample {key} failed: {error}")
        return True
    return False
