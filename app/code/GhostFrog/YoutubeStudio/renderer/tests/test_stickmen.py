import math

import numpy as np
import pytest

from ghostfrog_renderer import stickmen
from ghostfrog_renderer.render import still
from ghostfrog_renderer.style import LOOKS, frame

BLANK = {"id": "s01", "type": "people", "narration": "", "screen_text": "", "items": [], "character": False}


def one(action, mood="plain", holds="nothing", says=""):
    return {"action": action, "mood": mood, "holds": holds, "says": says}


@pytest.mark.parametrize("gait", ["walk", "run"])
def test_a_foot_on_the_ground_does_not_slide(gait):
    """Measured in the world, a planted foot stays put while the body goes on over it."""
    place = None
    planted = 0
    for n in range(400):
        gone = n / 400 * 2
        x, up = stickmen.step(gait, gone, 0)
        if up > 0:
            place = None
        elif place is None:
            place = gone + x
        else:
            planted += 1
            assert gone + x == pytest.approx(place, abs=1e-6)
    assert planted > 100


def test_one_foot_is_always_down_when_walking_but_not_when_running():
    down = lambda gait: [any(stickmen.step(gait, n / 100, half)[1] == 0 for half in (0, .5)) for n in range(200)]
    assert all(down("walk"))
    assert not all(down("run"))


@pytest.mark.parametrize("to", [(.1, -.2), (.3, .3), (-.05, .02), (0, 0)])
@pytest.mark.parametrize("bend", [1, -1])
def test_bones_keep_their_length(to, bend):
    middle, end = stickmen.joint((0, 0), to, .165, bend)
    assert math.dist((0, 0), middle) == pytest.approx(.165, abs=1e-3)
    assert math.dist(middle, end) == pytest.approx(.165, abs=1e-3)


@pytest.mark.parametrize("action", [a for a in stickmen.ACTIONS if a not in stickmen.PACE])
def test_hands_and_feet_stay_above_the_ground_and_move_smoothly(action):
    last = None
    for n in range(120):
        pose = stickmen.doing(action, n / 30)
        assert min(pose.near_foot[1], pose.far_foot[1], pose.up) >= -1e-9
        if last:
            for name in ("near_hand", "far_hand", "near_foot", "far_foot"):
                assert math.dist(getattr(pose, name), getattr(last, name)) < .16, (action, n, name)
            assert abs(pose.hip - last.hip) < .05
        last = pose


@pytest.mark.parametrize("upright", [True, False])
@pytest.mark.parametrize("action", stickmen.ACTIONS)
def test_everyone_stays_inside_the_picture(action, upright):
    """Nobody is drawn over the edge once they are in their place, alone or with others."""
    size = frame("short" if upright else "long", False)
    for others in (0, 1, 2):
        shot = {**BLANK, "people": [one(action, says="Hello there"), *[one("stand")] * others]}
        left, top, right, bottom = size.area
        for who in stickmen.cast(shot, LOOKS["stickmen"], size, 4, top, bottom - 40):
            x, pose = who.at(3.9, size.width)
            reach = who.height * (math.sin(abs(pose.roll)) + .02)
            assert x - (reach if who.facing > 0 else .1 * who.height) > 0
            assert x + (reach if who.facing < 0 else .1 * who.height) < size.width
            assert who.ground - who.height * (1 + pose.up) > 0


@pytest.mark.parametrize("setting", stickmen.SETTINGS)
def test_every_place_is_drawn_and_moves(setting):
    people = [one(a, m, h, "Yes") for a, m, h in zip(("walk", "talk", "cheer"), stickmen.MOODS[1:], stickmen.HOLDS[1:])]
    task = {"look": "stickmen", "format": "short", "captions": False, "caption_style": "film", "channel": "", "words": [], "frames": 90, "picture": None,
            "shot": {**BLANK, "setting": setting, "people": people, "character": True, "screen_text": "Label"}}
    first, later = still(task, 10), still(task, 60)
    assert first.shape == (1920, 1080, 4)
    assert np.abs(first.astype(int) - later).max() > 100


def test_a_shot_with_nobody_in_it_still_shows_someone():
    task = {"look": "stickmen", "format": "long", "captions": False, "caption_style": "film", "channel": "", "words": [], "frames": 30, "picture": None,
            "shot": {**BLANK, "people": []}}
    assert still(task, 5).min() < 80
