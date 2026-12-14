<?php

namespace App\Twig;

use App\Service\FaviconService;
use App\Service\ThumbnailService;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

final readonly class LeramaExtension
{
    public function __construct(
        private FaviconService $favicons,
        private ThumbnailService $thumbnails,
        #[Autowire('%kernel.project_dir%/public')]
        private string $publicDir,
    ) {
    }

    /**
     * Miniatura local ou, enquanto ela não existe, a imagem original.
     */
    #[AsTwigFunction('thumbnail')]
    public function thumbnail(?string $imageUrl, int $width, int $height): string
    {
        return $this->thumbnails->getThumbnailDeferred((string) $imageUrl, $width, $height);
    }

    #[AsTwigFunction('favicon')]
    public function favicon(?string $siteUrl): ?string
    {
        return empty($siteUrl) ? null : $this->favicons->url($siteUrl);
    }

    /**
     * Caminho com a data do arquivo, para o navegador não usar uma cópia velha.
     */
    #[AsTwigFunction('versioned')]
    public function versioned(string $path): string
    {
        return $path.'?v='.(int) @filemtime($this->publicDir.$path);
    }

    #[AsTwigFilter('utm')]
    public function utm(string $url): string
    {
        return $url.(parse_url($url, \PHP_URL_QUERY) ? '&' : '?').'utm_source=lerama';
    }
}
