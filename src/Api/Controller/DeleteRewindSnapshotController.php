<?php

/*
 * This file is part of huseyinfiliz/rewind.
 *
 * Copyright (c) 2026 Hüseyin Filiz.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace HuseyinFiliz\Rewind\Api\Controller;

use Flarum\Api\Controller\AbstractDeleteController;
use Flarum\Http\RequestUtil;
use HuseyinFiliz\Rewind\Model\RewindSnapshot;
use HuseyinFiliz\Rewind\RewindYear;
use Illuminate\Support\Arr;
use Psr\Http\Message\ServerRequestInterface;

class DeleteRewindSnapshotController extends AbstractDeleteController
{
    public function __construct(
        protected ?RewindYear $years = null,
    ) {
    }

    protected function delete(ServerRequestInterface $request)
    {
        $actor = RequestUtil::getActor($request);
        $actor->assertCan('huseyinfiliz-rewind.moderate');

        $id = Arr::get($request->getQueryParams(), 'id');
        $snapshot = RewindSnapshot::findOrFail($id);

        $this->years?->assertUnlocked((int) $snapshot->year);

        $snapshot->delete();
    }
}
