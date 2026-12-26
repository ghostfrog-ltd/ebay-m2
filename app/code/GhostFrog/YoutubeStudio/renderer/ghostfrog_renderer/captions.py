"""Captions in the picture, and the caption file for YouTube."""
from dataclasses import dataclass
from functools import lru_cache

import skia

from . import draw
from .motion import clamp
from .style import Frame, font


@dataclass(frozen=True)
class Style:
    """How captions look. Sizes are in hundredths of the picture's short side."""
    families: tuple
    size: float
    bold: bool = False
    capitals: bool = False
    colour: tuple = (255, 255, 255)


# The names are the choices under Studio Configuration in Magento. All are plain on purpose: no boxes, thick outlines
# or words lighting up, which make a video look cheap.
STYLES = {
    "yellow": Style(("Futura", "Avenir Next"), 4.9, colour=(255, 222, 66)),
    "film": Style(("Helvetica Neue", "Arial"), 4.7),
    "book": Style(("Baskerville", "Georgia"), 6.0),
    "modern": Style(("Avenir Next Condensed", "Helvetica Neue"), 7.6, bold=True, capitals=True),
    "typewriter": Style(("American Typewriter", "Courier New"), 5.0),
}


def groups(words: list, most: int, longest_gap: float = .6, stops: str = ".!?,;:…") -> list:
    """Splits words into groups that break at punctuation and pauses, never leaving one word over."""
    result, group = [], []
    for i, word in enumerate(words):
        group.append(word)
        following = words[i + 1] if i + 1 < len(words) else None
        ends = word[0].rstrip("\"'”’)")[-1:] in tuple(stops)
        left = len(words) - i - 1
        if following is None or ends or following[1] - word[2] > longest_gap or (len(group) >= most and left != 1) \
                or len(group) > most:
            result.append(group)
            group = []
    return result


def overlay(canvas, frame: Frame, words: list, time: float, style: str = "yellow") -> None:
    """The phrase being spoken, still and whole, like the subtitles of a film."""
    shown = _cached(tuple(words))
    for n, phrase in enumerate(shown):
        following = shown[n + 1][0][1] if n + 1 < len(shown) else float("inf")
        if phrase[0][1] - .05 <= time < min(phrase[-1][2] + .35, following - .05):
            _phrase(canvas, frame, STYLES.get(style, STYLES["yellow"]), [word[0] for word in phrase])
            return


MOST = 9  # Words on screen at once.


def phrases(words: list) -> list:
    """Whole sentences, with long ones cut into parts of about the same length, at a comma where there is one near."""
    result = []
    for sentence in groups(words, len(words) + 1, stops=".!?…"):
        while len(sentence) > MOST:
            parts = -(-len(sentence) // MOST)
            even = len(sentence) / parts
            cut = min(range(3, min(MOST, len(sentence) - 3) + 1),
                      key=lambda n: abs(n - even) - (2.5 if sentence[n - 1][0][-1] in ",;:" else 0))
            result.append(sentence[:cut])
            sentence = sentence[cut:]
        result.append(sentence)
    return result


@lru_cache(maxsize=8)
def _cached(words: tuple) -> list:
    return phrases(list(words))


def _phrase(canvas, frame: Frame, style: Style, words: list) -> None:
    """On one line or two of about the same length, with a thin dark edge that keeps it readable on anything."""
    words = [word.upper() for word in words] if style.capitals else words
    size, width = frame.unit * style.size * (1 if frame.upright else .8), frame.width * .76
    face = font(style.families, size, style.bold)
    lines = [" ".join(words)]
    if face.measureText(lines[0]) > width and len(words) > 1:
        lines = min(([" ".join(words[:n]), " ".join(words[n:])] for n in range(1, len(words))),
                    key=lambda pair: max(face.measureText(line) for line in pair))
    widest = max(face.measureText(line) for line in lines)
    if widest > width:
        face = font(style.families, size * width / widest, style.bold)
    step = face.getSize() * 1.28
    y = frame.caption_y - (len(lines) - 1) * step / 2
    for line in lines:
        # Upright pictures keep left of YouTube's buttons.
        x = (frame.width * (.95 if frame.upright else 1) - face.measureText(line)) / 2
        canvas.drawString(line, x, y, face, draw.shadow(.55, face.getSize() * .2))
        canvas.drawString(line, x, y, face, draw.paint((0, 0, 0), .8, face.getSize() * .09))
        canvas.drawString(line, x, y, face, draw.paint(style.colour))
        y += step


def srt(words: list) -> str:
    """A caption file, for YouTube to show and search."""
    blocks = []
    lines = groups(words, 10)
    for n, group in enumerate(lines):
        start = group[0][1]
        end = group[-1][2] + .35
        if n + 1 < len(lines):
            end = min(end, lines[n + 1][0][1])
        end = max(end, start + .2)
        blocks.append(f"{n + 1}\n{_clock(start)} --> {_clock(end)}\n{' '.join(word[0] for word in group)}\n")
    return "\n".join(blocks)


def _clock(seconds: float) -> str:
    total = int(round(clamp(seconds, 0, 359999) * 1000))
    return f"{total // 3600000:02d}:{total // 60000 % 60:02d}:{total // 1000 % 60:02d},{total % 1000:03d}"
