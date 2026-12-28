import re
import subprocess
from pathlib import Path

import numpy as np
import pytest

from ghostfrog_renderer import transitions
from ghostfrog_renderer.render import render
from ghostfrog_renderer.style import FPS

from test_mixer import SHOT, Hums

MODULE = Path(__file__).resolve().parents[2]
RED, BLUE = (200, 30, 30), (30, 30, 200)


def plain(colour):
    return np.full((192, 108, 4), (*colour, 255), np.uint8)


def test_magento_offers_the_same_ones():
    listed = re.search(r"const ALL = \[(.*?)\n    \];", (MODULE / "Model/Rendering/Transitions.php").read_text(), re.S)[1]
    assert re.findall(r"^\s+'(\w+)' =>", listed, re.M) == [transitions.CUT, *transitions.ALL]
    assert {path.stem for path in (MODULE / "view/adminhtml/web/images/transitions").glob("*.mp4")} == {transitions.CUT, *transitions.ALL}


@pytest.mark.parametrize("name", transitions.ALL)
def test_it_goes_from_one_picture_to_the_other(name):
    a, b = plain(RED), plain(BLUE)
    half = transitions.half(name, 300, 300, FPS)
    frames = [transitions.frame(name, a, b, step, half) for step in range(2 * half)]
    assert all(frame.shape == a.shape and frame.dtype == np.uint8 and (frame[..., 3] == 255).all() for frame in frames)
    red = [frame[..., 0].mean() - frame[..., 2].mean() for frame in frames]
    assert red[0] > 100 and red[-1] < -100
    assert (a[..., :3] == RED).all() and (b[..., :3] == BLUE).all()    # Neither picture is drawn on.


def test_short_scenes_and_unknown_names():
    assert transitions.half("cut", 300, 300, FPS) == transitions.half(None, 300, 300, FPS) == transitions.half("spin", 300, 300, FPS) == 0
    assert transitions.half("blur", 12, 300, FPS) == 4 and transitions.half("blur", 300, 3, FPS) == 0


def video(root, name, clips=False):
    colours = {"red": "0xC81E1E", "blue": "0x1E1EC8"}
    (root / "episodes/7").mkdir(parents=True, exist_ok=True)
    shots = []
    for n, colour in enumerate(("red", "blue", "red")):
        shot = {**SHOT, "id": f"s0{n + 1}", "type": "image", "narration": "", "seconds": 2, "transition": name}
        file = f"episodes/7/{colour}." + ("mp4" if clips else "png")
        subprocess.run(["ffmpeg", "-y", "-v", "error", "-f", "lavfi", "-i", f"color={colours[colour]}:s=270x480:r=24:d=1.5",
                        *([] if clips else ["-frames:v", "1"]), str(root / file)], check=True)
        shots.append(shot | ({"clips": [{"file": file, "seconds": 2}]} if clips else {"image": file}))
    job = {"folder": "episodes/7", "format": "short", "look": "realistic", "captions": False, "cuts": True, "end": False, "black": 1, "mixer": True,
           "transitions": {"s02": name}, "shots": shots}
    made = render(job, root, narrator=Hums())
    data = subprocess.run(["ffmpeg", "-v", "error", "-i", str(root / made["picture"]), "-vf", "scale=1:1:flags=area", "-f", "rawvideo", "-pix_fmt", "rgb24", "-"],
                          capture_output=True, check=True).stdout
    return np.frombuffer(data, np.uint8).reshape(-1, 3).astype(int)


@pytest.mark.parametrize("clips", [False, True])
def test_the_video_stays_as_long_and_changes_at_the_join(tmp_path, clips):
    cut, faded = video(tmp_path, "cut", clips), video(tmp_path, "crossfade", clips)
    assert len(cut) == len(faded)
    lean = lambda frames: frames[:, 0] - frames[:, 2]
    join = 2 * FPS
    assert lean(cut)[join - 1] > 80 and lean(cut)[join] < -80
    half = transitions.half("crossfade", 60, 60, FPS)
    assert lean(faded)[join - half - 2] > 80 and lean(faded)[join + half + 1] < -80
    assert abs(lean(faded)[join - 1] + lean(faded)[join]) < 40
    # Bit by bit, also where one file ends and the next begins.
    assert np.abs(np.diff(lean(faded)[join - half - 2:join + half + 2])).max() < 45
