<?php

declare(strict_types=1);

namespace App\Application\RenameActivity;

use App\Application\RenameActivity\Data\RenameCommand;
use App\Application\RenameActivity\Error\ActivityNotFound;
use App\Application\TitleTargets;
use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\ActivityId;
use App\Domain\ActivityName;
use App\Domain\Description;
use App\Domain\Events;
use App\Domain\InvalidValue;
use App\Domain\TitlePushes;
use App\Domain\Transaction;

/**
 * The owner names (and describes) an activity in the hub: in the admin app or through Claude.
 * The change is pushed to every title target.
 */
final readonly class RenameActivity
{
    public function __construct(
        private Activities $activities,
        private TitlePushes $pushes,
        private TitleTargets $targets,
        private Events $events,
        private Transaction $transaction,
    ) {
    }

    /** @return Activity|ActivityNotFound|list<InvalidValue> */
    public function run(RenameCommand $command): Activity|ActivityNotFound|array
    {
        $id = ActivityId::from($command->id);
        $name = ActivityName::from($command->name);
        $description = $command->description === null ? null : Description::from($command->description);
        $invalid = array_values(array_filter(
            [$name, $description],
            static fn (mixed $value): bool => $value instanceof InvalidValue,
        ));
        if ($invalid !== []) {
            return $invalid;
        }
        $activity = $id instanceof InvalidValue ? null : $this->activities->get($id);
        if ($activity === null) {
            return new ActivityNotFound($command->id);
        }
        assert($name instanceof ActivityName);
        assert($description === null || $description instanceof Description);

        [$renamed, $changed] = $activity->renamed($name, $description ?? $activity->description);
        if ($changed) {
            $this->transaction->run(function () use ($renamed): void {
                $this->activities->update($renamed);
                $this->targets->oweAll($this->pushes, $renamed->id);
                $this->events->record('activities.activity.renamed', $renamed->id, ['id' => $renamed->id->asString()]);
            });
        }

        return $renamed;
    }
}
