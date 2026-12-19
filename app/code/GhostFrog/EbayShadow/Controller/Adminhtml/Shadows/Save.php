<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Controller\Adminhtml\Shadows;

use GhostFrog\EbayShadow\Model\Config\OwnSettings;
use GhostFrog\EbayShadow\Model\Config\Settings;
use GhostFrog\EbayShadow\Model\ResourceModel\Shadow as ShadowResource;
use GhostFrog\EbayShadow\Model\ShadowFactory;
use GhostFrog\EbayShadow\Model\Shadows;
use GhostFrog\EbayShadow\Model\Shadow\DataProvider;
use InvalidArgumentException;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Controller\Result\Redirect;
use Throwable;

/** Creates or updates a Shadow. A pot another Shadow uses is refused, so two never spend the same cash. */
class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'GhostFrog_EbayShadow::shadows';

    public function __construct(
        Context $context,
        private readonly ShadowFactory $factory,
        private readonly ShadowResource $resource,
        private readonly Shadows $shadows,
        private readonly DataPersistorInterface $typed
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        $redirect = $this->resultRedirectFactory->create();
        $data = (array)$this->getRequest()->getPostValue();
        $id = (int)($data['shadow_id'] ?? 0);
        $shadow = $this->factory->create();
        if ($id > 0) {
            $this->resource->load($shadow, $id);
            if (!$shadow->getId()) {
                $this->messageManager->addErrorMessage(__('This Shadow no longer exists.'));
                return $redirect->setPath('*/*/index');
            }
        }
        try {
            $shadow->addData($this->fields($data, $id));
            $this->resource->save($shadow);
            $this->messageManager->addSuccessMessage(__('%1 was saved.', $shadow->getData('name')));
        } catch (Throwable $error) {
            $this->messageManager->addErrorMessage($error instanceof InvalidArgumentException ? $error->getMessage()
                : __('The Shadow could not be saved: %1', $error->getMessage()));
            // The form shows what was typed again, so one refused value does not lose the rest.
            $this->typed->set(DataProvider::TYPED, $data);
            return $redirect->setPath('*/*/edit', $id ? ['shadow_id' => $id] : []);
        }
        return $this->getRequest()->getParam('back')
            ? $redirect->setPath('*/*/edit', ['shadow_id' => $shadow->getId()])
            : $redirect->setPath('*/*/index');
    }

    /** @throws InvalidArgumentException When something on the form cannot be used. */
    private function fields(array $data, int $id): array
    {
        $name = trim((string)($data['name'] ?? ''));
        $mode = (string)($data['mode'] ?? '');
        if ($name === '' || !in_array($mode, [Settings::MODE_OFF, Settings::MODE_SHADOW], true)) {
            throw new InvalidArgumentException('Enter a name and choose a mode.');
        }
        $potId = (int)($data['pot_id'] ?? 0) ?: null;
        $user = $potId === null ? null : $this->shadows->usingPot($potId);
        if ($user !== null && (int)$user['shadow_id'] !== $id) {
            throw new InvalidArgumentException(sprintf('%s already uses that pot. Choose another, or add a new one '
                . 'under Pots.', $user['name']));
        }
        return [
            'name' => mb_substr($name, 0, 255),
            'mode' => $mode,
            'pot_id' => $potId,
            'settings' => json_encode((object)OwnSettings::fromForm((array)($data['settings'] ?? [])),
                JSON_THROW_ON_ERROR),
        ];
    }
}
