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
    public const MAX_FOLDER_DEPTH = 5;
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
     * @return list<array{path: string, folder: string, filename: string, url: string, size: int, modifiedAt: string}>
     */
    public function listAssets(): array
    {
        $disk = $this->disk();

        try {
            $files = $disk->allFiles(self::DIRECTORY);
        } catch (Throwable) {
            return [];
        }

        $assets = [];
        $prefix = self::DIRECTORY.'/';

        foreach ($files as $rawPath) {
            $normalized = str_replace('\\', '/', (string) $rawPath);
            if (! str_starts_with($normalized, $prefix)) {
                continue;
            }

            $relativePath = substr($normalized, strlen($prefix));
            if (! $this->isValidRelativePath($relativePath)) {
                continue;
            }

            $parts = explode('/', $relativePath);
            $filename = array_pop($parts);
            $folder = implode('/', $parts);

            $assets[] = [
                'path' => $relativePath,
                'folder' => $folder,
                'filename' => $filename,
                'url' => $this->resolveUrl($disk, $normalized),
                'size' => (int) $disk->size($normalized),
                'modifiedAt' => Carbon::createFromTimestamp((int) $disk->lastModified($normalized))->toIso8601String(),
            ];
        }

        usort($assets, function (array $a, array $b) {
            $folderCompare = strcmp($a['folder'], $b['folder']);
            if ($folderCompare !== 0) {
                return $folderCompare;
            }

            $timeCompare = strcmp($b['modifiedAt'], $a['modifiedAt']);

            return $timeCompare !== 0 ? $timeCompare : strcmp($a['filename'], $b['filename']);
        });

        return $assets;
    }

    /**
     * @return array{path: string, folder: string, filename: string, url: string, size: int, modifiedAt: string}
     *
     * @throws InvalidTemplateException
     */
    public function uploadAsset(UploadedFileInterface $file, string $folder = ''): array
    {
        $normalizedFolder = $this->normalizeUploadFolder($folder);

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
        $relativePath = $normalizedFolder !== '' ? "{$normalizedFolder}/{$filename}" : $filename;
        $diskPath = self::DIRECTORY.'/'.$relativePath;

        if ($disk->exists($diskPath)) {
            $suffix = substr(bin2hex(random_bytes(3)), 0, 6);
            $filename = "{$stem}-{$suffix}.{$ext}";
            $relativePath = $normalizedFolder !== '' ? "{$normalizedFolder}/{$filename}" : $filename;
            $diskPath = self::DIRECTORY.'/'.$relativePath;
        }

        if (! $disk->put($diskPath, $contents)) {
            throw new RuntimeException('Failed to store uploaded asset.');
        }

        return [
            'path' => $relativePath,
            'folder' => $normalizedFolder,
            'filename' => $filename,
            'url' => $this->resolveUrl($disk, $diskPath),
            'size' => $actualSize,
            'modifiedAt' => Carbon::now()->toIso8601String(),
        ];
    }

    /**
     * @throws InvalidTemplateException
     * @throws TemplateNotFoundException
     */
    public function deleteAsset(string $relativePath): void
    {
        $relativePath = trim(str_replace('\\', '/', $relativePath), '/');
        if (! $this->isValidRelativePath($relativePath)) {
            throw new InvalidTemplateException("Invalid asset path '{$relativePath}'.");
        }

        $disk = $this->disk();
        $diskPath = self::DIRECTORY.'/'.$relativePath;

        if (! $disk->exists($diskPath)) {
            throw new TemplateNotFoundException("Asset '{$relativePath}' does not exist.");
        }

        if (! $disk->delete($diskPath)) {
            throw new RuntimeException("Failed to delete asset '{$relativePath}'.");
        }
    }

    protected function disk(): Filesystem
    {
        return $this->filesystem->disk('flarum-assets');
    }

    /**
     * @throws InvalidTemplateException
     */
    protected function normalizeUploadFolder(string $folder): string
    {
        $trimmed = trim(str_replace('\\', '/', $folder), " \t\n\r\0\x0B/");
        if ($trimmed === '') {
            return '';
        }

        $segments = explode('/', $trimmed);
        if (count($segments) > self::MAX_FOLDER_DEPTH) {
            throw new InvalidTemplateException('Folder nesting cannot exceed '.self::MAX_FOLDER_DEPTH.' levels.');
        }

        $clean = [];
        foreach ($segments as $segment) {
            $segment = strtolower(trim($segment));
            if ($segment === '' || $segment === '.' || $segment === '..' || ! preg_match('/^[a-z0-9][a-z0-9_-]{0,59}$/', $segment)) {
                throw new InvalidTemplateException("Invalid folder segment '{$segment}'. Use letters, numbers, hyphens, or underscores.");
            }
            $clean[] = $segment;
        }

        return implode('/', $clean);
    }

    protected function isValidRelativePath(string $relativePath): bool
    {
        if ($relativePath === '' || str_contains($relativePath, "\0")) {
            return false;
        }

        $segments = explode('/', $relativePath);
        if (count($segments) > self::MAX_FOLDER_DEPTH + 1) {
            return false;
        }

        $filename = array_pop($segments);
        if (! $this->isValidFilename($filename)) {
            return false;
        }

        foreach ($segments as $folderSegment) {
            if (! preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,59}$/', $folderSegment)) {
                return false;
            }
        }

        return true;
    }

    protected function isValidFilename(string $filename): bool
    {
        return (bool) preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,80}\.(png|jpg|jpeg|gif|webp)$/i', $filename);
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
