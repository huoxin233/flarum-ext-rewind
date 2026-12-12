<?php

namespace HuseyinFiliz\Rewind\Metric\Core;

use Flarum\User\User;
use HuseyinFiliz\Rewind\ContentCleaner;
use HuseyinFiliz\Rewind\ContentVisibility;
use HuseyinFiliz\Rewind\Metric\RewindMetric;
use HuseyinFiliz\Rewind\RewindYear;

class WordCount implements RewindMetric
{
    public function __construct(
        protected ContentVisibility $visibility,
        protected RewindYear $years,
    ) {
    }

    public function key(): string
    {
        return 'word_count';
    }

    public function requiredExtension(): ?string
    {
        return null;
    }

    public function calculate(User $user, int $year): array
    {
        $totalWords = 0;
        [$start, $end] = $this->years->yearBounds($year);

        $this->visibility->posts()->where('user_id', $user->id)
            ->where('type', 'comment')
            ->whereNull('hidden_at')
            ->where('is_private', false)
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->select('id', 'content')
            ->chunkById(500, function ($posts) use (&$totalWords) {
                foreach ($posts as $post) {
                    $totalWords += ContentCleaner::countWords($post->content ?? '');
                }
            });

        return ['count' => $totalWords];
    }
}
