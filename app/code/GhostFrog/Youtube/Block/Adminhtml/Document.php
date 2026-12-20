<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Block\Adminhtml;

use GhostFrog\Youtube\Model\Markdown;
use Magento\Backend\Block\AbstractBlock;
use Magento\Backend\Block\Context;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Module\Dir;

/** Shows one of the module's own Markdown files, named by the layout's "file" argument. */
class Document extends AbstractBlock
{
    public function __construct(
        Context $context,
        private readonly Dir $moduleDir,
        private readonly File $file,
        private readonly Markdown $markdown,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    protected function _toHtml(): string
    {
        return '<div class="ghostfrog-youtube-plan gfy-document">' . $this->markdown->toHtml($this->file->fileGetContents(
            $this->moduleDir->getDir('GhostFrog_Youtube') . '/' . $this->getData('file'))) . '</div>';
    }
}
