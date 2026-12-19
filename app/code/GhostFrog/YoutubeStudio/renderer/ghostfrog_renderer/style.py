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

LOOKS = {
    "explainer": Look((250, 244, 232), (38, 42, 56), (226, 98, 40), (30, 118, 134), (228, 216, 194), (255, 252, 245),
                      (255, 255, 255), 5, False, .16, False, SANS, SANS),
    "blueprint": Look((17, 45, 78), (232, 241, 250), (255, 190, 50), (120, 200, 235), (38, 72, 112), (26, 60, 98),
                      (24, 30, 44), 4, False, .30, True, SANS, SANS),
    "sepia": Look((230, 213, 182), (58, 40, 27), (148, 50, 30), (110, 88, 58), (208, 188, 152), (240, 227, 200),
                  (250, 240, 220), 9, True, .48, False, SERIF, SERIF),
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
