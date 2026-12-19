"""Easing, and when each part of a shot appears. No drawing here."""
import math
import re


def clamp(value: float, low: float = 0.0, high: float = 1.0) -> float:
    return max(low, min(high, value))


def ease(value: float) -> float:
    """Slow, fast, slow."""
    value = clamp(value)
    return value * value * (3 - 2 * value)


def ease_out(value: float) -> float:
    return 1 - (1 - clamp(value)) ** 3


def pop(value: float) -> float:
    """Overshoots a little, then settles at 1."""
    value = clamp(value)
    return 1 + 2.2 * (value - 1) ** 3 + 1.2 * (value - 1) ** 2


def since(time: float, start: float, length: float) -> float:
    """How far through something that starts at `start` and takes `length` seconds."""
    return clamp((time - start) / length) if length > 0 else float(time >= start)


def _stem(word: str) -> str:
    word = re.sub(r"[^\w]", "", word.lower())
    for ending in ("ing", "ed", "es", "s"):
        if len(word) > len(ending) + 3 and word.endswith(ending):
            return word[: -len(ending)]
    return word


def cues(labels: list, words: list, duration: float) -> list:
    """
    When each labelled part should appear: just before the narrator first says one of its words. Parts never
    mentioned share out the time between their neighbours, in order, and everything is up with time to read it.
    """
    if not labels:
        return []
    latest = max(.3, duration * .62)
    spoken = [(_stem(text), start) for text, start, _ in words]
    found = []
    used = set()
    for label in labels:
        stems = {_stem(part) for part in label.split() if len(_stem(part)) > 2}
        hit = next((i for i, (stem, _) in enumerate(spoken) if stem in stems and i not in used), None)
        if hit is not None:
            used.add(hit)
        found.append(None if hit is None else clamp(spoken[hit][1] - .15, .15, latest))
    if all(value is None for value in found):
        step = min(.9, latest / len(labels))
        return [.15 + i * step for i in range(len(labels))]
    for i, value in enumerate(found):
        if value is not None:
            continue
        before = next((found[j] for j in range(i - 1, -1, -1) if found[j] is not None), .0)
        after = next(((found[j], j) for j in range(i + 1, len(found)) if found[j] is not None), (latest, len(found)))
        found[i] = clamp(before + max(0.0, after[0] - before) / (after[1] - i + 1), .15, latest)
    return found


def gear_angles(teeth: list, bearings: list, first: float) -> list:
    """
    Turns each gear in a train so its teeth fall in its neighbour's gaps.

    teeth: tooth counts. bearings: direction in radians from each gear to the next. first: angle of the first gear.
    A gear turns the other way to the one before, by the ratio of their teeth.
    """
    angles = [first]
    for i, bearing in enumerate(bearings):
        ratio = teeth[i] / teeth[i + 1]
        angles.append(bearing + math.pi + (bearing - angles[i]) * ratio - math.pi / teeth[i + 1])
    return angles


def number(value: float) -> str:
    """1200.0 -> 1,200 and 2.5 -> 2.5"""
    return f"{value:,.0f}" if abs(value - round(value)) < 1e-9 else f"{value:,.2f}".rstrip("0").rstrip(".")
