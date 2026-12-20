<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Block\Adminhtml;

use GhostFrog\Youtube\Model\Niches;
use GhostFrog\YoutubeStudio\Model\Config;
use GhostFrog\YoutubeStudio\Model\Episodes;
use GhostFrog\YoutubeStudio\Model\Rendering\Folder;
use GhostFrog\YoutubeStudio\Model\Rendering\Jobs;
use GhostFrog\YoutubeStudio\Model\Styles;
use GhostFrog\YoutubeStudio\Model\UploadPack;
use GhostFrog\YoutubeStudio\Model\Workflow;
use GhostFrog\YoutubeStudio\Model\Writing\Sentences;
use GhostFrog\YoutubeStudio\Model\Writing\ShotList;
use InvalidArgumentException;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;

/** One episode at its current step. */
class EpisodePage extends Template
{
    protected $_template = 'GhostFrog_YoutubeStudio::episode.phtml';
    private ?array $episode = null;

    public function __construct(
        Context $context,
        private readonly Episodes $episodes,
        private readonly Niches $niches,
        private readonly Jobs $jobs,
        private readonly Styles $styles,
        private readonly Folder $folder,
        private readonly Config $config,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    protected function _prepareLayout()
    {
        $this->jobs->sync();
        try {
            $this->episode = $this->episodes->get((int)$this->getRequest()->getParam('id'));
            $this->pageConfig->getTitle()->prepend($this->episode['working_title']);
        } catch (InvalidArgumentException) {
            $this->episode = null;
        }
        return parent::_prepareLayout();
    }

    public function episode(): ?array
    {
        return $this->episode;
    }

    public function niches(): array
    {
        return $this->niches->all();
    }

    /** @return array<string, array> */
    public function styles(): array
    {
        return $this->styles->all();
    }

    public function style(): array
    {
        return $this->styles->get((string)$this->episode['look']);
    }

    public function job(): ?array
    {
        return $this->jobs->latest((int)$this->episode['episode_id']);
    }

    /** @return list<array> Each shot with its pictures and whether it needs one. */
    public function shots(): array
    {
        $pictures = $this->episodes->pictures((int)$this->episode['episode_id']);
        return array_map(static fn(array $shot): array => $shot + ['needs_image' => ShotList::needsImage($shot),
            'pictures' => $pictures[$shot['id']] ?? []], $this->episode['shot_list']);
    }

    /** @return string[] Shots whose picture is still missing. */
    public function missing(): array
    {
        return $this->jobs->missing($this->episode, $this->episodes->pictures((int)$this->episode['episode_id']));
    }

    public function can(string $action): bool
    {
        return Workflow::can((string)$this->episode['status'], $action);
    }

    public function words(): int
    {
        return Sentences::words((string)$this->episode['script']);
    }

    public function targetWords(): int
    {
        return $this->config->words((string)$this->episode['format']);
    }

    public function fileUrl(string $path): string
    {
        return $this->folder->url($path);
    }

    public function videoUrl(): ?string
    {
        $path = $this->episode['output_path'];
        return $this->folder->has($path) ? $this->folder->url($path) : null;
    }

    public function captionsUrl(): ?string
    {
        $path = $this->episode['output_path'] === null ? null : preg_replace('/\.mp4$/', '.srt', $this->episode['output_path']);
        return $this->folder->has($path) ? $this->folder->url($path) : null;
    }

    public function music(): array
    {
        return $this->folder->music();
    }

    public function description(): string
    {
        return UploadPack::description($this->episode, $this->config->descriptionFooter());
    }

    public function tags(): string
    {
        return UploadPack::tags($this->episode['script_notes']['tags'] ?? []);
    }

    public function review(): array
    {
        return $this->episodes->reviewed((int)$this->episode['episode_id']);
    }

    /** A button that sends the surrounding form with what to do. */
    public function button(string $action, string $label, string $class = 'action-secondary', string $ask = ''): string
    {
        return sprintf('<button type="submit" name="do" value="%s" class="%s"%s>%s</button>', $this->escapeHtmlAttr($action),
            $this->escapeHtmlAttr($class), $ask === '' ? '' : ' data-ask="' . $this->escapeHtmlAttr($ask) . '"',
            $this->escapeHtml($label));
    }
}
