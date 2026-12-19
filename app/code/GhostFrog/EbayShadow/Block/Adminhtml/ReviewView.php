<?php

declare(strict_types=1);

namespace GhostFrog\EbayShadow\Block\Adminhtml;

use GhostFrog\Ebay\Model\Opportunities\ListingUrl;
use GhostFrog\EbayShadow\Model\Decisions;
use GhostFrog\EbayShadow\Model\Review\Prompt;
use GhostFrog\EbayShadow\Model\Review\Reviewer;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\App\ResourceConnection;

/** One question asked of Claude when shadow bid: exactly what was sent and what came back. */
class ReviewView extends Template
{
    private ?array $review = null;

    public function __construct(Context $context, private readonly ResourceConnection $resource, array $data = [])
    {
        parent::__construct($context, $data);
    }

    public function review(): ?array
    {
        if ($this->review === null) {
            $db = $this->resource->getConnection();
            $row = $db->fetchRow($db->select()->from(['r' => $this->resource->getTableName(Reviewer::TABLE)])
                ->join(['d' => $this->resource->getTableName(Decisions::TABLE)], 'd.decision_id = r.decision_id',
                    ['title', 'url', 'external_id'])
                ->where('r.review_id = ?', (int)$this->getRequest()->getParam('id')));
            $this->review = $row ?: [];
        }
        return $this->review ?: null;
    }

    public function listingUrl(array $review): ?string
    {
        return ListingUrl::resolve($review['url'] ?? null, (string)$review['external_id']);
    }

    public function decisionUrl(array $review): string
    {
        return $this->getUrl('ghostfrog_shadow/buys/view', ['id' => $review['decision_id']]);
    }

    public function systemPrompt(array $review): ?string
    {
        return in_array($review['prompt_version'], Prompt::versions(), true)
            ? Prompt::system((bool)$review['repair'],
                in_array($review['prompt_version'], Prompt::reusable(true), true)) : null;
    }

    /** The question exactly as sent, rebuilt from the stored input with the same prompt version. */
    public function question(array $review): string
    {
        $input = json_decode((string)$review['input'], true);
        if (in_array($review['prompt_version'], Prompt::versions(), true) && is_array($input)) {
            return Prompt::question($input);
        }
        return (string)$review['input'];
    }

    /** @return string[] The photos sent with the question. */
    public function photoUrls(array $review): array
    {
        $input = json_decode((string)$review['input'], true);
        $urls = $input['listing']['photo_urls'] ?? [];
        return is_array($urls) ? array_values(array_filter($urls, 'is_string')) : [];
    }

    /** @return string[] */
    public function redFlags(array $review): array
    {
        $flags = json_decode((string)($review['red_flags'] ?? ''), true);
        return is_array($flags) ? $flags : [];
    }

    public function prettyResponse(array $review): string
    {
        $data = json_decode((string)$review['response'], true);
        return is_array($data)
            ? (string)json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            : (string)$review['response'];
    }
}
