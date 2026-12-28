"""How every piece of a video is written, so that the pieces can be joined without making them again."""
import subprocess
from pathlib import Path

from .style import FPS


def writer(path: Path, width: int, height: int) -> subprocess.Popen:
    return subprocess.Popen(
        ["ffmpeg", "-y", "-v", "error", "-f", "rawvideo", "-pix_fmt", "rgba", "-s", f"{width}x{height}", "-r", str(FPS),
         "-i", "-", "-an", "-c:v", "libx264", "-preset", "veryfast", "-crf", "19", "-maxrate", "14M", "-bufsize", "28M",
         "-pix_fmt", "yuv420p",
         "-colorspace", "bt709", "-color_primaries", "bt709", "-color_trc", "bt709",
         "-vf", "scale=out_color_matrix=bt709:out_range=tv", "-g", str(FPS * 2), "-threads", "2", str(path)],
        stdin=subprocess.PIPE, stderr=subprocess.PIPE)
