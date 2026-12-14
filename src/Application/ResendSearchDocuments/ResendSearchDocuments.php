<?php

declare(strict_types=1);

namespace App\Application\ResendSearchDocuments;

use App\Application\ListActivities\ReadModel\ActivityFilter;
use App\Application\ListActivities\ReadModel\ActivityViews;
use App\Application\ResendSearchDocuments\Data\ReindexRequest;
use App\Domain\Events;
use App\Domain\SearchDocument;
use App\Domain\Transaction;

/**
 * The search service asked every service (or activities among others) to send its documents
 * again (personal-hub `contract/search.md`, "Reindexing"): every activity's search document sent,
 * a page of 100 at a time, no faster than 200 a second, then `activities.searchReindex.completed`
 * with how many. A request that does not name activities is not ours: nothing is sent. Answering
 * twice is harmless.
 */
final readonly class ResendSearchDocuments
{
    public const int PAGE = 100;

    /**
     * @param int<1, max> $perSecond at most this many events a second
     */
    public function __construct(
        private ActivityViews $views,
        private Events $events,
        private Transaction $transaction,
        private int $perSecond = 200,
    ) {
    }

    /** @return int|null how many documents were sent; null when the request is not for activities */
    public function __invoke(ReindexRequest $request): ?int
    {
        if ($request->services !== null && !in_array('activities', $request->services, true)) {
            return null;
        }
        $count = 0;
        $after = null;
        do {
            $started = microtime(true);
            $page = $this->views->page(new ActivityFilter(), self::PAGE, $after);
            $this->transaction->run(function () use ($page): void {
                foreach ($page->nodes as $view) {
                    $this->events->recordAbout('activities.searchDocument.updated', $view->id, SearchDocument::fields(
                        $view->id,
                        $view->name,
                        $view->description,
                        $view->sport,
                        $view->startedAt,
                    ));
                }
            });
            $count += count($page->nodes);
            $after = $page->nodes === [] ? null : $page->nodes[array_key_last($page->nodes)]->id;
            $this->pace(count($page->nodes), $started);
        } while ($page->hasNextPage && $after !== null);
        $this->transaction->run(function () use ($request, $count): void {
            $this->events->recordAbout(
                'activities.searchReindex.completed',
                $request->reindexId,
                ['reindexId' => $request->reindexId, 'count' => $count],
            );
        });

        return $count;
    }

    /** Waits so that `$sent` events take at least `$sent / perSecond` seconds since `$started`. */
    private function pace(int $sent, float $started): void
    {
        $wait = $sent / $this->perSecond - (microtime(true) - $started);
        if ($wait > 0) {
            usleep((int) ($wait * 1_000_000));
        }
    }
}
