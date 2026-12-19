<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Setup\Patch\Data;

use GhostFrog\Youtube\Model\Niches;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/** The plan's four candidate niches, with searches to find their channels. */
class AddNiches implements DataPatchInterface
{
    private const NICHES = [
        'How machines work' => [
            'How engines, gearboxes, suspension and other everyday machines work, for people who like cars and bikes.',
            ['how engines work animation', 'how a gearbox works', 'how motorcycles work', 'differential explained animation',
                'how turbochargers work', 'motorcycle engineering explained', 'how suspension works car',
                'mechanical engineering explained animation'],
        ],
        'Retro FPS history & design' => [
            'The history and design of classic first-person shooters such as Doom, Quake and Half-Life, and their levels.',
            ['doom level design analysis', 'half-life design analysis', 'retro fps history', 'quake engine history',
                'boomer shooter analysis', 'how doom was made', 'classic pc game development history',
                'level design explained shooter'],
        ],
        'Creepy British tales' => [
            'Eerie stories with a British setting, told over sepia sketch-style pictures. Ours are original stories.',
            ['british folklore horror story', 'english ghost story animated', 'scary stories uk', 'victorian ghost story narration',
                'british urban legends', 'animated horror story original', 'folk horror story narrated',
                'haunted england story'],
        ],
        'Tech teardown explainers' => [
            'What is inside consoles, phones and gadgets, why they fail and how they are fixed.',
            ['nintendo switch repair explained', 'why consoles fail', 'console teardown explained', 'whats inside a phone explained',
                'joycon drift explained', 'electronics repair diagnosis', 'how game consoles work hardware',
                'steam deck teardown'],
        ],
    ];

    public function __construct(private readonly Niches $niches)
    {
    }

    public function apply(): self
    {
        $existing = array_column($this->niches->all(), 'name');
        foreach (self::NICHES as $name => [$brief, $queries]) {
            if (!in_array($name, $existing, true)) {
                $this->niches->save(null, $name, $queries, $brief, true);
            }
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
