<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Rendering;

use GhostFrog\YoutubeStudio\Model\Writing\Assets;
use GhostFrog\YoutubeStudio\Model\Writing\ClipList;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\UrlInterface;
use RuntimeException;

/**
 * The folder shared with the renderer, pub/media/ghostfrog_youtube. Magento runs in a container and the renderer on
 * the Mac; media is the one folder both see at once. A job is a JSON file in jobs/, answered by a status file.
 */
class Folder
{
    public const ROOT = 'ghostfrog_youtube';
    private const PICTURES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

    public function __construct(private readonly Filesystem $filesystem, private readonly UrlInterface $url)
    {
    }

    public function queue(int $jobId, array $job): void
    {
        $media = $this->media();
        $media->create(self::ROOT . '/episodes/' . $job['episode_id']);
        $media->create(self::ROOT . '/music');
        $file = self::ROOT . "/jobs/$jobId.json";
        // Written under another name first, so the renderer never reads half a file.
        $media->writeFile($file . '.part', json_encode($job, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        $media->renameFile($file . '.part', $file);
    }

    public function cancel(int $jobId): void
    {
        $media = $this->media();
        $media->delete(self::ROOT . "/jobs/$jobId.json");
        // The renderer looks for this while it works.
        $media->writeFile(self::ROOT . "/jobs/$jobId.cancel", '');
    }

    public function status(int $jobId): ?array
    {
        return $this->json(self::ROOT . "/jobs/$jobId.status.json");
    }

    /** Whether a job is still to be picked up, for the first time or again after the renderer was stopped. */
    public function waiting(int $jobId): bool
    {
        return $this->media()->isFile(self::ROOT . "/jobs/$jobId.json");
    }

    /** What the renderer last said about itself, with how long ago in seconds. */
    public function renderer(): ?array
    {
        $file = $this->json(self::ROOT . '/renderer.json');
        return $file === null ? null : ['age' => max(0, time() - (int)($file['seen_at'] ?? 0))] + $file;
    }

    /** What to paste into Terminal to start the renderer. It leaves its place on the Mac here, as the container cannot know it. */
    public function startCommand(): string
    {
        $file = self::ROOT . '/start.txt';
        return $this->media()->isFile($file) ? trim($this->media()->readFile($file))
            : 'app/code/GhostFrog/YoutubeStudio/renderer/run watch';
    }

    /** About how many minutes the Mac needs for a stage of these clips, from how long it took lately, or null before it ever has. */
    public function minutes(string $stage, array $clips): ?int
    {
        $paces = $this->json(self::ROOT . '/movement.json') ?? [];
        if ($stage === ClipList::WHOLE) {
            $seconds = 0.0;
            foreach ($clips as $clip) {
                foreach (ClipList::ahead($clip) as $next) {
                    if (!is_numeric($paces[$next] ?? null)) {
                        return null;
                    }
                    $seconds += $paces[$next] * ($next === ClipList::STARTS ? 1 : $clip['seconds']);
                }
            }
            return max(1, (int)round($seconds / 60));
        }
        $pace = $paces[$stage] ?? null;
        $work = $stage === ClipList::STARTS ? count($clips) : array_sum(array_column($clips, 'seconds'));
        return is_numeric($pace) ? max(1, (int)round($pace * $work / 60)) : null;
    }

    /** A style's sample clip with what the renderer says about it, or null when it is not made yet. */
    public function sample(string $style): ?array
    {
        $path = self::ROOT . "/styles/$style.mp4";
        return $this->media()->isFile($path) ? ['path' => $path] + ($this->json(self::ROOT . "/styles/$style.json") ?? []) : null;
    }

    /** Checks a path the renderer sent back: inside this episode's folder and really there. */
    public function accept(int $episodeId, string $path): string
    {
        $path = self::ROOT . '/' . ltrim($path, '/');
        if (!self::inside($path, $episodeId) || !$this->media()->isFile($path)) {
            throw new RuntimeException('The renderer named a file that is not there: ' . $path);
        }
        return $path;
    }

    public static function inside(string $path, int $episodeId): bool
    {
        return str_starts_with($path, self::ROOT . "/episodes/$episodeId/") && !str_contains($path, '..')
            && preg_match('~^[\w./-]+$~', $path) === 1;
    }

    /** A picture as a small JPEG, big enough to see what is in it. */
    public function small(string $path, int $longest = 720): string
    {
        $image = @imagecreatefromstring($this->media()->readFile($path));
        if ($image === false) {
            throw new RuntimeException('A picture could not be read: ' . basename($path));
        }
        $share = min(1, $longest / max(imagesx($image), imagesy($image)));
        $image = imagescale($image, (int)round(imagesx($image) * $share), (int)round(imagesy($image) * $share), IMG_BICUBIC);
        ob_start();
        imagejpeg($image, null, 82);
        return (string)ob_get_clean();
    }

    /** Stores your own picture or clip for a shot. */
    public function upload(int $episodeId, string $shotId, array $file): string
    {
        $this->arrived($file);
        $asset = Assets::isKey($shotId);
        if (!$asset && !preg_match('/^s\d{2,3}[a-z]?$/', $shotId)) {
            throw new RuntimeException('That shot does not exist.');
        }
        if (!$asset && self::isVideo($file['tmp_name'])) {
            return $this->clip("episodes/$episodeId/own", $file, $shotId);
        }
        $type = (string)(@getimagesize($file['tmp_name'])['mime'] ?? '');
        if (!isset(self::PICTURES[$type])) {
            throw new RuntimeException($asset ? 'Use a PNG, JPEG or WebP picture.' : 'Use a PNG, JPEG or WebP picture, or an MP4 or MOV clip.');
        }
        $path = sprintf('%s/episodes/%d/own/%s-%s.%s', self::ROOT, $episodeId, $shotId, self::unique(), self::PICTURES[$type]);
        $this->media()->writeFile($path, (string)file_get_contents($file['tmp_name']));
        return $path;
    }

    /** Stores a video clip under its own name, so it never replaces an earlier one. */
    public function clip(string $folder, array $file, string $name = 'clip'): string
    {
        $this->arrived($file);
        if (!self::isVideo($file['tmp_name'])) {
            throw new RuntimeException('That is not an MP4 or MOV video.');
        }
        $path = self::ROOT . "/$folder/$name-" . self::unique() . '.mp4';
        $this->media()->writeFile($path, (string)file_get_contents($file['tmp_name']));
        return $path;
    }

    private function arrived(array $file): void
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$file['tmp_name'])) {
            throw new RuntimeException('The file did not arrive. It may be too big.');
        }
    }

    /** Every MP4 and MOV names its type in bytes 4 to 8. */
    private static function isVideo(string $file): bool
    {
        return file_get_contents($file, false, null, 4, 4) === 'ftyp';
    }

    private static function unique(): string
    {
        return gmdate('Ymd-His') . '-' . bin2hex(random_bytes(2));
    }

    public function deleteClips(int $sceneId): void
    {
        $this->media()->delete(self::ROOT . "/scenes/$sceneId");
    }

    /** Everything made for an episode. */
    public function deleteEpisode(int $episodeId): void
    {
        $this->media()->delete(self::ROOT . "/episodes/$episodeId");
    }

    /** A file in the folder, or null when it is not there. */
    public function read(string $path): ?string
    {
        return $this->has($path) ? $this->media()->readFile($path) : null;
    }

    public function write(string $path, string $text): void
    {
        $this->media()->writeFile($path, $text);
    }

    /** Keeps a file under another name, where nothing looks for it. */
    public function putAside(string $path): void
    {
        if ($this->has($path)) {
            $this->media()->renameFile($path, preg_replace('/(\.\w+)$/', '-old-' . self::unique() . '$1', $path));
        }
    }

    public function has(?string $path): bool
    {
        return $path !== null && $path !== '' && $this->media()->isFile($path);
    }

    public function url(string $path): string
    {
        $stat = $this->has($path) ? $this->media()->stat($path) : [];
        // Music keeps the name it came with, spaces and all.
        return $this->url->getBaseUrl(['_type' => UrlInterface::URL_TYPE_MEDIA]) . implode('/', array_map('rawurlencode', explode('/', $path))) . '?v=' . ($stat['mtime'] ?? 0);
    }

    /** The picture and the voices of a video, made apart for the mixer, or null when they are not there. */
    public function sheet(int $episodeId): ?array
    {
        $folder = self::ROOT . "/episodes/$episodeId/render/";
        $files = ['picture' => $folder . 'picture.mp4', 'voices' => $folder . 'voices.flac', 'echo' => $folder . 'echo.wav'];
        $sheet = $this->json($folder . 'sheet.json');
        return $sheet === null || array_filter($files, fn(string $file): bool => !$this->has($file)) !== [] ? null : $sheet + ['files' => $files];
    }

    /** Asks the renderer for somebody's lines in another voice. Only what was asked last for each person is wanted. */
    public function ask(string $for, array $ask): void
    {
        $file = self::ROOT . "/asks/$for.json";
        $media = $this->media();
        if (($this->json($file)['name'] ?? '') !== $ask['name']) {
            $media->writeFile($file . '.part', json_encode($ask, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            $media->renameFile($file . '.part', $file);
        }
    }

    /** Those lines, once they are recorded. @return array{url?: string, lines?: array, says?: string}|null */
    public function take(int $episodeId, string $name): ?array
    {
        $file = self::ROOT . "/episodes/$episodeId/render/said/$name";
        $made = $this->json($file . '.json');
        if (isset($made['error'])) {
            // Said once, then forgotten, so asking again tries again.
            $this->media()->delete($file . '.json');
            return ['says' => 'The new voice could not be recorded: ' . $made['error']];
        }
        return $made === null ? null : ['url' => $this->url($file . '.flac'), 'lines' => $made['lines']];
    }

    /** Whether the renderer is in the middle of a job. */
    public function busy(): bool
    {
        $media = $this->media();
        return $media->isDirectory(self::ROOT . '/jobs') && preg_grep('/\.running\.json$/', $media->read(self::ROOT . '/jobs')) !== [];
    }

    /** @return array<string, string> Samples of voices, as voice-depth => URL, and the echo to play them with. */
    public function tryouts(): array
    {
        $media = $this->media();
        $folder = self::ROOT . '/voices';
        $found = [];
        foreach ($media->isDirectory($folder) ? $media->read($folder) : [] as $path) {
            if (preg_match('~/([ab][fm]_[a-z]+-\d+|echo)\.(?:mp3|wav)$~', $path, $match) === 1) {
                $found[$match[1]] = $this->url($path);
            }
        }
        return $found;
    }

    /** @return string[] Music file names. */
    public function music(): array
    {
        $media = $this->media();
        $folder = self::ROOT . '/music';
        return $media->isDirectory($folder) ? array_values(array_filter(array_map('basename', $media->read($folder)),
            static fn(string $name): bool => preg_match('/\.(mp3|m4a|wav|flac|ogg)$/i', $name) === 1)) : [];
    }

    private function json(string $path): ?array
    {
        $media = $this->media();
        $data = $media->isFile($path) ? json_decode($media->readFile($path), true) : null;
        return is_array($data) ? $data : null;
    }

    private function media(): WriteInterface
    {
        return $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
    }
}
