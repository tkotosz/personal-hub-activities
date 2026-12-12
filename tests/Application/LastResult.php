<?php

declare(strict_types=1);

namespace App\Tests\Application;

/**
 * What the last use case of a scenario gave. The `When` that runs a use case keeps its result
 * here; any `Then` checks it from here, whichever context it is in. One per container, and Behat
 * makes the container anew for each scenario.
 */
final class LastResult
{
    public mixed $value = null;
}
