<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Setup\Patch\Data;

use GhostFrog\Youtube\Model\Tables;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/** The areas searched for popular videos: a YouTube category, or any when null, and what to search it for. */
class AddAreas implements DataPatchInterface
{
    /** History has no category of its own, so it goes first: a video stays in the first area that finds it. */
    private const AREAS = [
        ['History', null, 'history', 'How people lived, and what happened and why.'],
        ['Science and tech', 28, 'why|how', 'Science, nature, engineering and everyday technology explained.'],
        ['Education', 27, 'why|how', 'Anything explained well, from animals to money.'],
        ['How-to', 26, 'why|how', 'Making, fixing and doing things around the home.'],
        ['Cars and bikes', 2, 'why|how', 'How vehicles work, how they are made and how to look after them.'],
        ['Gaming', 20, 'why|how', 'Games, how they were made and the stories behind them.'],
    ];

    public function __construct(private readonly ModuleDataSetupInterface $setup)
    {
    }

    public function apply(): self
    {
        $db = $this->setup->getConnection();
        $db->insertOnDuplicate($this->setup->getTable(Tables::NICHE), array_map(static fn(array $area): array =>
            ['name' => $area[0], 'category_id' => $area[1], 'seed_queries' => json_encode([$area[2]]),
                'brief' => $area[3], 'active' => 1], self::AREAS), ['category_id', 'seed_queries', 'brief']);
        // The old default, saved with the rest of the settings. Big channels say little about a topic.
        $db->delete($this->setup->getTable('core_config_data'),
            ['path = ?' => 'ghostfrog_youtube/collect/max_subscribers', 'value = ?' => '1000000']);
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
