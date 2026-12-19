<?php

declare(strict_types=1);

namespace GhostFrog\EbayLive\Model\Email;

use GhostFrog\EbayShadow\Model\Email\Format;

/** Live's email wrapper. It says the money is real, where Shadow's says it is not. */
class Page
{
    public const FOOTER = 'This is real money. Live only tells you what to buy: you place the bid on eBay yourself.';

    public function __construct(private readonly Format $format)
    {
    }

    public function html(string $body): string
    {
        return '<div style="font-family:-apple-system,Segoe UI,Helvetica,Arial,sans-serif;color:#1f1e1c;max-width:760px">'
            . $body . '<p style="color:#52514e;font-size:12px;margin-top:20px">' . $this->format->e(self::FOOTER
            . ' Sent by GhostFrog Live Trading. Change these emails under Stores → Configuration → GhostFrog → Live Trading.')
            . '</p></div>';
    }
}
