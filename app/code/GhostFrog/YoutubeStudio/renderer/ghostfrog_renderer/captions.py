"""Word-by-word captions in the picture, and the caption file for YouTube."""
import skia

from . import draw
from .motion import clamp, pop, since
from .style import Frame, Look, font


def groups(words: list, most: int, longest_gap: float = .6) -> list:
    """Splits words into short groups that break at punctuation and pauses, never leaving one word over."""
    result, group = [], []
    for i, word in enumerate(words):
        group.append(word)
        following = words[i + 1] if i + 1 < len(words) else None
        ends = word[0].rstrip("\"'”’)")[-1:] in {".", "!", "?", ",", ";", ":", "…"}
        left = len(words) - i - 1
        if following is None or ends or following[1] - word[2] > longest_gap or (len(group) >= most and left != 1) \
                or len(group) > most:
            result.append(group)
            group = []
    return result


def overlay(canvas, frame: Frame, look: Look, words: list, time: float) -> None:
    """The group being spoken, with the word being spoken on a coloured block."""
    for group in _cached(words, 4 if frame.upright else 7):
        start, end = group[0][1], group[-1][2]
        if not start - .05 <= time <= end + .25:
            continue
        later = [g for g in _cached(words, 4 if frame.upright else 7) if g[0][1] > start]
        if later and time >= later[0][0][1] - .05:
            continue
        _group(canvas, frame, look, group, time)
        return


_memo: dict = {}


def _cached(words: list, most: int) -> list:
    key = (id(words), most)
    if key not in _memo:
        _memo.clear()
        _memo[key] = groups(words, most)
    return _memo[key]


def _group(canvas, frame: Frame, look: Look, group: list, time: float) -> None:
    u = frame.unit
    size = u * (7.6 if frame.upright else 4.4)
    width = frame.width * (.80 if frame.upright else .84)
    face = font(look.body, size, True)
    texts = [word[0] for word in group]
    total = face.measureText(" ".join(texts))
    if total > width * (2 if frame.upright else 1):
        face = font(look.body, size * width * (2 if frame.upright else 1) / total * .94, True)
    # A little wider than usual, so the coloured block clears the words beside it.
    space = face.measureText(" ") * 1.3
    # Into lines, at most two.
    lines, line, used = [], [], 0.0
    for word in group:
        length = face.measureText(word[0])
        if line and used + space + length > width:
            lines.append((line, used))
            line, used = [], 0.0
        used += (space if line else 0) + length
        line.append((word, length))
    lines.append((line, used))
    step = face.getSize() * 1.36
    y = frame.caption_y - (len(lines) - 1) * step / 2
    outline = draw.paint((0, 0, 0), .78, face.getSize() * .2)
    current = max((word for word in group if word[1] <= time + .04), key=lambda word: word[1], default=group[0])
    for line, length in lines:
        # Upright pictures keep left of YouTube's buttons.
        x = (frame.width * (.95 if frame.upright else 1) - length) / 2
        for word, word_width in line:
            if word is current:
                grow = .92 + .08 * pop(since(time, word[1], .12))
                pad = face.getSize() * .17
                box = skia.Rect.MakeXYWH(x - pad, y - face.getSize() * .84, word_width + pad * 2, face.getSize() * 1.14)
                box = skia.Rect.MakeXYWH(box.centerX() - box.width() * grow / 2, box.centerY() - box.height() * grow / 2,
                                         box.width() * grow, box.height() * grow)
                canvas.drawRoundRect(box, pad, pad, draw.paint(look.accent))
                canvas.drawString(word[0], x, y, face, draw.paint(look.on_accent))
            else:
                canvas.drawString(word[0], x, y, face, outline)
                canvas.drawString(word[0], x, y, face, draw.paint((255, 255, 255)))
            x += word_width + space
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
