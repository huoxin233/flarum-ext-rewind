<?php

/*
 * This file is part of huseyinfiliz/rewind.
 *
 * Copyright (c) 2026 Hüseyin Filiz.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace HuseyinFiliz\Rewind\Template;

use Carbon\Carbon;
use Flarum\Http\UrlGenerator;
use HuseyinFiliz\Rewind\Template\Exception\InvalidTemplateException;
use HuseyinFiliz\Rewind\Template\Exception\TemplateNotFoundException;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;
use Throwable;

class RewindAssetManager
{
    public const DIRECTORY = 'rewind';
    public const MAX_SIZE_BYTES = 5242880; // 5 MB
    public const ALLOWED_EXTENSIONS = ['png', 'jpg', 'jpeg', 'gif', 'webp'];
    public const ALLOWED_MIME_TYPES = [
        'image/png',
        'image/jpeg',
        'image/gif',
        'image/webp',
    ];
    private const EXTENSION_IMAGE_TYPES = [
        'png' => [IMAGETYPE_PNG],
        'jpg' => [IMAGETYPE_JPEG],
        'jpeg' => [IMAGETYPE_JPEG],
        'gif' => [IMAGETYPE_GIF],
        'webp' => [IMAGETYPE_WEBP],
    ];
    private const EXTENSION_MIME_TYPES = [
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'gif' => ['image/gif'],
        'webp' => ['image/webp'],
    ];

    public function __construct(
        protected FilesystemFactory $filesystem,
        protected UrlGenerator $url,
    ) {
    }

    /**
     * @return list<array{filename: string, url: string, size: int, modifiedAt: string}>
     */
    public function listAssets(): array
    {
        $disk = $this->disk();

        try {
            $files = $disk->files(self::DIRECTORY);
        } catch (Throwable) {
            return [];
        }

        $assets = [];

        foreach ($files as $path) {
            $filename = basename((string) $path);
            if (! $this->isValidFilename($filename)) {
                continue;
            }

            $assets[] = [
                'filename' => $filename,
                'url' => $this->resolveUrl($disk, (string) $path),
                'size' => (int) $disk->size($path),
                'modifiedAt' => Carbon::createFromTimestamp((int) $disk->lastModified($path))->toIso8601String(),
            ];
        }

        usort($assets, function (array $a, array $b) {
            $timeCompare = strcmp($b['modifiedAt'], $a['modifiedAt']);

            return $timeCompare !== 0 ? $timeCompare : strcmp($a['filename'], $b['filename']);
        });

        return $assets;
    }

    /**
     * @return array{filename: string, url: string, size: int, modifiedAt: string}
     *
     * @throws InvalidTemplateException
     */
    public function uploadAsset(UploadedFileInterface $file): array
    {
        if ($file->getError() !== UPLOAD_ERR_OK) {
            throw new InvalidTemplateException('File upload failed.');
        }

        $size = $file->getSize();
        if ($size !== null && ($size <= 0 || $size > self::MAX_SIZE_BYTES)) {
            throw new InvalidTemplateException('Image size must be between 1 byte and 5 MB.');
        }

        $clientFilename = (string) ($file->getClientFilename() ?? '');
        $ext = strtolower((string) pathinfo($clientFilename, PATHINFO_EXTENSION));
        if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            throw new InvalidTemplateException('Unsupported image format. Allowed: '.implode(', ', self::ALLOWED_EXTENSIONS));
        }

        $stream = $file->getStream();
        if ($stream->isSeekable()) {
            $stream->rewind();
        }
        $contents = $stream->getContents();
        $actualSize = strlen($contents);

        if ($actualSize <= 0 || $actualSize > self::MAX_SIZE_BYTES) {
            throw new InvalidTemplateException('Image size must be between 1 byte and 5 MB.');
        }

        $imageInfo = @getimagesizefromstring($contents);
        $allowedTypes = self::EXTENSION_IMAGE_TYPES[$ext] ?? [];
        if ($imageInfo === false || ! isset($imageInfo[2]) || ! in_array($imageInfo[2], $allowedTypes, true)) {
            throw new InvalidTemplateException('Invalid or mismatched image file contents.');
        }

        if (class_exists(\finfo::class)) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->buffer($contents);
            $allowedMimes = self::EXTENSION_MIME_TYPES[$ext] ?? self::ALLOWED_MIME_TYPES;
            if (! in_array($mime, $allowedMimes, true)) {
                throw new InvalidTemplateException('Invalid image file contents. Allowed formats: PNG, JPG, GIF, WEBP.');
            }
        }

        $stem = strtolower((string) pathinfo($clientFilename, PATHINFO_FILENAME));
        $stem = trim((string) preg_replace('/[^a-z0-9_-]+/', '-', $stem), '-_');
        if ($stem === '') {
            $stem = 'image';
        }
        $stem = substr($stem, 0, 60);

        $disk = $this->disk();
        $filename = "{$stem}.{$ext}";
        $path = self::DIRECTORY.'/'.$filename;

        if ($disk->exists($path)) {
            $suffix = substr(bin2hex(random_bytes(3)), 0, 6);
            $filename = "{$stem}-{$suffix}.{$ext}";
            $path = self::DIRECTORY.'/'.$filename;
        }

        if (! $disk->put($path, $contents)) {
            throw new RuntimeException('Failed to store uploaded asset.');
        }

        return [
            'filename' => $filename,
            'url' => $this->resolveUrl($disk, $path),
            'size' => $actualSize,
            'modifiedAt' => Carbon::now()->toIso8601String(),
        ];
    }

    /**
     * @throws InvalidTemplateException
     * @throws TemplateNotFoundException
     */
    public function deleteAsset(string $filename): void
    {
        $filename = strtolower(trim($filename));
        if (! $this->isValidFilename($filename)) {
            throw new InvalidTemplateException("Invalid asset filename '{$filename}'.");
        }

        $disk = $this->disk();
        $path = self::DIRECTORY.'/'.$filename;

        if (! $disk->exists($path)) {
            throw new TemplateNotFoundException("Asset '{$filename}' does not exist.");
        }

        if (! $disk->delete($path)) {
            throw new RuntimeException("Failed to delete asset '{$filename}'.");
        }
    }

    protected function disk(): Filesystem
    {
        return $this->filesystem->disk('flarum-assets');
    }

    protected function isValidFilename(string $filename): bool
    {
        return (bool) preg_match('/^[a-z0-9][a-z0-9_-]{0,80}\.(png|jpg|jpeg|gif|webp)$/', $filename);
    }

    protected function resolveUrl(Filesystem $disk, string $path): string
    {
        if (method_exists($disk, 'url')) {
            try {
                $url = $disk->url($path);
                if (is_string($url) && $url !== '') {
                    return $url;
                }
            } catch (Throwable) {
            }
        }

        $baseUrl = rtrim($this->url->to('forum')->base(), '/');

        return $baseUrl.'/assets/'.$path;
    }
}
