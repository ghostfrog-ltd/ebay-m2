"""A few words in every voice, high to deep, for choosing one in Magento."""
import subprocess
from pathlib import Path

import numpy as np

from . import mixer, voice

# Lines::VOICES and Mixer::DEPTHS in Magento.
VOICES = ("bm_george", "bm_fable", "bm_lewis", "bm_daniel", "bf_emma", "bf_isabella", "bf_alice", "bf_lily", *voice.MIXES,
          "am_fenrir", "am_michael", "am_puck", "am_echo", "am_eric", "am_liam", "am_onyx", "af_heart", "af_bella", "af_nicole", "af_aoede",
          "af_kore", "af_sarah", "af_nova", "af_alloy", "af_sky", "af_jessica", "af_river")
DEPTHS = (112, 106, 100, 92, 84, 76)
WORDS = "Nobody slept for three days. Then he laughed. What have you done?"


def catch_up(root: Path, log=print, given_up: set | None = None) -> bool:
    """Makes the ones that are missing, until real work turns up. Returns whether it made any."""
    given_up = set() if given_up is None else given_up
    room = root / "voices" / mixer.ECHO
    if not room.is_file():
        # For hearing the samples with an echo.
        room.parent.mkdir(exist_ok=True)
        mixer.save_echo(room)
    left = [(name, depth) for name in VOICES for depth in DEPTHS if not (root / f"voices/{name}-{depth}.mp3").is_file()]
    if not left or "voices" in given_up or not voice.available():
        return False
    log("Making samples of the voices")
    try:
        narrator = voice.narrator(VOICES[0], 1.0)
        (root / "voices").mkdir(exist_ok=True)
        for name, depth in left:
            if any(path.stem.isdigit() for path in (root / "jobs").glob("*.json")):
                return True
            sound, _ = voice.say(narrator, WORDS, name, 1.0, depth / 100)
            part = root / f"voices/{name}-{depth}.part.mp3"
            subprocess.run(["ffmpeg", "-y", "-v", "error", "-f", "f32le", "-ar", str(voice.RATE), "-ac", "1", "-i", "-", "-af", "loudnorm=I=-18:TP=-2",
                            "-ar", "44100", "-b:a", "96k", str(part)], input=np.asarray(sound, "<f4").tobytes(), check=True, capture_output=True)
            part.replace(root / f"voices/{name}-{depth}.mp3")
    except Exception as error:
        given_up.add("voices")
        log(f"The voice samples failed: {error}")
    return True
