<?php

namespace HuseyinFiliz\Rewind\Api\Controller;

use Flarum\Api\Controller\AbstractCreateController;
use Flarum\Foundation\ValidationException;
use Flarum\Http\RequestUtil;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\Exception\PermissionDeniedException;
use Flarum\User\User;
use HuseyinFiliz\Rewind\Api\Serializer\RewindSnapshotSerializer;
use HuseyinFiliz\Rewind\RewindYear;
use HuseyinFiliz\Rewind\UserSnapshotGenerator;
use Psr\Http\Message\ServerRequestInterface;
use Tobscure\JsonApi\Document;

class GenerateRewindSnapshotController extends AbstractCreateController
{
    public $serializer = RewindSnapshotSerializer::class;

    public $include = ['user'];

    public function __construct(
        protected UserSnapshotGenerator $generator,
        protected RewindYear $years,
        protected SettingsRepositoryInterface $settings,
    ) {
    }

    protected function data(ServerRequestInterface $request, Document $document)
    {
        $actor = RequestUtil::getActor($request);
        $actor->assertRegistered();

        $body = $request->getParsedBody();
        if (! is_array($body) || empty($body)) {
            $raw = (string) $request->getBody();
            $body = json_decode($raw, true) ?: [];
        }

        $activeYear = $this->years->active();
        $targetUserId = (int) ($body['userId'] ?? $body['user_id'] ?? $actor->id);
        $year = (int) ($body['year'] ?? $activeYear);
        $canModerate = $actor->can('huseyinfiliz-rewind.moderate');
        $enabled = (bool) $this->settings->get('huseyinfiliz-rewind.enabled', false);

        if (! $canModerate) {
            if (! $enabled || $targetUserId !== (int) $actor->id || $year !== $activeYear) {
                throw new PermissionDeniedException;
            }
            $actor->assertCan('huseyinfiliz-rewind.generate');
            $targetUser = $actor;
        } else {
            if ($year < 2000 || $year > $activeYear) {
                throw new ValidationException([
                    'year' => 'Year must be between 2000 and '.$activeYear,
                ]);
            }
            if ($targetUserId <= 0) {
                throw new ValidationException(['userId' => 'A valid user ID is required.']);
            }
            $targetUser = $targetUserId === (int) $actor->id ? $actor : User::findOrFail($targetUserId);
        }

        return $this->generator->generate($targetUser, $year, $canModerate, true);
    }
}
