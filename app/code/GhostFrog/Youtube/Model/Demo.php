<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Model;

use GhostFrog\Youtube\Model\Metrics\Scorer;
use Magento\Framework\App\ResourceConnection;

/**
 * Made-up channels, videos and counts, to try the pages out without an API key. Every one is marked demo, never
 * sent to YouTube, and removed in one go.
 */
class Demo
{
    private const CHANNELS = 8;
    private const VIDEOS = 34;
    /** Word lists to make titles from: [things, what about them]. */
    private const TITLES = [
        'How machines work' => [['Gearbox', 'Differential', 'Turbocharger', 'Motorcycle clutch', 'Carburettor', 'Desmo valve',
            'Torque converter', 'Dampers', 'Crankshaft', 'Rotary engine'],
            ['seen from the inside', 'taken apart slowly', 'and the mistake people repeat', 'in ninety seconds',
                'against the old design', 'when it fails at speed']],
        'Retro FPS history & design' => [['Doom E1M1', 'Quake lighting', 'Half-Life tram ride', 'Shareware era',
            'Build engine', 'Keycard doors', 'Shotgun feel', 'Secret rooms', 'Deathmatch maps', 'Monster placement'],
            ['as a lesson in design', 'and where it came from', 'against modern shooters', 'room by room',
                'that nearly got cut', 'on a 486']],
        'Creepy British tales' => [['Marsh lantern', 'Last train to Whitby', 'Lodger upstairs', 'Village clock',
            'Moorland road', 'Lighthouse keeper', 'Canal boat', 'School caretaker', 'Chalk figure', 'Pub cellar'],
            ['a tale for winter', 'told by the fire', 'and the door that opened', 'on the longest night',
                'nobody believed', 'part of the village']],
        'Tech teardown explainers' => [['Joystick drift', 'Console fan', 'Handheld battery', 'HDMI port', 'Disc drive',
            'Phone screen', 'Controller trigger', 'Laptop hinge', 'Charging chip', 'Thermal paste'],
            ['under the microscope', 'and why it fails', 'fixed for a fiver', 'opened up', 'compared across models',
                'the cheap way and the right way']],
    ];
    private const NAMES = ['Workshop', 'Corner', 'Files', 'Notebook', 'Club', 'Shed', 'Desk', 'Archive'];

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Niches $niches,
        private readonly Scorer $scorer
    ) {
    }

    public function loaded(): bool
    {
        $db = $this->resource->getConnection();
        return (bool)$db->fetchOne($db->select()->from($this->table(Tables::CHANNEL), ['channel_id'])
            ->where('source = ?', Tables::DEMO)->limit(1));
    }

    /** @return int Videos made up. */
    public function load(): int
    {
        $this->remove();
        mt_srand(20261219);
        $made = 0;
        foreach ($this->niches->all(true) as $niche) {
            $words = self::TITLES[$niche['name']] ?? [['Topic one', 'Topic two', 'Topic three'], ['explained', 'up close']];
            for ($c = 0; $c < self::CHANNELS; $c++) {
                $made += $this->channel($niche['niche_id'], $c, $words);
            }
        }
        $this->scorer->run();
        return $made;
    }

    public function remove(): void
    {
        $this->resource->getConnection()->delete($this->table(Tables::CHANNEL), ['source = ?' => Tables::DEMO]);
    }

    private function channel(int $nicheId, int $number, array $words): int
    {
        $db = $this->resource->getConnection();
        $now = time();
        $subscribers = [2400, 5100, 9800, 17000, 31000, 46000, 180000, 620000][$number];
        $key = sprintf('%02d%02d', $nicheId, $number);
        $db->insert($this->table(Tables::CHANNEL), [
            'yt_channel_id' => 'DEMO-' . $key, 'niche_id' => $nicheId, 'title' => 'Demo ' . self::NAMES[$number] . ' ' . $key,
            'subscribers' => $subscribers, 'source' => Tables::DEMO, 'status' => Tables::ACTIVE,
            'last_checked_at' => gmdate('Y-m-d H:i:s', $now),
        ]);
        $channelId = (int)$db->lastInsertId();
        for ($v = 0; $v < self::VIDEOS; $v++) {
            $short = mt_rand(0, 2) === 0;
            $published = $now - (int)(($v * 4 + mt_rand(0, 30) / 10 + 0.5) * 86400);
            $usual = $subscribers * ($short ? 0.3 : 0.12) * mt_rand(60, 150) / 100;
            // About one in fourteen takes off.
            $hit = mt_rand(1, 14) === 1 ? mt_rand(35, 140) / 10 : 1;
            $final = $usual * $hit;
            $views = static fn(int $at): int => (int)round($final * (1 - exp(-max(0, $at - $published) / 86400 / 2.5)));
            $likes = static fn(int $count): int => (int)round($count * 0.04);
            $title = $words[0][mt_rand(0, count($words[0]) - 1)] . ' ' . $words[1][mt_rand(0, count($words[1]) - 1)];
            $db->insert($this->table(Tables::VIDEO), [
                'yt_video_id' => "DEMO-$key-$v", 'channel_id' => $channelId, 'title' => $title,
                'published_at' => gmdate('Y-m-d H:i:s', $published), 'is_short' => (int)$short,
                'duration_seconds' => $short ? mt_rand(25, 59) : mt_rand(300, 1100), 'views' => $views($now),
                'likes' => $likes($views($now)), 'comments' => (int)round($views($now) * 0.003),
                'last_refreshed_at' => gmdate('Y-m-d H:i:s', $now),
            ]);
            $videoId = (int)$db->lastInsertId();
            $rows = [];
            foreach ([6, 12, 24, 36, 47, 168] as $hours) {
                $at = $published + $hours * 3600;
                if ($at < $now) {
                    $rows[] = ['video_id' => $videoId, 'captured_at' => gmdate('Y-m-d H:i:s', $at), 'views' => $views($at),
                        'likes' => $likes($views($at)), 'comments' => 0];
                }
            }
            if ($rows !== []) {
                $db->insertMultiple($this->table(Tables::SNAPSHOT), $rows);
            }
        }
        return self::VIDEOS;
    }

    private function table(string $name): string
    {
        return $this->resource->getTableName($name);
    }
}
