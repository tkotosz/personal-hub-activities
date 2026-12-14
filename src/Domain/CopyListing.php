<?php

declare(strict_types=1);

namespace App\Domain;

/** A target's whole list of copies, or why there is none. */
final readonly class CopyListing
{
    /** @param list<ListedCopy> $copies */
    private function __construct(public ListingOutcome $outcome, public array $copies)
    {
    }

    /** @param list<ListedCopy> $copies every copy on the target */
    public static function complete(array $copies): self
    {
        return new self(ListingOutcome::Complete, $copies);
    }

    public static function notConnected(): self
    {
        return new self(ListingOutcome::NotConnected, []);
    }

    public static function failed(): self
    {
        return new self(ListingOutcome::Failed, []);
    }
}
