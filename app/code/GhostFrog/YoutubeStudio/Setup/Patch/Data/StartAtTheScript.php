<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Setup\Patch\Data;

use GhostFrog\YoutubeStudio\Model\Episodes;
use GhostFrog\YoutubeStudio\Model\Workflow;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/** A topic is no longer approved for the API to write from. The script is pasted in, so an episode waits for that. */
class StartAtTheScript implements DataPatchInterface
{
    public function __construct(private readonly ModuleDataSetupInterface $setup)
    {
    }

    public function apply(): self
    {
        $this->setup->getConnection()->update($this->setup->getTable(Episodes::TABLE), ['status' => Workflow::SCRIPT, 'pictures' => Workflow::OWN], ['status = ?' => Workflow::TOPIC]);
        return $this;
    }

    public static function getDependencies(): array
    {
        return [OneTopicBox::class];
    }

    public function getAliases(): array
    {
        return [];
    }
}
