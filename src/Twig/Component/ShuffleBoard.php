<?php

namespace App\Twig\Component;

use App\Service\Catalog;
use App\Support\UrlValidator;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

#[AsLiveComponent]
final class ShuffleBoard
{
    use DefaultActionTrait;

    #[LiveProp]
    public string $currentUrl = '';

    #[LiveProp(writable: true)]
    public string $urlInput = '';

    public function __construct(private readonly Catalog $catalog)
    {
    }

    #[LiveAction]
    public function shuffle(): void
    {
        $this->currentUrl = $this->urlInput = $this->catalog->shuffleUrl();
    }

    #[LiveAction]
    public function go(): void
    {
        $url = trim($this->urlInput);

        if ('' !== $url && UrlValidator::validateRedirectUrl($url)) {
            $this->currentUrl = $url;
        }
    }
}
