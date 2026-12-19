<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Ui\Component\Column;

use GhostFrog\Youtube\Model\Tables;
use GhostFrog\Youtube\Model\Videos;
use Magento\Ui\Component\Listing\Columns\Column;

/** A video or channel name linking to YouTube. Demo ones have no page to link to. */
class YoutubeLink extends Column
{
    public function prepareDataSource(array $dataSource): array
    {
        $name = $this->getData('name');
        foreach ($dataSource['data']['items'] ?? [] as $index => $item) {
            $text = htmlspecialchars((string)($item[$name] ?? ''), ENT_QUOTES)
                ?: htmlspecialchars((string)($item['yt_channel_id'] ?? ''), ENT_QUOTES);
            $url = isset($item['yt_video_id']) ? Videos::url((string)$item['yt_video_id'])
                : 'https://www.youtube.com/channel/' . rawurlencode((string)($item['yt_channel_id'] ?? ''));
            $dataSource['data']['items'][$index][$name] = ($item['source'] ?? '') === Tables::DEMO ? $text . ' <em>(demo)</em>'
                : sprintf('<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
                    htmlspecialchars($url, ENT_QUOTES), $text);
        }
        return $dataSource;
    }
}
