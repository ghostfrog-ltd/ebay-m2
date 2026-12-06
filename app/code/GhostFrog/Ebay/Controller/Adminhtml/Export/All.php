<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Controller\Adminhtml\Export;

use GhostFrog\Ebay\Model\Opportunities\ExportAll;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Response\Http\FileFactory;
use Magento\Framework\App\ResponseInterface;

/** "Click for CSV" menu item: downloads every opportunity grid in one CSV. */
class All extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'GhostFrog_Ebay::opportunities';

    public function __construct(
        Context $context,
        private readonly ExportAll $exportAll,
        private readonly FileFactory $fileFactory
    ) {
        parent::__construct($context);
    }

    public function execute(): ResponseInterface
    {
        $file = $this->exportAll->write();
        return $this->fileFactory->create(
            basename($file),
            ['type' => 'filename', 'value' => $file, 'rm' => true],
            DirectoryList::VAR_DIR,
            'text/csv'
        );
    }
}
