<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Block\Adminhtml;

use GhostFrog\YoutubeStudio\Model\Config;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;

/** The instructions an episode is made with, to read and change. */
class Brief extends Template
{
    public function __construct(Context $context, private readonly Config $config, array $data = [])
    {
        parent::__construct($context, $data);
    }

    /** @param string[] $which The prompts to show, by field. */
    public function promptFields(array $which): string
    {
        $this->setData('which', $which);
        return $this->fetchView((string)$this->getTemplateFile('GhostFrog_YoutubeStudio::prompts.phtml'));
    }

    /** @return array<string, array{label: string, text: string, own: bool}> The prompts this video is made with. */
    public function prompts(): array
    {
        $episode = (array)$this->getData('episode');
        $prompts = [];
        foreach ((array)$this->getData('which') as $which) {
            $prompts[$which] = ['label' => Config::PROMPTS[$which], 'text' => (string)($episode[$which] ?? '') ?: $this->config->usualPrompt($which), 'own' => ($episode[$which] ?? null) !== null];
        }
        return $prompts;
    }
}
