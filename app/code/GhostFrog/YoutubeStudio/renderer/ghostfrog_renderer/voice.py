"""Speech with the time of every word. Kokoro runs on this Mac; without it the video is silent but still timed."""
import importlib.util
import re
import warnings

import numpy as np

RATE = 24000
# British voices of our own, each halfway between two of Kokoro's. The pairs are the ones least like each other.
MIXES = {"bm_arthur": "bm_george,bm_fable", "bm_harry": "bm_fable,bm_daniel", "bm_stanley": "bm_lewis,bm_daniel", "bm_tom": "bm_george,bm_lewis",
         "bf_rose": "bf_emma,bf_alice", "bf_grace": "bf_emma,bf_lily", "bf_ruby": "bf_isabella,bf_alice", "bf_florence": "bf_isabella,bf_lily"}


class Silent:
    """Stands in for the narrator: no sound, with words timed about as fast as someone reads."""
    name = "silent"

    def speak(self, text: str, voice: str | None = None, speed: float = 1.0) -> tuple:
        words, time = [], 0.0
        for word in text.split():
            length = (.13 + .055 * len(word)) / speed
            words.append((word, time, time + length))
            time += length + (.28 if word[-1] in ".!?" else .12 if word[-1] in ",;:" else .03)
        return np.zeros(int(time * RATE), np.float32), words


class Kokoro:
    """The Kokoro voice (Apache 2.0 licence, fine to publish with)."""

    def __init__(self, voice: str, speed: float):
        with warnings.catch_warnings():
            warnings.simplefilter("ignore")
            from kokoro import KPipeline
            # b is British English and a is American. They say words differently but share the model.
            british = KPipeline(lang_code="b", repo_id="hexgrad/Kokoro-82M")
            self.pipelines = {"b": british, "a": KPipeline(lang_code="a", repo_id="hexgrad/Kokoro-82M", model=british.model)}
        self.name, self.speed = voice, speed

    def speak(self, text: str, voice: str | None = None, speed: float = 1.0) -> tuple:
        sound, tokens, offset = [], [], 0.0
        name = known(voice or self.name)
        for part in self.pipelines[name[0]](text, voice=MIXES.get(name, name), speed=self.speed * speed):
            audio = part.audio.numpy().astype(np.float32)
            tokens += [(t.text, t.whitespace, None if t.start_ts is None else t.start_ts + offset,
                        None if t.end_ts is None else t.end_ts + offset) for t in part.tokens or []]
            sound.append(audio)
            offset += len(audio) / RATE
        audio = np.concatenate(sound) if sound else np.zeros(0, np.float32)
        return trim(audio, words_from(tokens, text, len(audio) / RATE))


def say(narrator, text: str, voice: str | None, speed: float = 1.0, depth: float = 1.0) -> tuple:
    """Speaks quicker or slower, and higher or deeper. Below 1 is deeper: a bigger body, at the same pace."""
    speed, depth = min(1.6, max(.5, speed)), min(1.4, max(.6, depth))
    if speed == depth == 1:
        return narrator.speak(text, voice)
    # Spoken quicker and played back slower by as much, only the pitch is left changed.
    audio, words = narrator.speak(text, voice, speed / depth)
    return stretch(audio, depth), [(word, start / depth, end / depth) for word, start, end in words]


def stretch(audio: np.ndarray, rate: float) -> np.ndarray:
    size = round(len(audio) / rate)
    if rate == 1 or not size:
        return audio
    # Silence at the end, or its first moment would run into its last.
    padded = np.concatenate([audio, np.zeros(RATE // 5, np.float32)])
    longer = round(len(padded) / rate)
    waves = np.fft.rfft(padded)
    kept = np.zeros(longer // 2 + 1, waves.dtype)
    both = min(len(kept), len(waves))
    kept[:both] = waves[:both]
    return (np.fft.irfft(kept, longer) * longer / len(padded))[:size].astype(np.float32)


def trim(audio: np.ndarray, words: list) -> tuple:
    """Cuts the silence the voice leaves before and after each piece, so the shots set the pace."""
    loud = np.flatnonzero(np.abs(audio) > .01)
    if not loud.size:
        return audio, words
    first = max(0, int(loud[0]) - int(.04 * RATE))
    last = min(len(audio), int(loud[-1]) + int(.10 * RATE))
    cut, length = first / RATE, (last - first) / RATE
    moved = [(text, min(length, max(0.0, s - cut)), min(length, max(0.0, e - cut))) for text, s, e in words]
    return audio[first:last], moved


def words_from(tokens: list, text: str, duration: float) -> list:
    """
    Joins the voice's pieces ("don" + "'t", "end" + ".") back into the words as written, each with its time. Words
    the voice gave no time share out the gap they sit in.
    """
    written = text.split()
    spans, piece, start, end = [], "", None, None
    for piece_text, space, s, e in tokens:
        piece += piece_text
        start = s if start is None else start
        end = e if e is not None else end
        if space or piece_text == tokens[-1][0] and (piece_text, space, s, e) is tokens[-1]:
            spans.append([piece, start, end])
            piece, start, end = "", None, None
    if piece:
        spans.append([piece, start, end])
    if len(spans) != len(written):
        # The pieces do not line up with the text, so place the words by their length instead.
        return _spread(written, 0.0, duration)
    timed = [[word, span[1], span[2]] for word, span in zip(written, spans)]
    i = 0
    while i < len(timed):
        if timed[i][1] is not None and timed[i][2] is not None:
            i += 1
            continue
        j = i
        while j < len(timed) and (timed[j][1] is None or timed[j][2] is None):
            j += 1
        before = timed[i - 1][2] if i else 0.0
        after = timed[j][1] if j < len(timed) else duration
        for k, (word, s, e) in enumerate(_spread([w[0] for w in timed[i:j]], before, max(before, after))):
            timed[i + k] = [word, s, e]
        i = j
    return [tuple(word) for word in timed]


def _spread(words: list, start: float, end: float) -> list:
    total = sum(len(word) + 1 for word in words) or 1
    result, time = [], start
    for word in words:
        length = (end - start) * (len(word) + 1) / total
        result.append((word, time, time + length * .92))
        time += length
    return result


def known(voice: str) -> str:
    if not re.fullmatch(r"[ab][fm]_[a-z]+", voice):
        raise RuntimeError(f"Unknown voice: {voice}")
    return voice


def available() -> bool:
    return importlib.util.find_spec("kokoro") is not None


def narrator(voice: str, speed: float):
    if not available():
        return Silent()
    return Kokoro(known(voice), speed)
