<?php

/*
 * This file is part of huseyinfiliz/rewind.
 *
 * Copyright (c) 2026 Hüseyin Filiz.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace HuseyinFiliz\Rewind\Console;

use Flarum\Console\AbstractCommand;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\Exception\PermissionDeniedException;
use Flarum\User\User;
use HuseyinFiliz\Rewind\Metric\MetricRegistry;
use HuseyinFiliz\Rewind\Model\RewindSnapshot;
use HuseyinFiliz\Rewind\RewindYear;
use HuseyinFiliz\Rewind\UserSnapshotGenerator;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

class GenerateUserSnapshotsCommand extends AbstractCommand
{
    public function __construct(
        protected MetricRegistry $metricRegistry,
        protected SettingsRepositoryInterface $settings,
        protected ?RewindYear $years = null,
        protected ?UserSnapshotGenerator $generator = null,
    ) {
        parent::__construct();
        $this->years = $this->years ?? resolve(RewindYear::class);
        $this->generator = $this->generator ?? resolve(UserSnapshotGenerator::class);
    }

    protected function configure(): void
    {
        $this
            ->setName('rewind:generate-users')
            ->setDescription('Generate user rewind snapshots in batch for a given year')
            ->addArgument('year', InputArgument::OPTIONAL, 'The year to generate (defaults to active year in settings)')
            ->addOption('user', null, InputOption::VALUE_REQUIRED, 'Generate only for a specific user ID or username')
            ->addOption('group', null, InputOption::VALUE_REQUIRED, 'Generate only for users in a specific group ID')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Regenerate even if snapshot already exists');
    }

    protected function fire(): int
    {
        @set_time_limit(0);

        $activeYear = $this->years->active();
        $yearArg = $this->input->getArgument('year');
        $year = $yearArg ? (int) $yearArg : $activeYear;

        if ($year < 2000 || $year > $activeYear) {
            $this->error("Invalid year {$year}. Year must be between 2000 and {$activeYear}.");

            return 1;
        }

        if ($this->years->isLocked($year)) {
            $this->error("Year {$year} is locked.");

            return 1;
        }

        $singleUser = $this->input->getOption('user');
        $groupId = $this->input->getOption('group');
        $force = (bool) $this->input->getOption('force');

        $query = User::query();

        if ($singleUser) {
            if (is_numeric($singleUser)) {
                $query->where('id', (int) $singleUser);
            } else {
                $query->where('username', $singleUser);
            }
        } elseif ($groupId) {
            $query->where('is_email_confirmed', true)
                ->whereHas('groups', function ($q) use ($groupId) {
                    $q->where('groups.id', (int) $groupId);
                });
        } else {
            $query->where('is_email_confirmed', true);
        }

        if (! $force) {
            // Skip users who already have a snapshot for this year
            $existingUserIds = RewindSnapshot::where('year', $year)->pluck('user_id')->toArray();
            if (! empty($existingUserIds)) {
                $query->whereNotIn('id', $existingUserIds);
            }
        }

        $totalUsers = $query->count();

        if ($totalUsers === 0) {
            $this->info("No users to process for year {$year}.");

            return 0;
        }

        $this->info("Generating rewind snapshots for {$totalUsers} user(s) (Year: {$year})...");

        $progressBar = new ProgressBar($this->output, $totalUsers);
        $progressBar->start();

        $processed = 0;
        $query->chunkById(100, function ($users) use ($year, $force, $progressBar, &$processed) {
            foreach ($users as $user) {
                try {
                    $this->generator->generate($user, $year, $force, false);
                    $processed++;
                } catch (PermissionDeniedException) {
                    // Snapshot was created concurrently while skipping existing snapshots.
                }

                $progressBar->advance();
            }
        });

        $progressBar->finish();
        $this->output->writeln('');
        $this->info("Completed! Successfully generated {$processed} user rewind snapshot(s).");

        return 0;
    }
}
