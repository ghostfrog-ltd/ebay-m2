<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Controller\Adminhtml;

use InvalidArgumentException;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use RuntimeException;

/** A button or form that changes something, then goes back to its page with a message. */
abstract class Change extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'GhostFrog_Youtube::manage';
    protected const BACK = '*/*/index';

    public function execute(): Redirect
    {
        $redirect = $this->resultRedirectFactory->create();
        $params = [];
        try {
            $params = $this->change();
        } catch (InvalidArgumentException | RuntimeException $error) {
            $this->messageManager->addErrorMessage($error->getMessage());
        }
        return $redirect->setPath($this->back(), $params);
    }

    /** The page to go back to. */
    protected function back(): string
    {
        return static::BACK;
    }

    /** @return array Parameters for the page to go back to. */
    abstract protected function change(): array;
}
