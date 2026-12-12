<?php

/*
 * This file is part of huseyinfiliz/rewind.
 *
 * Copyright (c) 2026 Hüseyin Filiz.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace HuseyinFiliz\Rewind\Http\Controller\Admin;

use Flarum\Foundation\ValidationException;
use Flarum\Http\RequestUtil;
use HuseyinFiliz\Rewind\Template\Exception\InvalidTemplateException;
use HuseyinFiliz\Rewind\Template\RewindAssetManager;
use Illuminate\Support\Arr;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use Psr\Http\Server\RequestHandlerInterface;

class UploadAssetController implements RequestHandlerInterface
{
    public function __construct(
        protected RewindAssetManager $assetManager,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        RequestUtil::getActor($request)->assertAdmin();

        $file = Arr::get($request->getUploadedFiles(), 'file');
        if (! ($file instanceof UploadedFileInterface)) {
            throw new ValidationException(['file' => 'An image file is required.']);
        }

        $body = $request->getParsedBody();
        $folder = is_array($body) ? (string) ($body['folder'] ?? '') : '';

        try {
            $asset = $this->assetManager->uploadAsset($file, $folder);

            return new JsonResponse([
                'asset' => $asset,
            ], 201);
        } catch (InvalidTemplateException $e) {
            throw new ValidationException(['file' => $e->getMessage()]);
        }
    }
}
