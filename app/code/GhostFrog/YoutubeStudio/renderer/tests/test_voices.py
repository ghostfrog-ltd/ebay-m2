import re
from pathlib import Path

import pytest

from ghostfrog_renderer import tryouts, voice

MODULE = Path(__file__).parents[2]


def test_magento_offers_the_voices_that_have_samples():
    listed = re.search(r"const VOICES = \[(.*?)\];", (MODULE / "Model/Writing/Lines.php").read_text(), re.S)[1]
    assert re.findall(r"'(\w+)' =>", listed) == list(tryouts.VOICES)
    settings = re.findall(r">([ab][fm]_\w+)</option>", (MODULE / "etc/adminhtml/system.xml").read_text())
    assert sorted(settings) == sorted(tryouts.VOICES)


def test_a_mix_is_made_of_two_real_voices_of_its_own_kind():
    for name, pair in voice.MIXES.items():
        halves = pair.split(",")
        assert len(set(halves)) == 2 and not set(halves) & set(voice.MIXES)
        assert {half[:3] for half in halves} == {name[:3]}


@pytest.mark.parametrize("name", tryouts.VOICES)
def test_every_voice_is_known(name):
    assert voice.known(name) == name


def test_a_voice_is_said_in_its_own_accent():
    asked = []
    narrator = object.__new__(voice.Kokoro)
    narrator.name, narrator.speed = "bm_george", 1
    narrator.pipelines = {accent: lambda text, voice, speed, accent=accent: asked.append((accent, voice)) or [] for accent in "ab"}
    for name in ("am_puck", "bm_arthur", None):
        narrator.speak("Hello.", name)
    assert asked == [("a", "am_puck"), ("b", "bm_george,bm_fable"), ("b", "bm_george")]
