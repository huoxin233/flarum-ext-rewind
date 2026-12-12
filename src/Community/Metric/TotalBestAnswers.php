<?php

namespace HuseyinFiliz\Rewind\Community\Metric;

use HuseyinFiliz\Rewind\Community\CommunityMetric;
use HuseyinFiliz\Rewind\ContentVisibility;
use HuseyinFiliz\Rewind\RewindYear;
use Illuminate\Database\ConnectionInterface;

class TotalBestAnswers implements CommunityMetric
{
    public function __construct(
        protected ConnectionInterface $db,
        protected ContentVisibility $visibility,
        protected RewindYear $years,
    ) {
    }

    public function requiredExtension(): ?string
    {
        return 'fof-best-answer';
    }

    public function key(): string
    {
        return 'total_best_answers';
    }

    public function calculate(int $year): array
    {
        [$start, $end] = $this->years->yearBounds($year);

        $count = $this->db->table('discussions')
            ->whereIn('discussions.id', $this->visibility->discussions()->select('discussions.id'))
            ->whereIn('best_answer_post_id', $this->visibility->posts()->select('posts.id'))
            ->whereNotNull('best_answer_post_id')
            ->where('best_answer_set_at', '>=', $start)
            ->where('best_answer_set_at', '<', $end)
            ->whereNull('hidden_at')
            ->where('is_private', false)
            ->count();

        return ['count' => $count];
    }
}
