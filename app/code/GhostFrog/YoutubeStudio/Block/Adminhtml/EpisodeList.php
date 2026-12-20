<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Block\Adminhtml;

use GhostFrog\Youtube\Model\Niches;
use GhostFrog\YoutubeStudio\Model\Episodes;
use GhostFrog\YoutubeStudio\Model\Gate;
use GhostFrog\YoutubeStudio\Model\Rendering\Jobs;
use GhostFrog\YoutubeStudio\Model\Styles;
use GhostFrog\YoutubeStudio\Model\Workflow;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;

/** Every episode with its step, the week-six gate and the form to add one. */
class EpisodeList extends Template
{
    protected $_template = 'GhostFrog_YoutubeStudio::list.phtml';

    public function __construct(
        Context $context,
        private readonly Episodes $episodes,
        private readonly Niches $niches,
        private readonly Jobs $jobs,
        private readonly Styles $styles,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function episodes(): array
    {
        $this->jobs->sync();
        return $this->episodes->all();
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

    public function usualStyle(): string
    {
        return $this->styles->usual();
    }

    public function gate(array $episodes): array
    {
        return Gate::check(array_values(array_filter($episodes, static fn(array $episode): bool =>
            in_array($episode['status'], [Workflow::PUBLISHED, Workflow::REVIEWED], true))));
    }
}
