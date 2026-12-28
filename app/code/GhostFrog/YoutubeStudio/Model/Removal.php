<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model;

use GhostFrog\YoutubeStudio\Model\Rendering\Folder;
use GhostFrog\YoutubeStudio\Model\Rendering\Jobs;
use GhostFrog\YoutubeStudio\Model\Scene\Scenes;
use InvalidArgumentException;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\FileSystemException;
use RuntimeException;
use Throwable;

/** Deletes an episode for good, with everything made for it. Only one that was never on YouTube. */
class Removal
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Episodes $episodes,
        private readonly Jobs $jobs,
        private readonly Scenes $scenes,
        private readonly Folder $folder
    ) {
    }

    /** One opened again after publishing keeps its link, so it still counts as published. */
    public static function allowed(array $episode): bool
    {
        return !in_array($episode['status'], [Workflow::PUBLISHED, Workflow::REVIEWED], true)
            && ($episode['published_url'] ?? null) === null && ($episode['published_at'] ?? null) === null;
    }

    /** @return string The title it had. */
    public function remove(int $id): string
    {
        $episode = $this->episodes->get($id);
        if (!self::allowed($episode)) {
            throw new InvalidArgumentException('That episode has been published, so it was not deleted.');
        }
        $this->jobs->cancel($id);
        $scenes = $this->scenes->of($id);
        $db = $this->resource->getConnection();
        $db->beginTransaction();
        try {
            // Its pictures, jobs and review go with it.
            $this->episodes->delete($id);
            if ($this->episodes->uses(Folder::ROOT . "/episodes/$id/")) {
                throw new InvalidArgumentException('Another episode is using its pictures, so it was not deleted.');
            }
            $db->commit();
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }
        try {
            foreach ($scenes as $scene) {
                // One whose clip another episode shows stays, among the scenes that belong to none.
                if (!$this->episodes->uses(Folder::ROOT . "/scenes/$scene/")) {
                    $this->scenes->delete($scene);
                }
            }
            $this->folder->deleteEpisode($id);
        } catch (FileSystemException $error) {
            throw new RuntimeException('The episode is deleted, but some of its files are still there: ' . $error->getMessage());
        }
        return (string)$episode['working_title'];
    }
}
