<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Model\Scene;

use GhostFrog\Youtube\Model\Claude\Client;
use InvalidArgumentException;
use Magento\Framework\Lock\LockManagerInterface;
use RuntimeException;

/** Makes and changes a 3D scene from what a person says. */
class Director
{
    private const MATCHED = 40;
    private const LOCK = 'ghostfrog_youtubestudio_scene_';

    public function __construct(
        private readonly Scenes $scenes,
        private readonly Client $claude,
        private readonly LockManagerInterface $lock
    ) {
    }

    /**
     * @param string $words What to make or change. Empty carries on with what was asked last and not yet answered.
     * @return array The scene as it is now, as Scenes::get gives it.
     */
    public function tell(int $id, string $words): array
    {
        $words = mb_substr(trim($words), 0, 4000);
        // One at a time, so two clicks are not paid for twice.
        if (!$this->lock->lock(self::LOCK . $id, 0)) {
            throw new RuntimeException('Claude is still working on this scene. Give it a moment, then refresh the page.');
        }
        try {
            $row = $this->scenes->get($id);
            $talk = $row['talk'];
            if ($words !== '') {
                // An unanswered request that is asked again, or put another way, is replaced.
                if (Scenes::waiting($talk)) {
                    array_pop($talk);
                }
                $talk[] = ['who' => 'you', 'text' => $words];
                $this->scenes->change($id, ['talk' => $talk]);
            }
            if (!Scenes::waiting($talk)) {
                throw new InvalidArgumentException('Say what should happen, or what to change.');
            }
            $first = array_filter($talk, static fn(array $line): bool => $line['who'] === 'claude') === [];
            $others = $first ? $this->scenes->others($row, self::MATCHED) : [];
            $answer = $this->claude->ask('scene', Prompt::SYSTEM, Prompt::question($row['scene'], $talk, array_slice($others, 0, 3)), Prompt::schema())['answer'];
            // Later on the director may ask for another look, so only a new scene is made to match.
            $scene = Spec::match(Spec::clean(['wide' => $row['scene']['wide']] + (array)($answer['scene'] ?? [])), $others);
            $talk[] = ['who' => 'claude', 'text' => trim((string)($answer['note'] ?? '')) ?: 'Done.'];
            $this->scenes->change($id, ['scene' => $scene, 'talk' => $talk]
                + ($first && trim((string)($answer['name'] ?? '')) !== '' ? ['name' => (string)$answer['name']] : []));
            return $this->scenes->get($id);
        } finally {
            $this->lock->unlock(self::LOCK . $id);
        }
    }
}
