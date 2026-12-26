<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Block\Adminhtml;

use GhostFrog\YoutubeStudio\Model\Styles;
use GhostFrog\YoutubeStudio\Model\Workflow;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;

/** The fields that say what kind of video an episode is: its kind, length, shape, style and who makes the pictures. */
class Brief extends Template
{
    protected $_template = 'GhostFrog_YoutubeStudio::brief.phtml';
    private const LENGTHS = [30, 60, 90, 120, 150, Workflow::LONGEST_SHORT, 300, 480, 600];

    public function __construct(Context $context, private readonly Styles $styles, array $data = [])
    {
        parent::__construct($context, $data);
    }

    /** What the episode has, or what a new one starts with. */
    public function value(string $field): string
    {
        $new = ['kind' => Workflow::STORY, 'format' => Workflow::SHORT, 'seconds' => 60, 'pictures' => Workflow::OWN,
            'look' => $this->styles->usual(), 'style_words' => ''];
        $episode = $this->getData('episode');
        return (string)($episode === null ? $new[$field] : $episode[$field]);
    }

    /** @return array<string, array<int|string, string>> */
    public function choices(): array
    {
        $lengths = [];
        foreach (array_unique([...self::LENGTHS, (int)$this->value('seconds') ?: 60]) as $seconds) {
            $lengths[$seconds] = $seconds < 60 ? "$seconds seconds" : intdiv($seconds, 60) . ' min' . ($seconds % 60 ? ' ' . $seconds % 60 . ' s' : '');
        }
        ksort($lengths);
        return [
            'kind' => ['label' => 'Kind of video', 'options' => [Workflow::STORY => 'Characters, cut like a music video', Workflow::EXPLAINER => 'Explainer with one narrator']],
            'format' => ['label' => 'Shape', 'options' => [Workflow::SHORT => 'Upright, for Shorts (up to 2 min 50 s)', Workflow::LONG => 'Wide']],
            'seconds' => ['label' => 'Length', 'options' => $lengths],
            'pictures' => ['label' => 'Pictures', 'options' => [Workflow::OWN => 'I make them, in Midjourney or 3D', Workflow::MAC => 'The Mac draws them']],
            'look' => ['label' => 'Style', 'options' => array_column(array_map(static fn(string $key, array $style): array => ['key' => $key,
                'name' => $style['name']], array_keys($this->styles->all()), $this->styles->all()), 'name', 'key')],
        ];
    }
}
