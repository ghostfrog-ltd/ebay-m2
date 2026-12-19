<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Block\Adminhtml;

use GhostFrog\YoutubeStudio\Model\Rendering\Folder;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;

/** Whether the renderer is running on the Mac, and what it is missing. */
class RendererState extends Template
{
    protected $_template = 'GhostFrog_YoutubeStudio::renderer.phtml';
    private const ALIVE_SECONDS = 60;

    public function __construct(Context $context, private readonly Folder $folder, array $data = [])
    {
        parent::__construct($context, $data);
    }

    /** @return array{running: bool, images: bool, voice: bool} */
    public function state(): array
    {
        $state = $this->folder->renderer();
        return ['running' => $state !== null && $state['age'] <= self::ALIVE_SECONDS,
            'images' => (bool)($state['images'] ?? false), 'voice' => (bool)($state['voice'] ?? false)];
    }
}
