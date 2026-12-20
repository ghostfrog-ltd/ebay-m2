"""The style kit: colours, fonts, sizes and where things may go on screen."""
from dataclasses import dataclass
from functools import lru_cache

import skia

FPS = 30


@dataclass(frozen=True)
class Look:
    paper: tuple
    ink: tuple
    accent: tuple
    second: tuple
    faint: tuple
    card: tuple
    on_accent: tuple
    grain: int
    film: bool             # Grain that moves like old film, rather than sitting still like paper.
    vignette: float
    grid: bool
    heading: tuple
    body: tuple


SANS = ("Avenir Next", "Avenir", "Helvetica Neue", "Arial")
SERIF = ("Baskerville", "Georgia", "Times New Roman")
MARKER = ("Marker Felt", "Chalkboard SE", *SANS)
CHALK = ("Chalkboard SE", "Chalkboard", *SANS)
COMIC = ("Futura", "Avenir Next Condensed", *SANS)
ROUND = ("Arial Rounded MT Bold", *SANS)

# The colours and fonts of each style. What it is and how its pictures are drawn is in styles.json.
LOOKS = {
    "stickmen": Look((253, 252, 248), (36, 38, 46), (232, 86, 62), (46, 124, 190), (226, 230, 234), (255, 255, 255),
                     (255, 255, 255), 2, False, .08, False, CHALK, CHALK),
    "whiteboard": Look((248, 250, 251), (30, 34, 44), (208, 44, 52), (28, 98, 180), (228, 233, 237), (255, 255, 255),
                       (255, 255, 255), 1, False, .12, False, MARKER, MARKER),
    "explainer": Look((250, 244, 232), (38, 42, 56), (226, 98, 40), (30, 118, 134), (228, 216, 194), (255, 252, 245),
                      (255, 255, 255), 5, False, .16, False, SANS, SANS),
    "blueprint": Look((17, 45, 78), (232, 241, 250), (255, 190, 50), (120, 200, 235), (38, 72, 112), (26, 60, 98),
                      (24, 30, 44), 4, False, .30, True, SANS, SANS),
    "sepia": Look((230, 213, 182), (58, 40, 27), (148, 50, 30), (110, 88, 58), (208, 188, 152), (240, 227, 200),
                  (250, 240, 220), 9, True, .48, False, SERIF, SERIF),
    "manga": Look((251, 251, 249), (18, 18, 20), (206, 32, 42), (96, 98, 106), (222, 223, 226), (255, 255, 255),
                  (255, 255, 255), 3, False, .10, False, COMIC, COMIC),
    "storybook": Look((249, 242, 229), (66, 60, 70), (200, 108, 92), (96, 138, 130), (235, 222, 202), (255, 251, 243),
                      (255, 252, 246), 7, False, .14, False, SERIF, SERIF),
    "cartoon3d": Look((226, 241, 252), (34, 44, 74), (250, 116, 54), (48, 142, 226), (203, 226, 244), (255, 255, 255),
                      (255, 255, 255), 1, False, .14, False, ROUND, ROUND),
    "realistic": Look((22, 25, 30), (240, 240, 237), (232, 178, 64), (138, 164, 184), (42, 47, 55), (36, 41, 48),
                      (22, 22, 24), 3, True, .34, False, SANS, SANS),
}


@dataclass(frozen=True)
class Frame:
    """Picture size and safe areas. Shorts keep clear of YouTube's buttons on the right and the title below."""
    width: int
    height: int
    upright: bool
    captions: bool

    @property
    def unit(self) -> float:
        """One hundredth of the short side, so everything scales together."""
        return min(self.width, self.height) / 100

    @property
    def area(self) -> tuple:
        """Where a shot may put what must be seen: left, top, right, bottom."""
        w, h = self.width, self.height
        if self.upright:
            return (w * .07, h * .10, w * .93, h * (.66 if self.captions else .76))
        return (w * .08, h * .09, w * .92, h * (.79 if self.captions else .91))

    @property
    def caption_y(self) -> float:
        return self.height * (.735 if self.upright else .895)


def frame(format_: str, captions: bool) -> Frame:
    return Frame(1080, 1920, True, captions) if format_ == "short" else Frame(1920, 1080, False, captions)


@lru_cache(maxsize=None)
def typeface(families: tuple, bold: bool) -> skia.Typeface:
    style = skia.FontStyle.Bold() if bold else skia.FontStyle(skia.FontStyle.kMedium_Weight,
                                                              skia.FontStyle.kNormal_Width,
                                                              skia.FontStyle.kUpright_Slant)
    manager = skia.FontMgr()
    for family in families:
        face = manager.matchFamilyStyle(family, style)
        if face is not None and face.getFamilyName() == family:
            return face
    return skia.Typeface.MakeDefault()


def font(families: tuple, size: float, bold: bool = False) -> skia.Font:
    result = skia.Font(typeface(families, bold), size)
    result.setSubpixel(True)
    result.setEdging(skia.Font.Edging.kAntiAlias)
    return result


def colour(rgb: tuple, alpha: float = 1.0) -> int:
    return skia.Color(*rgb, int(round(255 * max(0.0, min(1.0, alpha)))))
