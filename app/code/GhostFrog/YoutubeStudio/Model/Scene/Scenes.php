<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Scene;

use GhostFrog\YoutubeStudio\Model\Episodes;
use GhostFrog\YoutubeStudio\Model\Rendering\Folder;
use GhostFrog\YoutubeStudio\Model\Workflow;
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

    /** A scene for Claude to make from these words, on its own or for a shot of an episode. */
    public function create(string $words, float $seconds = 5, bool $wide = false, ?int $episodeId = null, ?string $shotId = null): int
    {
        $words = mb_substr(trim($words), 0, 4000);
        if ($words === '') {
            throw new InvalidArgumentException('Say what happens in the scene.');
        }
        $db = $this->resource->getConnection();
        $db->insert($this->table(), self::row(['name' => mb_strimwidth($words, 0, 80, '...'), 'scene' => Spec::start($seconds, $wide),
            'talk' => [['who' => 'you', 'text' => $words]]]) + ['episode_id' => $episodeId, 'shot_id' => $shotId]);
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
        return $db->fetchAll($db->select()->from(['s' => $this->table()], ['scene_id', 'name', 'clip_path', 'clip_at', 'updated_at', 'shot_id', 'episode_id'])
            ->joinLeft(['e' => $this->resource->getTableName(Episodes::TABLE)], 'e.episode_id = s.episode_id', ['episode' => 'working_title'])
            ->order(['s.updated_at DESC', 's.scene_id DESC']));
    }

    /** @return array<string, int> Shot ID => the newest scene made for it. */
    public function forEpisode(int $episodeId): array
    {
        $db = $this->resource->getConnection();
        return array_map('intval', $db->fetchPairs($db->select()->from($this->table(), ['shot_id', 'scene_id'])
            ->where('episode_id = ?', $episodeId)->where('shot_id IS NOT NULL')->order('scene_id ASC')));
    }

    /** Finished scenes of the same episode, oldest first, for new ones to match. @return list<array> */
    public function others(array $row, int $most): array
    {
        if ($row['episode_id'] === null) {
            return [];
        }
        $db = $this->resource->getConnection();
        $rows = $db->fetchAll($db->select()->from($this->table(), ['scene', 'talk'])->where('episode_id = ?', $row['episode_id'])
            ->where('scene_id != ?', $row['scene_id'])->order('scene_id ASC'));
        $made = array_filter($rows, static fn(array $other): bool => str_contains((string)$other['talk'], '"who":"claude"'));
        return array_slice(array_map(static fn(array $other): array => Spec::clean((array)json_decode((string)$other['scene'], true)), array_values($made)), 0, $most);
    }

    public function change(int $id, array $data): void
    {
        $this->resource->getConnection()->update($this->table(), self::row($data) + ['updated_at' => gmdate('Y-m-d H:i:s')],
            ['scene_id = ?' => $id]);
    }

    /**
     * Keeps an exported clip, and uses it for the scene's shot while that episode is at its pictures. Earlier clips stay.
     *
     * @return array{path: string, used: bool}
     */
    public function clip(int $id, array $file): array
    {
        $row = $this->get($id);
        $path = $this->folder->clip("scenes/$id", $file);
        $this->resource->getConnection()->update($this->table(), ['clip_path' => $path, 'clip_at' => gmdate('Y-m-d H:i:s')], ['scene_id = ?' => $id]);
        $used = false;
        if ($row['episode_id'] !== null && $row['shot_id'] !== null) {
            $episode = $this->episodes->get((int)$row['episode_id']);
            $used = $episode['status'] === Workflow::IMAGES && in_array($row['shot_id'], array_column($episode['shot_list'], 'id'), true);
            if ($used) {
                $this->episodes->addPicture((int)$row['episode_id'], $row['shot_id'], $path, null, Episodes::CLIP);
            }
        }
        return ['path' => $path, 'used' => $used];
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
