<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Scene;

use GhostFrog\YoutubeStudio\Model\Config;
use GhostFrog\YoutubeStudio\Model\Episodes;
use GhostFrog\YoutubeStudio\Model\Rendering\Folder;
use GhostFrog\YoutubeStudio\Model\Workflow;
use GhostFrog\YoutubeStudio\Model\Writing\ClipJson;
use GhostFrog\YoutubeStudio\Model\Writing\ClipList;
use GhostFrog\YoutubeStudio\Model\Writing\ShotList;
use InvalidArgumentException;
use Magento\Framework\App\ResourceConnection;
use RuntimeException;
use ZipArchive;

/**
 * The one 3D scene of an episode. An AI makes it from a zip, outside Magento, and it comes back as a file in the episode's folder, saved there by the
 * AI or by the paste box.
 */
class Films
{
    /** Marks an episode's film among the scenes, in the place of a shot. */
    public const SHOT = 'film';
    private const FILE = 'scene.json';
    /** What is in the paste box, whether it has been used or not. */
    private const BOX = 'scene-box.txt';

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Episodes $episodes,
        private readonly Folder $folder,
        private readonly Config $config
    ) {
    }

    /** @return array{film: array, scenes: list<array>} What there is; empty before it is made. */
    public function get(array $episode): array
    {
        $film = $this->stored((int)$episode['episode_id']);
        return ['film' => $film, 'scenes' => Film::scenes($film, self::shots($episode), $episode['format'] !== Workflow::SHORT)];
    }

    /** Takes in the finished scene if a new one is in the folder. @return ?string What is wrong with it. */
    public function collect(array $episode): ?string
    {
        $id = (int)$episode['episode_id'];
        $text = $episode['status'] === Workflow::IMAGES && $episode['shot_list'] !== [] ? $this->folder->read($this->file($id)) : null;
        $film = $this->stored($id);
        if ($text === null || ($film['from'] ?? '') === sha1($text)) {
            return null;
        }
        try {
            $this->save($id, FilmJson::read($text, $film, self::shots($episode)) + ['from' => sha1($text)]);
            $this->keep($id, $text);
            return null;
        } catch (InvalidArgumentException $error) {
            return $error->getMessage();
        }
    }

    /** What is in the paste box is kept as it is. */
    public function keep(int $episodeId, string $text): void
    {
        $this->folder->write($this->file($episodeId, self::BOX), trim(str_replace("\r\n", "\n", $text)));
    }

    public function box(int $episodeId): string
    {
        return $this->folder->read($this->file($episodeId, self::BOX)) ?? (string)$this->folder->read($this->file($episodeId));
    }

    /** What was pasted goes where an AI would have saved it. */
    public function paste(int $episodeId, string $text): void
    {
        if (trim($text) === '') {
            throw new InvalidArgumentException('Paste Claude\'s answer in first.');
        }
        $this->folder->write($this->file($episodeId), $text);
        $wrong = $this->collect($this->episodes->get($episodeId));
        if ($wrong !== null) {
            throw new InvalidArgumentException($wrong);
        }
    }

    /** @return array{name: string, zip: string} */
    public function pack(int $episodeId): array
    {
        $episode = $this->episodes->get($episodeId);
        $shots = self::shots($episode);
        if ($shots === []) {
            throw new InvalidArgumentException('There are no scenes yet. Make them on the Scenes tab first.');
        }
        $all = $this->episodes->pictures($episodeId);
        $list = array_column($episode['shot_list'], null, 'id');
        $names = $pictures = [];
        foreach ($shots as $n => $shot) {
            $still = ShotList::still($list[$shot['id']], $all);
            if ($still !== null) {
                $names[$shot['id']] = sprintf('%02d.%s', $n + 1, pathinfo($still['path'], PATHINFO_EXTENSION));
                $pictures[$names[$shot['id']]] = (string)$this->folder->read($still['path']);
            }
        }
        $film = array_diff_key($this->stored($episodeId), ['from' => 1]);
        $files = FilmPack::files($episode, $this->config->prompt('film_prompt', $episode), $shots, $names, $film, 'pub/media/' . $this->file($episodeId));
        $name = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower((string)$episode['working_title'])), '-') ?: 'episode-' . $episodeId;
        return ['name' => "$name-3d.zip", 'zip' => self::zip("$name-3d", $files + $pictures)];
    }

    /** What Claude needs to plan the clips, with the pictures, as those often show something else than the words. @return array{name: string, zip: string} */
    public function packClips(int $episodeId): array
    {
        $episode = $this->episodes->get($episodeId);
        $all = $this->episodes->pictures($episodeId);
        $files = ['instructions.txt' => $this->config->prompt('clip_prompt', $episode) . "\n", 'scenes.txt' => ClipJson::scenes($episode, $all) . "\n"];
        foreach (ClipList::scenes($episode['shot_list']) as $n => $scene) {
            $still = ShotList::still($scene['shot'], $all);
            if ($still !== null) {
                $files[sprintf('scene-%02d.%s', $n + 1, pathinfo($still['path'], PATHINFO_EXTENSION))] = (string)$this->folder->read($still['path']);
            }
        }
        $name = (trim(preg_replace('/[^a-z0-9]+/', '-', strtolower((string)$episode['working_title'])), '-') ?: 'episode-' . $episodeId) . '-clips';
        return ['name' => "$name.zip", 'zip' => self::zip($name, $files)];
    }

    /** For when an episode gets other scenes. A finished scene in the folder is for the old ones, so it is put aside. */
    public function forget(int $episodeId): void
    {
        $this->resource->getConnection()->delete($this->table(), ['episode_id = ?' => $episodeId, 'shot_id = ?' => self::SHOT]);
        $this->folder->putAside($this->file($episodeId));
        $this->folder->putAside($this->file($episodeId, self::BOX));
    }

    /** Each shot with a picture, in order. @return list<array{id: string, seconds: float, said: string, picture: string, happens: string}> */
    public static function shots(array $episode): array
    {
        $shots = [];
        foreach ($episode['shot_list'] as $i => $shot) {
            if ($shot['joined'] ?? false) {
                $shots[count($shots) - 1]['said'] = trim(($shots[count($shots) - 1]['said'] ?? '') . ' ' . $shot['narration']);
            } elseif (ShotList::needsImage($shot)) {
                $shots[] = ['id' => $shot['id'], 'seconds' => round(ShotList::seconds($episode['shot_list'], $i), 1), 'said' => $shot['narration'],
                    'picture' => $shot['image_prompt'], 'happens' => $shot['moves'] ?? ''];
            }
        }
        return $shots;
    }

    /** @param array<string, string> $files */
    private static function zip(string $folder, array $files): string
    {
        $path = (string)tempnam(sys_get_temp_dir(), 'gfs');
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('The zip could not be made.');
        }
        foreach ($files as $name => $data) {
            $zip->addFromString("$folder/$name", $data);
        }
        $zip->close();
        $data = (string)file_get_contents($path);
        unlink($path);
        return $data;
    }

    private function file(int $episodeId, string $name = self::FILE): string
    {
        return Folder::ROOT . "/episodes/$episodeId/$name";
    }

    private function stored(int $episodeId): array
    {
        $db = $this->resource->getConnection();
        return (array)json_decode((string)$db->fetchOne($db->select()->from($this->table(), 'scene')->where('episode_id = ?', $episodeId)->where('shot_id = ?', self::SHOT)), true);
    }

    private function save(int $episodeId, array $film): void
    {
        $db = $this->resource->getConnection();
        $data = ['scene' => json_encode($film, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), 'talk' => '[]', 'updated_at' => gmdate('Y-m-d H:i:s')];
        if ($db->update($this->table(), $data, ['episode_id = ?' => $episodeId, 'shot_id = ?' => self::SHOT]) === 0) {
            $db->insert($this->table(), $data + ['name' => 'Episode ' . $episodeId, 'episode_id' => $episodeId, 'shot_id' => self::SHOT]);
        }
    }

    private function table(): string
    {
        return $this->resource->getTableName(Scenes::TABLE);
    }
}
