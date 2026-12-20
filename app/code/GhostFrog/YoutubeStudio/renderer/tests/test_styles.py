import json

import cv2
import numpy as np

from ghostfrog_renderer import pictures, styles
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
    monkeypatch.setattr(pictures, "ready", lambda: False)
    quiet = lambda _: None
    assert styles.catch_up(tmp_path, quiet)
    assert json.loads((tmp_path / "styles/manga.json").read_text())["drawn"] is False
    assert "image" not in [shot["type"] for shot in asked[0]["shots"]]
    assert not styles.catch_up(tmp_path, quiet)

    prompts = []
    picture = cv2.imencode(".png", np.full((8, 8, 3), 90, np.uint8))[1].tobytes()
    monkeypatch.setattr(pictures, "ready", lambda: True)
    monkeypatch.setattr(pictures, "draw", lambda wanted, *_: prompts.append(wanted[0][0]) or iter([picture]))
    assert styles.catch_up(tmp_path, quiet)
    assert json.loads((tmp_path / "styles/manga.json").read_text())["drawn"] is True
    assert asked[1]["shots"][0]["type"] == "image"
    assert prompts[0].endswith(styles.SCENE) and "manga" in prompts[0].split("The scene")[0]
    assert not styles.catch_up(tmp_path, quiet)


def test_a_sample_that_fails_is_not_tried_for_ever(tmp_path, monkeypatch):
    monkeypatch.setattr(styles, "STYLES", {"stickmen": styles.STYLES["stickmen"]})
    monkeypatch.setattr(pictures, "ready", lambda: False)

    def broken(*_, **__):
        raise RuntimeError("no")
    monkeypatch.setattr(styles, "render", broken)
    given_up = set()
    assert styles.catch_up(tmp_path, lambda _: None, given_up)
    assert not styles.catch_up(tmp_path, lambda _: None, given_up)


def test_a_style_in_one_colour_stays_in_it_whatever_the_model_draws():
    green = np.zeros((40, 40, 3), np.uint8)
    green[:, :20] = (40, 160, 60)
    green[:20, 20:] = (255, 255, 255)
    data = cv2.imencode(".png", green)[1].tobytes()
    assert styles.finish(data, "realistic") == data
    assert styles.finish(data, "") == data
    for key in ("sepia", "blueprint", "manga"):
        dark, light = (np.array(colour[::-1], float) for colour in styles.STYLES[key]["tint"])
        for pixel in cv2.imdecode(np.frombuffer(styles.finish(data, key), np.uint8), cv2.IMREAD_COLOR).reshape(-1, 3):
            share = (pixel - dark) / (light - dark)
            assert np.ptp(share) < .02 and -.01 < share.mean() < 1.01, key


def _video(root):
    out = cv2.VideoWriter(str(root / "video.mp4"), cv2.VideoWriter_fourcc(*"mp4v"), 30, (96, 54))
    for _ in range(5):
        out.write(np.zeros((54, 96, 3), np.uint8))
    out.release()
    return {"video": "video.mp4"}
