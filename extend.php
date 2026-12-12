<?php

/*
 * This file is part of huseyinfiliz/rewind.
 *
 * Copyright (c) 2026 Hüseyin Filiz.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace HuseyinFiliz\Rewind;

use Flarum\Api\Serializer\ForumSerializer;
use Flarum\Extend;
use Flarum\Foundation\ValidationException;
use Flarum\Settings\Event\Saving as SettingsSaving;
use HuseyinFiliz\Rewind\Api\Controller;
use HuseyinFiliz\Rewind\Http\Controller\Admin as AdminController;
use HuseyinFiliz\Rewind\Http\Controller\ShowCommunityRewindBladeController;
use HuseyinFiliz\Rewind\Http\Controller\ShowUserRewindBladeController;
use Illuminate\Console\Scheduling\Event;

return [
    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        ->css(__DIR__.'/less/forum.less')
        ->route('/rewind', 'huseyinfiliz-rewind.forum')
        ->route('/u/{username}/rewind', 'huseyinfiliz-rewind.profile'),

    (new Extend\Routes('forum'))
        ->get('/rewind/view/{id:[0-9]+}/{year:[0-9]+}', 'huseyinfiliz-rewind.blade.user', ShowUserRewindBladeController::class)
        ->get('/rewind/view/{year:[0-9]+}', 'huseyinfiliz-rewind.blade.community', ShowCommunityRewindBladeController::class)
        ->get('/rewind/view', 'huseyinfiliz-rewind.blade.community-default', ShowCommunityRewindBladeController::class),

    (new Extend\View())
        ->namespace('rewind', __DIR__.'/resources/views'),

    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js')
        ->css(__DIR__.'/less/admin.less'),

    new Extend\Locales(__DIR__.'/locale'),

    (new Extend\ServiceProvider())
        ->register(RewindServiceProvider::class),

    (new Extend\Console())
        ->command(Console\GenerateCommand::class)
        ->schedule(Console\GenerateCommand::class, function (Event $event): void {
            $event->daily();
        }, ['--automatic'])
        ->command(Console\GenerateCommunitySnapshotCommand::class)
        ->command(Console\GenerateUserSnapshotsCommand::class),

    (new Extend\Routes('api'))
        ->get('/rewind-templates', 'huseyinfiliz-rewind.templates.index', AdminController\ListTemplatesController::class)
        ->post('/rewind-templates', 'huseyinfiliz-rewind.templates.create', AdminController\CreateTemplateController::class)
        ->get('/rewind-templates/{id:[a-z0-9_]+}', 'huseyinfiliz-rewind.templates.show', AdminController\ShowTemplateController::class)
        ->put('/rewind-templates/{id:[a-z0-9_]+}', 'huseyinfiliz-rewind.templates.update', AdminController\UpdateTemplateController::class)
        ->delete('/rewind-templates/{id:[a-z0-9_]+}', 'huseyinfiliz-rewind.templates.delete', AdminController\DeleteTemplateController::class)
        ->get('/rewind-assets', 'huseyinfiliz-rewind.assets.index', AdminController\ListAssetsController::class)
        ->post('/rewind-assets', 'huseyinfiliz-rewind.assets.upload', AdminController\UploadAssetController::class)
        ->delete('/rewind-assets', 'huseyinfiliz-rewind.assets.delete-by-path', AdminController\DeleteAssetController::class)
        ->delete('/rewind-assets/{filename:[a-zA-Z0-9_-]+\.[a-zA-Z]+}', 'huseyinfiliz-rewind.assets.delete', AdminController\DeleteAssetController::class)
        ->get('/rw-snaps', 'huseyinfiliz-rewind.snaps.index', Controller\ListRewindSnapshotsController::class)
        ->get('/rw-snaps/{id}', 'huseyinfiliz-rewind.snaps.show', Controller\ShowRewindSnapshotController::class)
        ->patch('/rw-snaps/{id}', 'huseyinfiliz-rewind.snaps.update', Controller\UpdateRewindSnapshotController::class)
        ->delete('/rw-snaps/{id}', 'huseyinfiliz-rewind.snaps.delete', Controller\DeleteRewindSnapshotController::class)
        ->post('/rw-snaps/generate', 'huseyinfiliz-rewind.snaps.generate', Controller\GenerateRewindSnapshotController::class)
        ->post('/rw-snaps/missing-users', 'huseyinfiliz-rewind.snaps.missing-users', Controller\MissingUsersController::class)
        ->post('/rw-snaps/generate-for-user', 'huseyinfiliz-rewind.snaps.generate-for-user', Controller\GenerateForUserController::class)
        ->post('/rw-snaps/groups', 'huseyinfiliz-rewind.snaps.groups', Controller\GroupsController::class)
        ->post('/rw-snaps/year-stats', 'huseyinfiliz-rewind.snaps.year-stats', Controller\YearStatsController::class)
        ->post('/rw-snaps/batch-delete', 'huseyinfiliz-rewind.snaps.batch-delete', Controller\DeleteBatchController::class)
        ->post('/rw-snaps/delete-batch', 'huseyinfiliz-rewind.snaps.delete-batch', Controller\DeleteBatchController::class)
        ->get('/rw-community', 'huseyinfiliz-rewind.community.index', Controller\ListCommunitySnapshotsController::class)
        ->get('/rw-community/{id}', 'huseyinfiliz-rewind.community.show', Controller\ShowCommunitySnapshotController::class)
        ->post('/rw-community/generate', 'huseyinfiliz-rewind.community.generate', Controller\GenerateCommunitySnapshotController::class)
        ->post('/rw-community/generate-steps', 'huseyinfiliz-rewind.community.generate-steps', Controller\GenerateCommunityStepsController::class)
        ->post('/rw-community/generate-step', 'huseyinfiliz-rewind.community.generate-step', Controller\GenerateCommunityStepController::class)
        ->post('/rw-community/ensure', 'huseyinfiliz-rewind.community.ensure', Controller\EnsureCommunitySnapshotController::class),

    (new Extend\ApiSerializer(ForumSerializer::class))
        ->attribute('canViewRewind', fn (ForumSerializer $serializer) => $serializer->getActor()->can('huseyinfiliz-rewind.viewForum'))
        ->attribute('canGenerateRewind', fn (ForumSerializer $serializer) => $serializer->getActor()->can('huseyinfiliz-rewind.generate'))
        ->attribute('canModerateRewind', fn (ForumSerializer $serializer) => $serializer->getActor()->can('huseyinfiliz-rewind.moderate'))
        ->attribute('rewindPreviousYear', fn () => resolve(RewindYear::class)->previous()),

    (new Extend\Conditional())
        ->whenExtensionEnabled('flarum-likes', fn () => [
            (new Extend\ServiceProvider())
                ->register(Metric\Optional\LikesMetricsProvider::class),
        ])
        ->whenExtensionEnabled('flarum-mentions', fn () => [
            (new Extend\ServiceProvider())
                ->register(Metric\Optional\MentionsMetricsProvider::class),
        ])
        ->whenExtensionEnabled('fof-badges', fn () => [
            (new Extend\ServiceProvider())
                ->register(Metric\Optional\BadgesMetricsProvider::class),
        ])
        ->whenExtensionEnabled('fof-best-answer', fn () => [
            (new Extend\ServiceProvider())
                ->register(Metric\Optional\BestAnswersMetricsProvider::class),
        ]),

    (new Extend\Event())
        ->listen(SettingsSaving::class, function (SettingsSaving $event): void {
            if (array_key_exists('huseyinfiliz-rewind.timezone', $event->settings)) {
                $tz = trim((string) $event->settings['huseyinfiliz-rewind.timezone']);
                if ($tz === '' || ! in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
                    throw new ValidationException(['timezone' => 'Please select a valid IANA timezone.']);
                }
                $event->settings['huseyinfiliz-rewind.timezone'] = $tz;
            }
        }),

    (new Extend\Settings())
        ->serializeToForum('rewindEnabled', 'huseyinfiliz-rewind.enabled', 'boolval')
        ->serializeToForum('rewindYearRenderModes', 'huseyinfiliz-rewind.year_render_modes')
        ->serializeToForum('rewindLockedYears', 'huseyinfiliz-rewind.locked_years')
        ->serializeToForum('rewindTimezone', 'huseyinfiliz-rewind.timezone')
        ->serializeToForum('rewindActiveYear', 'huseyinfiliz-rewind.active_year', RewindYear::class)
        ->serializeToForum('rewindAutoCommunity', 'huseyinfiliz-rewind.automatic_community', 'boolval')
        ->serializeToForum('rewindShowMenu', 'huseyinfiliz-rewind.show_menu_link', 'boolval')
        ->serializeToForum('rewindHiddenUserSlides', 'huseyinfiliz-rewind.hidden_user_slides')
        ->serializeToForum('rewindHiddenCommunitySlides', 'huseyinfiliz-rewind.hidden_community_slides')
        ->default('huseyinfiliz-rewind.enabled', false)
        ->default('huseyinfiliz-rewind.public_content_only', true)
        ->default('huseyinfiliz-rewind.default_public', false)
        ->default('huseyinfiliz-rewind.year_render_modes', '{}')
        ->default('huseyinfiliz-rewind.locked_years', '[]')
        ->default('huseyinfiliz-rewind.timezone', 'UTC')
        ->default('huseyinfiliz-rewind.active_year', (int) gmdate('Y') - 1)
        ->default('huseyinfiliz-rewind.automatic_year', true)
        ->default('huseyinfiliz-rewind.automatic_community', false)
        ->default('huseyinfiliz-rewind.show_menu_link', true)
        ->default('huseyinfiliz-rewind.hidden_user_slides', '[]')
        ->default('huseyinfiliz-rewind.hidden_community_slides', '[]')
        ->default('huseyinfiliz-rewind.community_comparison_enabled', false),
];
