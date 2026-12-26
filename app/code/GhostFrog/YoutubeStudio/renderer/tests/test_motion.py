import math

import numpy as np
import pytest

from ghostfrog_renderer import captions
from ghostfrog_renderer.captions import groups, phrases, srt
from ghostfrog_renderer.style import frame
from ghostfrog_renderer.motion import cues, gear_angles, number
from ghostfrog_renderer.shots import _around, _gear_layout, _positions
from ghostfrog_renderer.voice import RATE, Silent, trim, words_from


def said(text, step=.5):
    return [(word, i * step, i * step + .4) for i, word in enumerate(text.split())]


def test_parts_appear_as_they_are_named():
    times = cues(["Clutch", "Gearbox", "Rear wheel"], said("the clutch then gearboxes and the rear wheel"), 20)
    assert times == pytest.approx([.35, 1.35, 2.85])


def test_parts_never_named_share_the_time_between():
    times = cues(["Clutch", "Mystery", "Wheel"], said("the clutch does a lot before the wheel"), 20)
    assert times[0] < times[1] < times[2]


def test_everything_is_up_in_time_to_be_read():
    assert max(cues(["A long", "Late part"], said("one two three four late"), 2.5)) <= 2.5 * .62
    assert cues(["Alpha", "Beta"], [], 10) == pytest.approx([.15, 1.05])
    assert cues([], said("x"), 3) == []


@pytest.mark.parametrize("teeth", [[14, 20, 36], [60, 8], [12, 12, 12, 12]])
@pytest.mark.parametrize("turn", [0, .37, 2.9])
def test_gears_mesh(teeth, turn):
    """Where two gears touch, a tooth of one must face a gap of the other, at any moment."""
    _, bearings, _ = _gear_layout(teeth, (0, 0, 900, 900), False)
    angles = gear_angles(teeth, bearings, turn)
    for i, bearing in enumerate(bearings):
        mine = (bearing - angles[i]) * teeth[i] / math.tau
        theirs = (bearing + math.pi - angles[i + 1]) * teeth[i + 1] / math.tau
        # Both are measured the same way round their own gear, so at the contact they run opposite ways.
        assert (mine + theirs) % 1 == pytest.approx(.5)


def test_gears_turn_at_their_ratio_the_other_way():
    still, turned = gear_angles([10, 30], [0], 0), gear_angles([10, 30], [0], .3)
    assert turned[1] - still[1] == pytest.approx(-.1)


@pytest.mark.parametrize("teeth", [[14, 20, 36], [40, 8, 40], [8, 60, 8, 60]])
@pytest.mark.parametrize("upright", [True, False])
def test_gears_fit_and_do_not_run_into_each_other(teeth, upright):
    box = (0, 0, 900, 700)
    centres, _, module = _gear_layout(teeth, box, upright)
    assert module > 0
    for i, (x, y) in enumerate(centres):
        radius = module * (teeth[i] / 2 + .92)
        assert x - radius >= box[0] and x + radius <= box[2] and y - radius >= box[1] and y + radius <= box[3]
        for j in range(i + 2, len(teeth)):
            assert math.dist(centres[i], centres[j]) > radius + module * (teeth[j] / 2 + .92)


def test_numbers():
    assert [number(1200), number(2.5), number(.333)] == ["1,200", "2.5", "0.33"]


def test_caption_groups_break_at_punctuation_and_leave_no_word_alone():
    texts = [[word[0] for word in group] for group in groups(said("One two, three four five six seven"), 4)]
    assert texts == [["One", "two,"], ["three", "four", "five", "six", "seven"]]


def test_caption_file():
    text = srt([("Hello", 0, .4), ("there.", .5, 1.0), ("Bye", 3661.5, 3662)])
    assert text.startswith("1\n00:00:00,000 --> 00:00:01,350\nHello there.\n")
    assert "2\n01:01:01,500 --> 01:01:02,350\nBye\n" in text


def test_voice_pieces_become_the_words_as_written():
    tokens = [("I", " ", 0, .2), ("do", "", .2, .4), ("n't", " ", .4, .5), ("know", "", .5, .9), (".", "", None, None)]
    assert words_from(tokens, "I don't know.", 1.0) == [("I", 0, .2), ("don't", .2, .5), ("know.", .5, .9)]


def test_words_without_a_time_fill_the_gap():
    tokens = [("a", " ", 0, .2), ("b", " ", None, None), ("c", "", .8, 1.0)]
    words = words_from(tokens, "a b c", 1.0)
    assert words[1][1] == .2 and .2 < words[1][2] <= .8


def test_words_still_come_out_when_the_pieces_do_not_match():
    words = words_from([("twenty", " ", 0, .5), ("twenty", " ", .5, 1), ("six", "", 1, 1.4)], "2026", 1.4)
    assert [word[0] for word in words] == ["2026"]


def test_silent_voice_is_timed():
    audio, words = Silent().speak("One two. Three")
    assert len(words) == 3 and words[-1][2] <= len(audio) / 24000 and all(a[2] <= b[1] for a, b in zip(words, words[1:]))


@pytest.mark.parametrize("upright", [True, False])
def test_an_arrow_past_a_box_goes_round_it(upright):
    centres, size = _positions(3, "row", (80, 200, 1000, 1200), upright)
    assert _around(centres, size, 0, 1, 10) is None
    for line in (_around(centres, size, 0, 2, 10), _around(centres, size, 2, 0, 10)):
        x, y = centres[1]
        assert all(abs(px - x) > size[0] / 2 or abs(py - y) > size[1] / 2 for px, py in line)


def test_silence_round_the_words_is_cut_and_they_move_with_it():
    audio = np.zeros(RATE * 2, np.float32)
    audio[RATE // 2:RATE] = .5
    cut, words = trim(audio, [("One", .5, .75), ("two.", .75, 1.02)])
    assert len(cut) / RATE == pytest.approx(.64, abs=.01)
    assert words == [("One", pytest.approx(.04), pytest.approx(.29)), ("two.", pytest.approx(.29), pytest.approx(.56))]
    assert trim(np.zeros(10, np.float32), [("x", 0, 1)])[1] == [("x", 0, 1)]


def test_film_captions_hold_a_whole_sentence_and_do_not_break_at_commas():
    words = [(word, n * .3, n * .3 + .28) for n, word in enumerate("You didn't, though. Keith, is it?".split())]
    assert [" ".join(word[0] for word in group) for group in groups(words, 9, stops=".!?")] == ["You didn't, though.", "Keith, is it?"]


def spoken(text):
    return [(word, n * .3, n * .3 + .28) for n, word in enumerate(text.split())]


def test_long_sentences_are_cut_evenly_with_no_scraps():
    cut = lambda text: [" ".join(word[0] for word in part) for part in phrases(spoken(text))]
    assert cut("So she said half nine, at the Crown on Fenwick Street.") == ["So she said half nine,", "at the Crown on Fenwick Street."]
    parts = cut("It was dead in there, it was just me and Dave, and he'd wiped the same table about three times.")
    assert all(3 <= len(part.split()) <= 9 for part in parts) and parts[0].endswith(",")
    assert cut("Fine. Not one.") == ["Fine.", "Not one."]


def test_each_shot_shows_its_own_words(monkeypatch):
    """A list of words that is gone can leave its place in memory to the next shot's."""
    shown = []
    monkeypatch.setattr(captions, "_phrase", lambda canvas, frame, style, words: shown.append(" ".join(words)))
    for n in range(50):
        captions.overlay(None, frame("short", True), spoken(f"Shot {n}."), .1)
    assert shown == [f"Shot {n}." for n in range(50)]
