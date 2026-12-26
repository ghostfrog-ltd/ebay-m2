<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Setup\Patch\Data;

use GhostFrog\YoutubeStudio\Model\Episodes;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/** What was wanted from an episode and its style had boxes of their own. They are now part of what it is about. */
class OneTopicBox implements DataPatchInterface
{
    public function __construct(private readonly ModuleDataSetupInterface $setup)
    {
    }

    public function apply(): self
    {
        $db = $this->setup->getConnection();
        $table = $this->setup->getTable(Episodes::TABLE);
        foreach ($db->fetchAll($db->select()->from($table, ['episode_id', 'topic', 'angle', 'style_words'])) as $row) {
            $style = trim((string)$row['style_words']);
            $topic = implode("\n\n", array_filter([trim((string)$row['topic']), trim((string)$row['angle']), $style === '' ? '' : 'Style: ' . $style]));
            // The style stays for the pictures already planned with it.
            $db->update($table, ['topic' => $topic, 'angle' => null], ['episode_id = ?' => $row['episode_id']]);
        }
        return $this;
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }
}
