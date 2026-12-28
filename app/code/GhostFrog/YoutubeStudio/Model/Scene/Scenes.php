<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Scene;

use GhostFrog\YoutubeStudio\Model\Episodes;
use GhostFrog\YoutubeStudio\Model\Rendering\Folder;
use InvalidArgumentException;
use Magento\Framework\App\ResourceConnection;

/** Reads and changes 3D scenes, what was said about them, and their clips. */
class Scenes
{
    public const TABLE = 'ghostfrog_yt_scene';
    private const MOST_TALK = 60;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Folder $folder,
        private readonly Episodes $episodes
    ) {
    }

    /** A scene for Claude to make from these words. */
    public function create(string $words, float $seconds = 5, bool $wide = false): int
    {
        $words = mb_substr(trim($words), 0, 4000);
        if ($words === '') {
            throw new InvalidArgumentException('Say what happens in the scene.');
        }
        $db = $this->resource->getConnection();
        $db->insert($this->table(), self::row(['name' => mb_strimwidth($words, 0, 80, '...'), 'scene' => Spec::start($seconds, $wide),
            'talk' => [['who' => 'you', 'text' => $words]]]));
        return (int)$db->lastInsertId($this->table());
    }

    /** @return array The scene, with its lists decoded. */
    public function get(int $id): array
    {
        $db = $this->resource->getConnection();
        $row = $db->fetchRow($db->select()->from($this->table())->where('scene_id = ?', $id));
        if (!$row) {
            throw new InvalidArgumentException('That scene does not exist.');
        }
        $row['scene'] = Spec::clean((array)json_decode((string)$row['scene'], true));
        $row['talk'] = (array)json_decode((string)$row['talk'], true);
        return $row;
    }

    /** @return list<array> Last changed first. */
    public function all(): array
    {
        $db = $this->resource->getConnection();
        return $db->fetchAll($db->select()->from(['s' => $this->table()], ['scene_id', 'name', 'clip_path', 'clip_at', 'updated_at'])
            ->where('s.episode_id IS NULL')
            ->order(['s.updated_at DESC', 's.scene_id DESC']));
    }

    /** @return int[] The scenes made for an episode. */
    public function of(int $episodeId): array
    {
        $db = $this->resource->getConnection();
        return array_map('intval', $db->fetchCol($db->select()->from($this->table(), ['scene_id'])->where('episode_id = ?', $episodeId)));
    }

    public function change(int $id, array $data): void
    {
        $this->resource->getConnection()->update($this->table(), self::row($data) + ['updated_at' => gmdate('Y-m-d H:i:s')],
            ['scene_id = ?' => $id]);
    }

    /** Keeps an exported clip. Earlier ones stay. @return string Its path. */
    public function clip(int $id, array $file): string
    {
        $this->get($id);
        $path = $this->folder->clip("scenes/$id", $file);
        $this->resource->getConnection()->update($this->table(), ['clip_path' => $path, 'clip_at' => gmdate('Y-m-d H:i:s')], ['scene_id = ?' => $id]);
        return $path;
    }

    /** Removes a scene with its clips, unless a shot is using one. */
    public function delete(int $id): void
    {
        $this->get($id);
        if ($this->episodes->uses(Folder::ROOT . "/scenes/$id/")) {
            throw new InvalidArgumentException('An episode is using a clip of this scene, so it was not deleted.');
        }
        $this->resource->getConnection()->delete($this->table(), ['scene_id = ?' => $id]);
        $this->folder->deleteClips($id);
    }

    /** Whether the last thing said was a request Claude has not answered. */
    public static function waiting(array $talk): bool
    {
        return (end($talk)['who'] ?? '') === 'you';
    }

    private static function row(array $data): array
    {
        if (isset($data['name'])) {
            $data['name'] = mb_substr(trim($data['name']), 0, 255);
        }
        if (isset($data['talk'])) {
            $data['talk'] = array_slice($data['talk'], -self::MOST_TALK);
        }
        return array_map(static fn(mixed $value): mixed => is_array($value) ? json_encode($value,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) : $value, $data);
    }

    private function table(): string
    {
        return $this->resource->getTableName(self::TABLE);
    }
}
