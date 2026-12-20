<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Block\Adminhtml;

use GhostFrog\YoutubeStudio\Model\Rendering\Folder;
use GhostFrog\YoutubeStudio\Model\Styles;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;

/** Every drawing style with the same scene in each, to compare and choose from. */
class StylePage extends Template
{
    protected $_template = 'GhostFrog_YoutubeStudio::styles.phtml';

    public function __construct(Context $context, private readonly Styles $styles, private readonly Folder $folder, array $data = [])
    {
        parent::__construct($context, $data);
    }

    /** @return array<string, array> Each style with its sample's address, whether the scene is in it, and whether it is the usual one. */
    public function styles(): array
    {
        $usual = $this->styles->usual();
        $styles = [];
        foreach ($this->styles->all() as $key => $style) {
            $sample = $this->folder->sample($key);
            $styles[$key] = $style + ['sample' => $sample === null ? null : $this->folder->url($sample['path']),
                'drawn' => (bool)($sample['drawn'] ?? false), 'usual' => $key === $usual];
        }
        return $styles;
    }
}
