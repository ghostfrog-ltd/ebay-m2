<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Setup\Patch\Data;

use GhostFrog\Youtube\Model\Tables;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/** The areas are YouTube's own video categories, all it lets a search use, so nothing popular is left out by choice. */
class AddCategories implements DataPatchInterface
{
    private const EDUCATION = 27;
    /** YouTube's ID => its name. New ones are searched in this order. */
    private const CATEGORIES = [
        28 => 'Science & Technology', self::EDUCATION => 'Education', 26 => 'Howto & Style', 2 => 'Autos & Vehicles',
        20 => 'Gaming', 24 => 'Entertainment', 22 => 'People & Blogs', 25 => 'News & Politics', 17 => 'Sports',
        15 => 'Pets & Animals', 19 => 'Travel & Events', 23 => 'Comedy', 1 => 'Film & Animation', 10 => 'Music',
    ];

    public function __construct(private readonly ModuleDataSetupInterface $setup)
    {
    }

    public function apply(): self
    {
        $db = $this->setup->getConnection();
        $areas = $this->setup->getTable(Tables::NICHE);
        $known = $db->fetchPairs($db->select()->from($areas, ['category_id', 'niche_id'])->where('category_id IS NOT NULL'));
        foreach (self::CATEGORIES as $category => $name) {
            if (isset($known[$category])) {
                $db->update($areas, ['name' => $name], ['niche_id = ?' => $known[$category]]);
            } else {
                $db->insert($areas, ['name' => $name, 'category_id' => $category]);
            }
        }
        // History was a search of ours and not a category. Its videos get their own when next read, and the channels
        // followed for it go to the nearest one.
        $old = $db->fetchCol($db->select()->from($areas, ['niche_id'])->where('category_id IS NULL'));
        if ($old !== []) {
            $db->update($this->setup->getTable(Tables::POPULAR), ['niche_id' => null], ['niche_id IN (?)' => $old]);
            $db->update($this->setup->getTable(Tables::CHANNEL), ['niche_id' => $db->fetchOne($db->select()
                ->from($areas, ['niche_id'])->where('category_id = ?', self::EDUCATION))], ['niche_id IN (?)' => $old]);
            $db->delete($areas, ['niche_id IN (?)' => $old]);
        }
        // When the old searches were made, and a setting nothing reads any more.
        $db->delete($this->setup->getTable('flag'), ['flag_code = ?' => 'ghostfrog_youtube_popular_searches']);
        $db->delete($this->setup->getTable('core_config_data'), ['path = ?' => 'ghostfrog_youtube/score/small_channel']);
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
