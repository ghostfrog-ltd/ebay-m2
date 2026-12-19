<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Block\Adminhtml\System\Config\Field;

use GhostFrog\Youtube\Model\Markdown;
use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Module\Dir;

/** Shows docs/PLAN.md across the full width of the configuration page. The file is read on every view. */
class Plan extends Field
{
    private const MODULE = 'GhostFrog_Youtube';
    private const FILE = 'docs/PLAN.md';

    public function __construct(
        Context $context,
        private readonly Dir $moduleDir,
        private readonly File $file,
        private readonly Markdown $markdown,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function render(AbstractElement $element): string
    {
        return '<tr id="row_' . $this->escapeHtmlAttr($element->getHtmlId()) . '"><td colspan="4">'
            . '<div class="ghostfrog-youtube-plan">' . $this->plan() . '</div></td></tr>';
    }

    private function plan(): string
    {
        try {
            return $this->markdown->toHtml(
                $this->file->fileGetContents($this->moduleDir->getDir(self::MODULE) . '/' . self::FILE)
            );
        } catch (FileSystemException) {
            return '<p>' . $this->escapeHtml(__('The plan could not be read. It should be at %1 in the %2 module.',
                self::FILE, self::MODULE)) . '</p>';
        }
    }
}
