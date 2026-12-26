<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Scene;

use GhostFrog\YoutubeStudio\Model\Rendering\Folder;
use InvalidArgumentException;
use Magento\Framework\App\ResourceConnection;

/** Reads and changes 3D scenes and their clips. */
class Scenes
{
    public const TABLE = 'ghostfrog_yt_scene';

    public function __construct(private readonly ResourceConnection $resource, private readonly Folder $folder)
    {
    }

    public function create(string $name): int
    {
        $db = $this->resource->getConnection();
        $db->insert($this->table(), ['name' => self::name($name), 'scene' => self::json(Spec::start())]);
        return (int)$db->lastInsertId($this->table());
    }

    /** @return array The scene, with its list decoded. */
    public function get(int $id): array
    {
        $db = $this->resource->getConnection();
        $row = $db->fetchRow($db->select()->from($this->table())->where('scene_id = ?', $id));
        if (!$row) {
            throw new InvalidArgumentException('That scene does not exist.');
        }
        $row['scene'] = Spec::clean((array)json_decode((string)$row['scene'], true));
        return $row;
    }

    /** @return list<array> Last changed first. */
    public function all(): array
    {
        $db = $this->resource->getConnection();
        return $db->fetchAll($db->select()->from($this->table(), ['scene_id', 'name', 'clip_path', 'clip_at', 'updated_at'])
            ->order(['updated_at DESC', 'scene_id DESC']));
    }

    public function save(int $id, string $name, array $scene): void
    {
        $this->get($id);
        $this->update($id, ['name' => self::name($name), 'scene' => self::json(Spec::clean($scene)),
            'updated_at' => gmdate('Y-m-d H:i:s')]);
    }

    /** Keeps an exported clip. Earlier ones stay in the scene's folder. @return string Its path. */
    public function clip(int $id, array $file): string
    {
        $this->get($id);
        $path = $this->folder->clip($id, $file);
        $this->update($id, ['clip_path' => $path, 'clip_at' => gmdate('Y-m-d H:i:s')]);
        return $path;
    }

    /** Removes a scene with all its clips. */
    public function delete(int $id): void
    {
        $this->get($id);
        $this->resource->getConnection()->delete($this->table(), ['scene_id = ?' => $id]);
        $this->folder->deleteClips($id);
    }

    private function update(int $id, array $data): void
    {
        $this->resource->getConnection()->update($this->table(), $data, ['scene_id = ?' => $id]);
    }

    private static function name(string $name): string
    {
        $name = mb_substr(trim($name), 0, 255);
        return $name !== '' ? $name : throw new InvalidArgumentException('Give the scene a name.');
    }

    private static function json(array $scene): string
    {
        return json_encode($scene, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function table(): string
    {
        return $this->resource->getTableName(self::TABLE);
    }
}
