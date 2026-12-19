<?php

declare(strict_types=1);

namespace GhostFrog\Youtube\Block\Adminhtml;

use GhostFrog\Youtube\Model\Niches;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;

/** The form above the channels grid. */
class AddChannel extends Template
{
    protected $_template = 'GhostFrog_Youtube::add_channel.phtml';

    public function __construct(Context $context, private readonly Niches $niches, array $data = [])
    {
        parent::__construct($context, $data);
    }

    public function niches(): array
    {
        return $this->niches->all();
    }
}
