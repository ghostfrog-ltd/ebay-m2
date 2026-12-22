<?php

declare(strict_types=1);

namespace GhostFrog\Suppliers\Controller\Adminhtml\Supplier;

use GhostFrog\Suppliers\Model\ResourceModel\Supplier as Resource;
use GhostFrog\Suppliers\Model\SupplierFactory;
use GhostFrog\Suppliers\Model\Supplier\Status;
use GhostFrog\Suppliers\Model\Supplier\Type;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Throwable;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'GhostFrog_Suppliers::suppliers';

    private const TEXT_LENGTHS = [
        'location' => 150,
        'stock' => 255,
        'minimum_order' => 150,
        'delivery' => 255,
        'contact' => 255,
        'notes' => 20000,
    ];

    public function __construct(
        Context $context,
        private readonly SupplierFactory $suppliers,
        private readonly Resource $resource
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        $redirect = $this->resultRedirectFactory->create();
        $data = (array)$this->getRequest()->getPostValue();
        $id = (int)($data['supplier_id'] ?? 0);
        $supplier = $this->suppliers->create();
        if ($id > 0) {
            $this->resource->load($supplier, $id);
            if (!$supplier->getId()) {
                $this->messageManager->addErrorMessage(__('That supplier no longer exists.'));
                return $redirect->setPath('*/*/index');
            }
        }
        $back = $id > 0 ? ['supplier_id' => $id] : [];
        $name = trim((string)($data['name'] ?? ''));
        if ($name === '') {
            $this->messageManager->addErrorMessage(__('Enter a name.'));
            return $redirect->setPath('*/*/edit', $back);
        }
        $website = trim((string)($data['website'] ?? ''));
        if ($website !== '' && (!preg_match('#^https?://#i', $website) || mb_strlen($website) > 255)) {
            $this->messageManager->addErrorMessage(__('Enter the website in full, starting with https://'));
            return $redirect->setPath('*/*/edit', $back);
        }
        $type = (string)($data['type'] ?? '');
        $status = (string)($data['status'] ?? '');
        $supplier->addData([
            'name' => mb_substr($name, 0, 150),
            'website' => $website !== '' ? $website : null,
            'type' => isset(Type::LABELS[$type]) ? $type : 'other',
            'status' => isset(Status::LABELS[$status]) ? $status : 'to_check',
        ]);
        foreach (self::TEXT_LENGTHS as $field => $length) {
            $value = trim((string)($data[$field] ?? ''));
            $supplier->setData($field, $value !== '' ? mb_substr($value, 0, $length) : null);
        }
        // MySQL sets this itself, but only when the save leaves it out.
        $supplier->unsetData('updated_at');
        try {
            $this->resource->save($supplier);
            $this->messageManager->addSuccessMessage(__('The supplier was saved.'));
        } catch (Throwable $error) {
            $this->messageManager->addErrorMessage(__('The supplier could not be saved: %1', $error->getMessage()));
            return $redirect->setPath('*/*/edit', $back);
        }
        return $redirect->setPath('*/*/index');
    }
}
