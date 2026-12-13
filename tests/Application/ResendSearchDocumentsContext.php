<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ResendSearchDocuments\Data\ReindexRequest;
use App\Application\ResendSearchDocuments\ResendSearchDocuments;
use App\Infrastructure\InMemoryEvents;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Webmozart\Assert\Assert;

/** The ResendSearchDocuments use case (features/resend_search_documents.feature). */
final class ResendSearchDocumentsContext implements Context
{
    private const string REINDEX = '01a27107-0000-7000-8000-000000000001';

    public function __construct(
        private readonly ResendSearchDocuments $resend,
        private readonly InMemoryEvents $events,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the search service asks every service to send its documents again')]
    public function asksEveryService(): void
    {
        $this->lastResult->value = ($this->resend)(new ReindexRequest(self::REINDEX, null));
    }

    #[When('the search service asks :first and :second to send their documents again')]
    public function asksTwo(string $first, string $second): void
    {
        $this->lastResult->value = ($this->resend)(new ReindexRequest(self::REINDEX, [$first, $second]));
    }

    #[When('the search service asks :service to send its documents again')]
    public function asksOne(string $service): void
    {
        $this->lastResult->value = ($this->resend)(new ReindexRequest(self::REINDEX, [$service]));
    }

    #[Then('the hub sent the search documents of :count activities')]
    public function sent(int $count): void
    {
        $documents = $this->search('activities.searchDocument.updated');
        Assert::count($documents, $count);
        foreach ($documents as $document) {
            Assert::same($document['data']['type'] ?? null, 'activity');
            Assert::same($document['data']['link'] ?? null, '/activities/' . $document['subject']);
        }
    }

    #[Then('then answered the reindex with a count of :count')]
    public function answered(int $count): void
    {
        $sent = $this->search(null);
        $last = array_slice($sent, -1)[0] ?? null;
        Assert::notNull($last);
        Assert::same($last['type'], 'activities.searchReindex.completed');
        Assert::same($last['data'], ['reindexId' => self::REINDEX, 'count' => $count]);
    }

    #[Then('the hub sent nothing to the search service')]
    public function sentNothing(): void
    {
        Assert::same($this->search(null), []);
        Assert::null($this->lastResult->value);
    }

    /**
     * The events about search recorded (of one type, or all).
     *
     * @return list<array{type: string, subject: string, data: array<string, scalar|null>}>
     */
    private function search(?string $type): array
    {
        return array_values(array_filter(
            $this->events->recorded,
            static fn (array $e): bool => $type === null
                ? str_starts_with($e['type'], 'activities.search')
                : $e['type'] === $type,
        ));
    }
}
