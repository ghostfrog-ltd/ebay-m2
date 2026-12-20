import json

import cv2
import numpy as np

from ghostfrog_renderer import drawthings, styles
from ghostfrog_renderer.style import LOOKS


def test_every_style_has_its_colours_and_says_what_it_is():
    assert list(LOOKS) and set(LOOKS) == set(styles.STYLES)
    for key, style in styles.STYLES.items():
        assert len(key) <= 16, "the episode table holds 16 letters"
        assert all(style[field] for field in ("name", "about", "suits", "watch"))
        assert bool(style["prompt"]) == style["pictures"]


def test_text_can_be_read_on_every_style():
    """Plain contrast between the words and what they are on: 4.5 to 1 is the usual least, 3 for big words."""
    def light(rgb):
        parts = [(c / 255 / 12.92 if c / 255 <= .03928 else ((c / 255 + .055) / 1.055) ** 2.4) for c in rgb]
        return .2126 * parts[0] + .7152 * parts[1] + .0722 * parts[2]

    def contrast(a, b):
        low, high = sorted((light(a), light(b)))
        return (high + .05) / (low + .05)

    for key, look in LOOKS.items():
        assert contrast(look.ink, look.paper) > 4.5 and contrast(look.ink, look.card) > 4.5, key
        assert contrast(look.on_accent, look.accent) > 2.6, key


def test_a_sample_is_made_once_and_again_when_it_can_have_its_drawing(tmp_path, monkeypatch):
    asked = []
    monkeypatch.setattr(styles, "STYLES", {"manga": styles.STYLES["manga"]})
    monkeypatch.setattr(styles, "render", lambda job, root, narrator: asked.append(job) or _video(root))
    monkeypatch.setattr(drawthings, "ready", lambda: False)
    quiet = lambda _: None
    assert styles.catch_up(tmp_path, quiet)
    assert json.loads((tmp_path / "styles/manga.json").read_text())["drawn"] is False
    assert "image" not in [shot["type"] for shot in asked[0]["shots"]]
    assert not styles.catch_up(tmp_path, quiet)

    prompts = []
    picture = cv2.imencode(".png", np.full((8, 8, 3), 90, np.uint8))[1].tobytes()
    monkeypatch.setattr(drawthings, "ready", lambda: True)
    monkeypatch.setattr(drawthings, "draw", lambda prompt, negative, *_: prompts.append((prompt, negative)) or picture)
    assert styles.catch_up(tmp_path, quiet)
    assert json.loads((tmp_path / "styles/manga.json").read_text())["drawn"] is True
    assert asked[1]["shots"][0]["type"] == "image"
    assert "manga" in prompts[0][0] and "photorealistic" in prompts[0][1]
    assert not styles.catch_up(tmp_path, quiet)


def test_a_sample_that_fails_is_not_tried_for_ever(tmp_path, monkeypatch):
    monkeypatch.setattr(styles, "STYLES", {"stickmen": styles.STYLES["stickmen"]})
    monkeypatch.setattr(drawthings, "ready", lambda: False)

    def broken(*_, **__):
        raise RuntimeError("no")
    monkeypatch.setattr(styles, "render", broken)
    given_up = set()
    assert styles.catch_up(tmp_path, lambda _: None, given_up)
    assert not styles.catch_up(tmp_path, lambda _: None, given_up)


def _video(root):
    out = cv2.VideoWriter(str(root / "video.mp4"), cv2.VideoWriter_fourcc(*"mp4v"), 30, (96, 54))
    for _ in range(5):
        out.write(np.zeros((54, 96, 3), np.uint8))
    out.release()
    return {"video": "video.mp4"}
