<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use DateTimeZone;

/**
 * An activity as the platform's search service finds it (personal-hub `contract/search.md`): the
 * `data` of an `activities.searchDocument.updated` event. Its name is the title; its description
 * and sport are the text; its start is the date; the link opens it in the admin app.
 */
final readonly class SearchDocument
{
    public const string TYPE = 'activity';

    /** @return array<string, scalar|null> */
    public static function of(Activity $activity): array
    {
        return self::fields(
            $activity->id->asString(),
            $activity->name->asString(),
            $activity->description->asString(),
            $activity->sport->asString(),
            $activity->startedAt,
        );
    }

    /** @return array<string, scalar|null> */
    public static function fields(
        string $id,
        string $name,
        string $description,
        string $sport,
        DateTimeImmutable $startedAt,
    ): array {
        return [
            'type' => self::TYPE,
            'id' => $id,
            'title' => trim($name) === '' ? $sport : $name,
            'text' => trim($description . "\n" . $sport),
            'link' => "/activities/$id",
            'date' => $startedAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z'),
        ];
    }

    /** @return array<string, scalar|null> the `data` of an `activities.searchDocument.deleted` event */
    public static function deleted(ActivityId $id): array
    {
        return ['type' => self::TYPE, 'id' => $id->asString()];
    }
}
