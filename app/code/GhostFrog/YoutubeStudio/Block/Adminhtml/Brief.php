<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Block\Adminhtml;

use GhostFrog\YoutubeStudio\Model\Config;
use GhostFrog\YoutubeStudio\Model\Styles;
use GhostFrog\YoutubeStudio\Model\Workflow;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;

/** The fields that say what kind of video an episode is: its kind, length, shape, style and who makes the pictures. */
class Brief extends Template
{
    protected $_template = 'GhostFrog_YoutubeStudio::brief.phtml';
    private const LENGTHS = [30, 60, 90, 120, 150, Workflow::LONGEST_SHORT, 300, 480, 600];

    public function __construct(Context $context, private readonly Styles $styles, private readonly Config $config, array $data = [])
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
            'kind' => ['label' => 'Kind of video', 'options' => [Workflow::STORY => 'People talking, cut like a music video', Workflow::VOICE => 'One voice over the pictures', Workflow::EXPLAINER => 'Explainer with one narrator']],
            'format' => ['label' => 'Shape', 'options' => [Workflow::SHORT => 'Upright, for Shorts (up to 2 min 50 s)', Workflow::LONG => 'Wide']],
            'seconds' => ['label' => 'Length', 'options' => $lengths],
            'pictures' => ['label' => 'Pictures', 'options' => [Workflow::OWN => 'I make them, in Midjourney or 3D', Workflow::MAC => 'The Mac draws them']],
            'look' => ['label' => 'Style', 'options' => array_column(array_map(static fn(string $key, array $style): array => ['key' => $key,
                'name' => $style['name']], array_keys($this->styles->all()), $this->styles->all()), 'name', 'key')],
        ];
    }

    public function promptFields(): string
    {
        return $this->fetchView((string)$this->getTemplateFile('GhostFrog_YoutubeStudio::prompts.phtml'));
    }

    /** @return array<string, array{label: string, text: string, own: bool}> The prompts this video is written with. */
    public function prompts(): array
    {
        $episode = $this->getData('episode');
        $usual = ['writer_prompt' => ['Script writer', $this->config->writerPrompt()], 'editor_prompt' => ['Script editor', $this->config->editorPrompt()]];
        return array_combine(array_keys($usual), array_map(static fn(string $field, array $prompt): array => ['label' => $prompt[0],
            'text' => $episode[$field] ?? $prompt[1], 'own' => ($episode[$field] ?? null) !== null], array_keys($usual), $usual));
    }
}
