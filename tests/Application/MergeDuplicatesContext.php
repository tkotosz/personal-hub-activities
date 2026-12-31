<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\MergeDuplicates\Data\MergeReport;
use App\Application\MergeDuplicates\MergeDuplicates;
use App\Tests\Fakes\FrozenClock;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Webmozart\Assert\Assert;

/** The MergeDuplicates use case (features/merge_duplicates.feature). */
final class MergeDuplicatesContext implements Context
{
    public function __construct(
        private readonly MergeDuplicates $merge,
        private readonly FrozenClock $clock,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the duplicates are merged')]
    public function merge(): void
    {
        $this->lastResult->value = $this->merge->run($this->clock->now());
    }

    #[Then('the merge merged :count activity')]
    #[Then('the merge merged :count activities')]
    public function merged(int $count): void
    {
        Assert::isInstanceOf($this->lastResult->value, MergeReport::class);
        Assert::same($this->lastResult->value->merged, $count);
    }
}
