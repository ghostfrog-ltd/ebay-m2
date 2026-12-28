"""The words on the black after a story."""
import json
import subprocess

import numpy as np
import pytest
from test_mixer import heard, loud, made  # noqa: F401

from ghostfrog_renderer import ending, mixer
from ghostfrog_renderer.render import inside
from ghostfrog_renderer.style import FPS, font, frame
from ghostfrog_renderer.voice import RATE

WORDS = "Keith took a parcel to the wrong house. He never found out what was in it."


def frames(path, width=108, height=192):
    data = subprocess.run(["ffmpeg", "-v", "error", "-i", str(path), "-vf", f"scale={width}:{height}", "-f", "rawvideo", "-pix_fmt", "gray", "-"],
                          capture_output=True, check=True).stdout
    return np.frombuffer(data, np.uint8).reshape(-1, height, width)


def test_the_words_take_the_place_of_the_black(made):
    root, _, sheet = made
    folder = root / "episodes/7/render"
    before = frames(folder / "picture.mp4")
    result = mixer.mix({"folder": "episodes/7", "format": "short", "music": "music/a tune.wav", "ending": {"text": WORDS, "seconds": 5}}, root, inside)
    after = frames(root / result["video"])
    black = round((sheet["length"] - 2) * FPS)
    shown = subprocess.run(["ffprobe", "-v", "error", "-select_streams", "v", "-show_entries", "frame=pts_time", "-of", "csv=p=0", str(root / result["video"])],
                           capture_output=True, text=True).stdout.replace(",", "").split()
    apart = np.diff([float(time) for time in shown])
    assert apart.min() > .02 and apart.max() < .25
    assert abs(len(after) - black - 5 * FPS) <= 6 and result["seconds"] == round(sheet["length"] + 3, 1)
    # Up to the black, it is the very same picture.
    assert np.array_equal(before[:black - 3], after[:black - 3])
    seen = after[-5 * FPS:].max(axis=(1, 2))
    assert seen[:6].max() < 25 and seen[75] > 120 and seen[-5:].max() < 25
    # The music is still there under the words, and gone at the end.
    sound = heard(root / result["video"])
    assert loud(sound, black / FPS + .5, black / FPS + 1.5) > -40 and loud(sound, result["seconds"] - .1, result["seconds"]) < -45
    assert json.loads((folder / "sheet.json").read_text())["ended"] == {"text": WORDS, "seconds": 5}
    # Taken away again, it ends as it did.
    result = mixer.mix({"folder": "episodes/7", "format": "short"}, root, inside)
    assert result["seconds"] == round(sheet["length"], 1) and json.loads((folder / "sheet.json").read_text())["ended"] is None
    # Without music there is sound to the end all the same.
    result = mixer.mix({"folder": "episodes/7", "format": "short", "ending": {"text": WORDS, "seconds": 5}}, root, inside)
    assert abs(len(heard(root / result["video"])) / RATE - result["seconds"]) < .1
    assert not (folder / "mix").exists()


def test_lines_are_about_as_long_as_each_other_and_stay_apart_where_typed():
    face = font(ending.FAMILIES, 56)
    lines = ending.wrap(WORDS + "\n\nThe end.", face, 840)
    assert lines[-2:] == ["", "The end."] and " ".join(lines[:-2]) == WORDS
    widths = [face.measureText(line) for line in lines[:-2]]
    assert max(widths) <= 840 and min(widths) > max(widths) * .6


@pytest.mark.parametrize("words", ["word " * 120, "W" * 60, "a\n\n" * 8])
@pytest.mark.parametrize("shape", ["short", "long"])
def test_too_much_of_it_is_made_smaller(words, shape):
    size = frame(shape, False)
    lit = np.argwhere(ending.picture(words.strip(), size)[..., 0] > 60)
    assert lit[:, 0].min() > size.height * .1 and lit[:, 0].max() < size.height * .9
    assert lit[:, 1].min() > size.width * .05 and lit[:, 1].max() < size.width * .95
