"""A short video with every kind of shot in it, for checking the renderer and trying out looks."""
from pathlib import Path

import cv2
import numpy as np


def picture(path: Path, upright: bool) -> None:
    """A made-up landscape to stand in for an illustration."""
    width, height = (768, 1344) if upright else (1344, 768)
    sky = np.linspace((214, 190, 150), (244, 232, 214), height).astype(np.uint8)
    image = np.repeat(sky[:, None, :], width, axis=1).copy()
    cv2.circle(image, (int(width * .7), int(height * .28)), int(min(width, height) * .12), (90, 170, 240), -1, cv2.LINE_AA)
    for n, tone in enumerate(((150, 140, 96), (112, 112, 70), (70, 78, 44))):
        xs = np.arange(0, width + 8, 8)
        ys = height * (.55 + n * .14) + np.sin(xs / width * 5 + n * 2) * height * .05
        hill = np.vstack([np.column_stack([xs, ys]), [[width, height], [0, height]]]).astype(np.int32)
        cv2.fillPoly(image, [hill], tone, cv2.LINE_AA)
    cv2.imwrite(str(path), image)


def job(look: str, upright: bool) -> dict:
    blank = {"screen_text": "", "motion": "in", "focus": [.5, .5], "items": [], "unit": "", "layout": "row", "links": [],
             "image": None, "source": None}
    items = lambda *pairs: [{"label": label, "value": value} for label, value in pairs]
    shots = [
        {"type": "title", "screen_text": "Why do bikes lean?",
         "narration": "Why does a motorcycle have to lean to go round a corner?"},
        {"type": "image", "image": "episodes/0/images/sample.png", "motion": "right", "screen_text": "Every bend, every time",
         "narration": "Every bend, every time, the rider tips the whole machine towards the inside."},
        {"type": "diagram", "layout": "cycle", "screen_text": "A balancing act",
         "items": items(("Speed", 0), ("Cornering force", 0), ("Lean angle", 0)),
         "links": [{"from": 0, "to": 1, "label": "raises"}, {"from": 1, "to": 2, "label": "needs"},
                   {"from": 2, "to": 0, "label": "allows"}],
         "narration": "More speed means more cornering force, and more force needs a bigger lean."},
        {"type": "diagram", "layout": "row", "screen_text": "From engine to road",
         "items": items(("Engine", 0), ("Clutch", 0), ("Gearbox", 0), ("Rear wheel", 0)),
         "narration": "Power leaves the engine, passes the clutch, goes through the gearbox and out to the rear wheel."},
        {"type": "gears", "items": items(("Drive", 14), ("Idler", 20), ("Output", 36)), "screen_text": "Small turns big",
         "narration": "A small gear turns a big one slowly, but with far more force."},
        {"type": "bars", "unit": "degrees", "items": items(("Town riding", 15), ("Quick road", 35), ("Race track", 60)),
         "screen_text": "How far they lean", "narration": "Around town you might lean fifteen degrees, on a quick road "
                                                         "thirty five, and on a race track about sixty."},
        {"type": "closeup", "image": "episodes/0/images/sample.png", "focus": [.7, .28], "screen_text": "The inside of the bend",
         "narration": "So next time, watch the inside of the bend."},
        {"type": "source", "source": {"title": "A sample source, not a real one", "url": "https://www.example.org/sample"},
         "screen_text": "The lean balances the force pushing you outwards.",
         "narration": "It is simple physics, and it has been in the textbooks for over a century."},
    ]
    return {"version": 1, "kind": "render", "episode_id": 0, "folder": "episodes/0", "format": "short" if upright else "long",
            "look": look, "title": "Sample", "channel": "GhostFrog", "voice": "bm_george", "speed": 1.0, "captions": True,
            "music": None, "music_volume": .12, "music_start": 0,
            "shots": [{**blank, "id": f"s{n + 1:02d}", **shot} for n, shot in enumerate(shots)]}
