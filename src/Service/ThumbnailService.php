<?php

namespace App\Service;

use App\Cache\DeferredTasks;
use App\Support\HttpClient;
use GdImage;
use GuzzleHttp\Client;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Generates local thumbnails from remote images (center crop + GD resize),
 * written to storage/app/public/thumbnails and served through the public/storage link at
 * /storage/thumbnails/{md5}.jpg. Falls back to the original URL on any failure.
 *
 * Failures leave a {md5}.fail marker so the same broken, oversized or
 * unsupported image isn't downloaded again on every page view and cache warm.
 * It lives on disk rather than in the cache, which is flushed on every write.
 */
class ThumbnailService
{
    public const FAILURE_TTL_SECONDS = 86400;

    public function __construct(
        private readonly ProxyService $proxyService,
        private readonly DeferredTasks $deferred,
        private readonly Filesystem $filesystem,
        private readonly string $storageDir,
    ) {
    }

    public function getThumbnail(string $imageUrl, int $width = 120, int $height = 60): string
    {
        if (empty($imageUrl)) {
            return '';
        }

        if ($this->hasThumbnail($imageUrl, $width, $height)) {
            return $this->thumbnailUrl($imageUrl, $width, $height);
        }

        if ($this->recentlyFailed($imageUrl, $width, $height)) {
            return $imageUrl;
        }

        $tempFile = null;

        try {
            $tempFile = $this->downloadImage($imageUrl);

            if (! $tempFile) {
                return $this->markFailed($imageUrl, $width, $height);
            }

            $targetPath = $this->path($imageUrl, $width, $height, 'jpg');

            $this->markFailed($imageUrl, $width, $height);

            if (! $this->createThumbnail($tempFile, $targetPath, $width, $height)) {
                return $this->markFailed($imageUrl, $width, $height);
            }

            $this->filesystem->remove($this->path($imageUrl, $width, $height, 'fail'));

            return $this->thumbnailUrl($imageUrl, $width, $height);
        } catch (\Throwable) {
            return $this->markFailed($imageUrl, $width, $height);
        } finally {
            if ($tempFile !== null && file_exists($tempFile)) {
                @unlink($tempFile);
            }
        }
    }

    /**
     * Refaz a miniatura, mesmo que já exista ou tenha falhado há pouco.
     */
    public function refresh(string $imageUrl, int $width, int $height): bool
    {
        $this->filesystem->remove([
            $this->path($imageUrl, $width, $height, 'jpg'),
            $this->path($imageUrl, $width, $height, 'fail'),
        ]);
        $this->getThumbnail($imageUrl, $width, $height);
        clearstatcache();

        return $this->hasThumbnail($imageUrl, $width, $height);
    }

    public function hasThumbnail(string $imageUrl, int $width, int $height): bool
    {
        return is_file($this->path($imageUrl, $width, $height, 'jpg'));
    }

    public function recentlyFailed(string $imageUrl, int $width, int $height): bool
    {
        $mtime = @filemtime($this->path($imageUrl, $width, $height, 'fail'));

        return $mtime !== false && time() - $mtime < self::FAILURE_TTL_SECONDS;
    }

    private function markFailed(string $imageUrl, int $width, int $height): string
    {
        try {
            $this->filesystem->dumpFile($this->path($imageUrl, $width, $height, 'fail'), '');
        } catch (\Throwable) {
            // Best effort: without the marker we just retry sooner.
        }

        return $imageUrl;
    }

    private function path(string $imageUrl, int $width, int $height, string $extension): string
    {
        return $this->storageDir.'/thumbnails/'.md5($imageUrl.$width.$height).'.'.$extension;
    }

    public function thumbnailUrl(string $imageUrl, int $width, int $height): string
    {
        return '/storage/thumbnails/'.md5($imageUrl.$width.$height).'.jpg';
    }

    public function getThumbnailDeferred(string $imageUrl, int $width = 120, int $height = 60): string
    {
        if ($imageUrl === '') {
            return '';
        }

        if ($this->hasThumbnail($imageUrl, $width, $height)) {
            return $this->thumbnailUrl($imageUrl, $width, $height);
        }

        if ($this->recentlyFailed($imageUrl, $width, $height)) {
            return $imageUrl;
        }

        $this->deferred->add(
            'thumbnail.'.md5($imageUrl.$width.$height),
            fn () => $this->getThumbnail($imageUrl, $width, $height),
        );

        return $imageUrl;
    }

    private function downloadImage(string $url): ?string
    {
        $attempts = $this->proxyService->buildAttemptConfigs([
            'timeout' => 10,
            'connect_timeout' => 5,
        ] + HttpClient::imageConfig());

        foreach ($attempts as $attempt) {
            $tempFile = tempnam(sys_get_temp_dir(), 'img_');

            try {
                $client = new Client($attempt['config']);
                $response = $client->get($url, ['sink' => $tempFile]);

                if ($response->getStatusCode() === 200) {
                    return $tempFile;
                }
            } catch (\Throwable) {
                // Try the next config.
            }

            if (file_exists($tempFile)) {
                @unlink($tempFile);
            }
        }

        return null;
    }

    private function createThumbnail(string $sourcePath, string $destPath, int $maxWidth, int $maxHeight): bool
    {
        $imageInfo = @getimagesize($sourcePath);
        if ($imageInfo === false) {
            return false;
        }

        [$sourceWidth, $sourceHeight] = $imageInfo;
        $mimeType = $imageInfo['mime'];

        if (! self::fitsInMemory($sourceWidth, $sourceHeight, bytesPerPixel: self::decodeBytesPerPixel($imageInfo))) {
            return false;
        }

        $sourceImage = $this->createImageFromFile($sourcePath, $mimeType);
        if (! $sourceImage) {
            return false;
        }

        $sourceRatio = $sourceWidth / $sourceHeight;
        $targetRatio = $maxWidth / $maxHeight;

        if ($sourceRatio > $targetRatio) {
            $sourceX = (int) (($sourceWidth - ($sourceHeight * $targetRatio)) / 2);
            $sourceY = 0;
            $sourceUseWidth = (int) ($sourceHeight * $targetRatio);
            $sourceUseHeight = $sourceHeight;
        } else {
            $sourceX = 0;
            $sourceY = (int) (($sourceHeight - ($sourceWidth / $targetRatio)) / 2);
            $sourceUseWidth = $sourceWidth;
            $sourceUseHeight = (int) ($sourceWidth / $targetRatio);
        }

        $targetImage = imagecreatetruecolor($maxWidth, $maxHeight);
        if (! $targetImage) {
            return false;
        }

        if ($mimeType === 'image/png' || $mimeType === 'image/avif') {
            imagealphablending($targetImage, false);
            imagesavealpha($targetImage, true);
            $transparent = imagecolorallocatealpha($targetImage, 255, 255, 255, 127);
            imagefilledrectangle($targetImage, 0, 0, $maxWidth, $maxHeight, $transparent);
        }

        imagecopyresampled(
            $targetImage,
            $sourceImage,
            0, 0, $sourceX, $sourceY,
            $maxWidth, $maxHeight,
            $sourceUseWidth, $sourceUseHeight
        );

        return imagejpeg($targetImage, $destPath, 90);
    }

    public static function fitsInMemory(
        int $width,
        int $height,
        ?int $limitBytes = null,
        ?int $usedBytes = null,
        float $bytesPerPixel = 6.0,
    ): bool {
        $limit = $limitBytes ?? self::memoryLimitBytes();
        if ($limit <= 0) {
            return true;
        }

        $needed = (int) ($width * $height * $bytesPerPixel);

        return $needed < $limit - ($usedBytes ?? memory_get_usage(true));
    }

    public static function decodeBytesPerPixel(array $imageInfo): float
    {
        $gdImage = 4;

        if (($imageInfo['mime'] ?? null) === 'image/png') {
            $bits = max(8, (int) ($imageInfo['bits'] ?? 8));

            return ($gdImage + 4 * $bits / 8) * 1.5;
        }

        return $gdImage * 1.5;
    }

    private static function memoryLimitBytes(): int
    {
        $raw = trim((string) ini_get('memory_limit'));
        if ($raw === '' || $raw === '-1') {
            return -1;
        }

        $value = (int) $raw;

        return match (strtolower(substr($raw, -1))) {
            'g' => $value * 1024 ** 3,
            'm' => $value * 1024 ** 2,
            'k' => $value * 1024,
            default => $value,
        };
    }

    private function createImageFromFile(string $filePath, string $mimeType): GdImage|false
    {
        return match ($mimeType) {
            'image/jpeg' => imagecreatefromjpeg($filePath),
            'image/png' => imagecreatefrompng($filePath),
            'image/gif' => imagecreatefromgif($filePath),
            'image/webp' => imagecreatefromwebp($filePath),
            'image/bmp' => imagecreatefrombmp($filePath),
            'image/avif' => imagecreatefromavif($filePath),
            default => false,
        };
    }
}
