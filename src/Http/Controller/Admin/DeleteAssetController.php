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
use HuseyinFiliz\Rewind\Template\Exception\TemplateNotFoundException;
use HuseyinFiliz\Rewind\Template\RewindAssetManager;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Laminas\Diactoros\Response\EmptyResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

class DeleteAssetController implements RequestHandlerInterface
{
    public function __construct(
        protected RewindAssetManager $assetManager,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        RequestUtil::getActor($request)->assertAdmin();

        $routeParams = (array) $request->getAttribute('routeParameters', []);
        $queryParams = $request->getQueryParams();
        $body = $request->getParsedBody();
        $path = (string) ($queryParams['path'] ?? (is_array($body) ? ($body['path'] ?? '') : '') ?: ($routeParams['filename'] ?? ''));

        try {
            $this->assetManager->deleteAsset($path);

            return new EmptyResponse(204);
        } catch (InvalidTemplateException $e) {
            throw new ValidationException(['filename' => $e->getMessage()]);
        } catch (TemplateNotFoundException $e) {
            throw new ModelNotFoundException($e->getMessage());
        }
    }
}
