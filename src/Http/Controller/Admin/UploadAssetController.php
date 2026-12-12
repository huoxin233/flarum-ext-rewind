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

use Flarum\Http\RequestUtil;
use HuseyinFiliz\Rewind\Template\Exception\InvalidTemplateException;
use HuseyinFiliz\Rewind\Template\RewindAssetManager;
use Illuminate\Support\Arr;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

class UploadAssetController implements RequestHandlerInterface
{
    public function __construct(
        protected RewindAssetManager $assetManager,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $actor = RequestUtil::getActor($request);
        if (! $actor->isAdmin()) {
            return new JsonResponse(['error' => 'Permission denied.'], 403);
        }

        $file = Arr::get($request->getUploadedFiles(), 'file');
        if (! ($file instanceof UploadedFileInterface)) {
            return new JsonResponse(['error' => 'An image file is required.'], 400);
        }

        try {
            $asset = $this->assetManager->uploadAsset($file);

            return new JsonResponse([
                'asset' => $asset,
            ], 201);
        } catch (InvalidTemplateException $e) {
            return new JsonResponse([
                'error' => $e->getMessage(),
            ], 400);
        } catch (Throwable $e) {
            return new JsonResponse([
                'error' => 'Failed to upload asset: '.$e->getMessage(),
            ], 500);
        }
    }
}
