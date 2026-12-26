<?php

declare(strict_types=1);

namespace GhostFrog\YoutubeStudio\Block\Adminhtml;

use GhostFrog\YoutubeStudio\Model\Rendering\Folder;
use GhostFrog\YoutubeStudio\Model\Scene\Scenes;
use GhostFrog\YoutubeStudio\Model\Scene\Spec;
use InvalidArgumentException;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;

/** One 3D scene: the player, the map and its moments. The page itself is run by js/scene/editor.js. */
class ScenePage extends Template
{
    protected $_template = 'GhostFrog_YoutubeStudio::scene.phtml';
    private ?array $scene = null;

    public function __construct(Context $context, private readonly Scenes $scenes, private readonly Folder $folder, array $data = [])
    {
        parent::__construct($context, $data);
    }

    protected function _prepareLayout()
    {
        try {
            $this->scene = $this->scenes->get((int)$this->getRequest()->getParam('id'));
            $this->pageConfig->getTitle()->prepend($this->scene['name']);
        } catch (InvalidArgumentException) {
            $this->scene = null;
        }
        return parent::_prepareLayout();
    }

    public function scene(): ?array
    {
        return $this->scene;
    }

    public function clipUrl(): ?string
    {
        return $this->folder->has($this->scene['clip_path']) ? $this->folder->url($this->scene['clip_path']) : null;
    }

    /** What the page's script needs, as JSON. */
    public function settings(): string
    {
        return json_encode([
            'scene' => $this->scene['scene'], 'formKey' => $this->getFormKey(), 'longest' => Spec::LONGEST,
            'save' => $this->getUrl('*/*/save', ['id' => $this->scene['scene_id'], 'isAjax' => 'true']),
            'actions' => Spec::ACTIONS, 'facings' => Spec::FACINGS, 'looks' => Spec::LOOKS, 'furniture' => Spec::FURNITURE,
            'lenses' => (object)Spec::LENSES,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
