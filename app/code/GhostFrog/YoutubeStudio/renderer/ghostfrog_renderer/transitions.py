"""How one scene turns into the next. The names are in Model/Rendering/Transitions.php too, and a test compares them.

Half of a transition is at the end of one scene and half at the start of the next, so the video stays as long as it was. Each half is
drawn by itself, so a frame may depend on nothing but the two pictures and how far along it is.
"""
import cv2
import numpy as np

CUT = "cut"
WHITE = 255


def _ease(t: float) -> float:
    return t * t * (3 - 2 * t)


def _mix(a: np.ndarray, b: np.ndarray, share: float) -> np.ndarray:
    return cv2.addWeighted(a, 1 - share, b, share, 0)


def _towards(image: np.ndarray, colour: int, share: float) -> np.ndarray:
    out = cv2.addWeighted(image, 1 - share, np.full_like(image, colour), share, 0)
    out[..., 3] = 255
    return out


def _middle(t: float, width: float = .3) -> float:
    """From nothing to all of it around the middle, for changing pictures while neither can be made out."""
    return _ease(min(1.0, max(0.0, (t - .5) / width + .5)))


def _crossfade(a, b, t):
    return _mix(a, b, _ease(t))


def _black(a, b, t):
    return _towards(a, 0, _ease(t * 2)) if t < .5 else _towards(b, 0, _ease(2 - t * 2))


def _white(a, b, t):
    # Up fast and down slowly, as a flash is.
    return _towards(a, WHITE, (t / .35) ** 2) if t < .35 else _towards(b, WHITE, ((1 - t) / .65) ** 1.5)


def _whip(a, b, t):
    """Both pictures side by side, with the camera swinging from one to the other."""
    width = a.shape[1]
    at = int(round(_ease(_ease(t)) * width))
    seen = np.hstack([a[:, at:], b[:, :at]])
    smear = int(width * .28 * np.sin(np.pi * t) ** 2)
    return cv2.blur(seen, (smear | 1, 1), borderType=cv2.BORDER_REFLECT_101) if smear > 1 else seen


def _scaled(image, scale):
    height, width = image.shape[:2]
    move = np.float32([[scale, 0, width / 2 * (1 - scale)], [0, scale, height / 2 * (1 - scale)]])
    return cv2.warpAffine(image, move, (width, height), flags=cv2.INTER_LINEAR, borderMode=cv2.BORDER_REFLECT_101)


def _rush(image, scale, spread):
    """Several sizes on top of each other, which smears it away from the middle."""
    total = np.zeros(image.shape, np.float32)
    for n in range(7):
        cv2.accumulate(_scaled(image, scale * (1 + spread * (n / 6 - .5))), total)
    return cv2.convertScaleAbs(total, alpha=1 / 7)


def _zoom(a, b, t):
    speed, share = .35 * np.sin(np.pi * t) ** 2, _middle(t)
    if share <= 0:
        return _rush(a, 1 + 1.8 * _ease(t), speed)
    if share >= 1:
        return _rush(b, .6 + .4 * _ease(t), speed)
    return _mix(_rush(a, 1 + 1.8 * _ease(t), speed), _rush(b, .6 + .4 * _ease(t), speed), share)


def _blur(a, b, t):
    image, height, width = _mix(a, b, _middle(t, .5)), *a.shape[:2]
    strength = width * .045 * np.sin(np.pi * t) ** 2
    if strength < .3:
        return image
    # Done small, as a wide blur takes long at full size and nobody can tell.
    small = max(1, min(8, int(strength / 3)))
    part = cv2.resize(image, (width // small, height // small), interpolation=cv2.INTER_AREA)
    part = cv2.GaussianBlur(part, (0, 0), strength / small)
    return cv2.resize(part, (width, height), interpolation=cv2.INTER_LINEAR)


def _glitch(a, b, t):
    """The splash screen's: bands jump sideways and the colours come apart, with the next picture flickering in."""
    height, width = a.shape[:2]
    rng = np.random.default_rng(int(t * 997))
    amount = np.sin(np.pi * t) ** .7
    image, other = (a, b) if rng.random() > _middle(t, .7) else (b, a)
    image = image.copy()
    for _ in range(int(3 + 14 * amount)):
        top, tall = int(rng.uniform(0, .97) * height), int(rng.uniform(.004, .07) * height)
        band = other if rng.random() < .3 * amount else image
        image[top:top + tall] = np.roll(band[top:top + tall], int(rng.normal(0, .16 * amount) * width), 1)
    apart = int(width * .022 * amount)
    image[..., 0], image[..., 2] = np.roll(image[..., 0], -apart, 1), np.roll(image[..., 2], apart, 1)
    return image


# Name => how many seconds it takes, and what draws it.
ALL = {
    "crossfade": (.6, _crossfade),
    "black": (.7, _black),
    "white": (.5, _white),
    "whip": (.4, _whip),
    "zoom": (.5, _zoom),
    "blur": (.7, _blur),
    "glitch": (.4, _glitch),
}


def half(name: str | None, before: int, after: int, fps: int) -> int:
    """How many frames each side of the join it takes. It never takes more than a third of a short scene, and none at all means a cut."""
    if name not in ALL:
        return 0
    frames = min(round(ALL[name][0] * fps / 2), before // 3, after // 3)
    return frames if frames >= 2 else 0


def frame(name: str, a: np.ndarray, b: np.ndarray, step: int, half_: int) -> np.ndarray:
    """Step 0 is the first frame that is not only the old picture. The join is at `half_`."""
    return np.ascontiguousarray(ALL[name][1](a, b, (step + .5) / (2 * half_)))
