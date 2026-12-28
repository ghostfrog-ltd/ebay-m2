"""
The words on the black screen after a story, saying what it was about. Made by itself and put in place of the black the picture
ends on, so that new words do not need the whole video made again. The Ending tab in Magento shows the same thing, with the sizes in
view/adminhtml/web/js/ending.js. Change one and the other must change too.
"""
import subprocess
from pathlib import Path

import numpy as np
import skia

from . import draw, encode
from .style import FPS, Frame, font, frame

FAMILIES = ("Futura", "Avenir Next")
COLOUR = (235, 235, 230)
# Hundredths of the short side, the distance between lines in letter sizes, and the share of the width lines may fill.
SIZE, STEP, WIDE = 5.2, 1.45, .78
EARLY = 5.5 / FPS        # Frames are kept in another order than they are shown, so the last few wanted bring later ones along.
BLACK, FADE = .3, .6    # Seconds of nothing before and after the words, and that they take to come and go.


def wrap(text: str, face: skia.Font, width: float) -> list:
    """Lines of about the same length, and no more of them than there have to be. Lines typed apart stay apart."""
    result = []
    for line in text.splitlines():
        words = line.split()
        fewest = _fill(words, face, width)
        narrow, wide = 0.0, width
        # As narrow as it can be without another line.
        for _ in range(12):
            middle = (narrow + wide) / 2
            tried = _fill(words, face, middle)
            if len(tried) == len(fewest) and max(map(face.measureText, tried), default=0) <= middle:
                wide = middle
            else:
                narrow = middle
        result += _fill(words, face, wide) or [""]
    return result


def _fill(words: list, face: skia.Font, width: float) -> list:
    lines = []
    for word in words:
        if lines and face.measureText(f"{lines[-1]} {word}") <= width:
            lines[-1] += f" {word}"
        else:
            lines.append(word)
    return lines


def picture(text: str, size: Frame) -> np.ndarray:
    """The words at their brightest, in the middle of the black."""
    letters, width = size.unit * SIZE * (1 if size.upright else .85), size.width * (WIDE if size.upright else .6)
    while True:
        face = font(FAMILIES, letters)
        lines = wrap(text, face, width)
        if letters < 12 or len(lines) * letters * STEP <= size.height * .7 and max(map(face.measureText, lines)) <= width:
            break
        letters *= .94
    surface = skia.Surface(size.width, size.height)
    canvas = surface.getCanvas()
    canvas.clear(skia.ColorBLACK)
    metrics = face.getMetrics()
    y = (size.height - (len(lines) - 1) * letters * STEP - metrics.fAscent - metrics.fDescent) / 2
    for line in lines:
        canvas.drawString(line, (size.width - face.measureText(line)) / 2, y, face, draw.paint(COLOUR))
        y += letters * STEP
    return surface.toarray(colorType=skia.kRGBA_8888_ColorType)


def bright(at: float, seconds: float) -> float:
    """How much of the words is seen at a moment."""
    return min(1.0, max(0.0, min(at - BLACK, seconds - BLACK - at) / FADE))


def make(text: str, seconds: float, format_: str, path: Path) -> None:
    size = frame(format_, False)
    words = picture(text, size)
    writer = encode.writer(path, size.width, size.height)
    try:
        last, data = None, b""
        for index in range(round(seconds * FPS)):
            now = bright(index / FPS, seconds)
            if now != last:
                shown = words.copy()
                shown[..., :3] = (words[..., :3] * now).astype(np.uint8)
                last, data = now, shown.tobytes()
            writer.stdin.write(data)
    except BrokenPipeError:
        pass
    finally:
        writer.stdin.close()
    message = writer.stderr.read().decode(errors="replace")
    if writer.wait() != 0:
        raise RuntimeError("ffmpeg could not make the ending: " + message[-400:])


def join(video: Path, until: float, words: Path, folder: Path) -> Path:
    """The picture up to a moment inside its black, then the words. Nothing is drawn again, so it takes a second."""
    parts, joined = folder / "ending.txt", folder / "picture.mp4"
    parts.write_text(f"ffconcat version 1.0\nfile '{video.resolve()}'\noutpoint {until - EARLY:.4f}\nduration {until:.4f}\nfile '{words.resolve()}'\n", encoding="utf-8")
    result = subprocess.run(["ffmpeg", "-y", "-v", "error", "-f", "concat", "-safe", "0", "-i", str(parts), "-c", "copy", str(joined)], capture_output=True)
    if result.returncode != 0:
        raise RuntimeError("ffmpeg could not add the ending: " + result.stderr.decode(errors="replace")[-400:])
    return joined
