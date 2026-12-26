<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Block\Adminhtml;

use GhostFrog\YoutubeStudio\Model\Rendering\Folder;
use GhostFrog\YoutubeStudio\Model\Scene\Scenes;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;

/** Every 3D scene and the form to add one. */
class SceneList extends Template
{
    protected $_template = 'GhostFrog_YoutubeStudio::scenes.phtml';

    public function __construct(Context $context, private readonly Scenes $scenes, private readonly Folder $folder, array $data = [])
    {
        parent::__construct($context, $data);
    }

    public function scenes(): array
    {
        return array_map(fn(array $scene): array => $scene + ['clip' => $this->folder->has($scene['clip_path'])
            ? $this->folder->url($scene['clip_path']) : null], $this->scenes->all());
    }
}
